import 'dart:async';

import 'package:customer_mobile/core/cache/interfaces/cache_consumer.dart';
import 'package:customer_mobile/core/cache/interfaces/cache_keys.dart';
import 'package:customer_mobile/core/cache/storage/cache_helper.dart';
import 'package:customer_mobile/core/error/failures.dart';
import 'package:customer_mobile/core/locator/service_locator.dart';
import 'package:customer_mobile/core/network/interfaces/api_consumer.dart';
import 'package:customer_mobile/core/session/customer_identity_source.dart';
import 'package:customer_mobile/core/session/customer_provider_transition_queue.dart';
import 'package:customer_mobile/core/session/user_session.dart';
import 'package:customer_mobile/src/features/auth/data/model/responses/user_model.dart';
import 'package:customer_mobile/src/features/auth/data/repo/firebase_customer_auth_repository.dart';
import 'package:dartz/dartz.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

const _profile = <String, dynamic>{
  'id': '01J00000000000000000000000',
  'mobile': '+201012345678',
  'email': 'synthetic@example.test',
  'display_name': null,
  'locale': 'en',
  'status': 'active',
  'version': 1,
};

class _IdentityUser implements CustomerFirebaseIdentityUser {
  _IdentityUser(this.uid, {this.emailVerified = true});
  @override
  final String uid;
  @override
  bool emailVerified;
  final String token = 'id-token-a';
  Completer<void>? reloadGate;
  Completer<String?>? tokenGate;
  Object? reloadError;

  @override
  Future<void> reload() async {
    final gate = reloadGate;
    if (gate != null) await gate.future;
    if (reloadError != null) throw reloadError!;
  }

  @override
  Future<String?> getIdToken({bool forceRefresh = false}) =>
      tokenGate?.future ?? Future.value(token);
}

class _IdentitySource implements CustomerFirebaseIdentitySource {
  @override
  CustomerFirebaseIdentityUser? currentUser;
}

class _Cache implements CacheConsumer {
  final values = <String, Object?>{};
  final secure = <String, Object?>{};
  @override
  Future<Either<Failure, T>> get<T>({
    required String key,
    T Function(Map<String, dynamic>)? parser,
    bool secure = false,
  }) async => Left(NoDataFailure(message: 'missing'));
  @override
  Future<Either<Failure, List<T>>> getList<T>({
    required String key,
    required T Function(Map<String, dynamic>) parser,
  }) async => Left(NoDataFailure(message: 'missing'));
  @override
  Future<Either<Failure, void>> put({
    required String key,
    required Object? value,
    Duration? maxAge,
    bool secure = false,
  }) async {
    (secure ? this.secure : values)[key] = value;
    return const Right(null);
  }

  @override
  Future<Either<Failure, void>> delete(
    String key, {
    bool secure = false,
  }) async {
    (secure ? this.secure : values).remove(key);
    return const Right(null);
  }

  @override
  Future<Either<Failure, void>> clear({bool includeSecure = false}) async {
    values.clear();
    if (includeSecure) secure.clear();
    return const Right(null);
  }

  @override
  Future<bool> containsKey(String key, {bool secure = false}) async =>
      (secure ? this.secure : values).containsKey(key);
}

class _Api implements ApiConsumer {
  final requests =
      <
        ({
          String method,
          CustomerRequestIdentity? identity,
          Map<String, dynamic>? headers,
        })
      >[];
  Completer<ApiResult<Map<String, dynamic>>>? nextResult;
  ApiResult<Map<String, dynamic>> next = ApiResult.success(_profile);

  Future<ApiResult<T>> _result<T>(
    String method,
    CustomerRequestIdentity? identity,
    Map<String, dynamic>? headers,
  ) async {
    requests.add((method: method, identity: identity, headers: headers));
    return (nextResult?.future ?? Future.value(next)) as Future<ApiResult<T>>;
  }

  @override
  Future<ApiResult<T>> post<T>({
    required String path,
    Map<String, dynamic>? body,
    Map<String, dynamic>? queryParameters,
    Map<String, dynamic>? headers,
    T Function(Map<String, dynamic>)? parser,
    bool isFormData = false,
    bool showLoading = false,
    CustomerRequestIdentity? customerIdentity,
  }) => _result<T>('POST $path', customerIdentity, headers);
  @override
  Future<ApiResult<T>> get<T>({
    required String path,
    Map<String, dynamic>? queryParameters,
    Map<String, dynamic>? headers,
    T Function(Map<String, dynamic>)? parser,
    bool showLoading = false,
    CustomerRequestIdentity? customerIdentity,
  }) => _result<T>('GET $path', customerIdentity, headers);
  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

void main() {
  late _Cache cache;
  late _Api api;
  late _IdentitySource source;
  var currentUid = 'customer-a';

  setUp(() async {
    await sl.reset();
    SharedPreferences.setMockInitialValues({});
    await CacheHelper.init();
    cache = _Cache();
    api = _Api();
    source = _IdentitySource()..currentUser = _IdentityUser('customer-a');
    sl.registerSingleton<CacheConsumer>(cache);
    sl.registerSingleton<ApiConsumer>(api);
    currentUid = 'customer-a';
    UserSession.setIdentitySourceForTesting(source);
    UserSession.setIdentityValidatorForTesting(
      (epoch, uid) => epoch == UserSession.sessionEpoch && uid == currentUid,
    );
    UserSession.userModel = null;
    UserSession.userNotifier.value = null;
    UserSession.authNotifier.value = false;
    UserSession.token = '';
    await UserSession.clearLocalState();
  });

  tearDown(() async {
    await UserSession.clearLocalState();
    UserSession.setIdentityValidatorForTesting(null);
    UserSession.setIdentitySourceForTesting(null);
    await sl.reset();
  });

  test(
    'provider transitions serialize across independent auth consumers',
    () async {
      var providerUid = 'signed-out';
      var generation = 1;
      final started = Completer<void>();
      final release = Completer<void>();
      final queue = CustomerProviderTransitionQueue.shared;
      final signInA = queue.run(
        isCurrent: () => generation == 1,
        operation: () async {
          started.complete();
          await release.future;
          providerUid = 'customer-a';
        },
      );
      await started.future;

      generation = 2;
      final signInB = queue.run(
        isCurrent: () => generation == 2,
        operation: () async {
          providerUid = 'customer-b';
        },
      );
      release.complete();

      await expectLater(signInA, throwsA(isA<FormatException>()));
      await signInB;
      expect(providerUid, 'customer-b');

      generation = 3;
      await queue.run(
        isCurrent: () => generation == 3,
        operation: () async {
          providerUid = 'signed-out';
        },
      );
      expect(providerUid, 'signed-out');
    },
  );

  test(
    'repository cancels completion if account changes during user reload',
    () async {
      final epoch = UserSession.sessionEpoch;
      final user = source.currentUser as _IdentityUser;
      final reloadGate = Completer<void>();
      user.reloadGate = reloadGate;
      final repository = FirebaseCustomerAuthRepository(
        api: api,
        identitySource: source,
      );
      final operation = repository.completeProfile(
        mobile: '+201012345678',
        locale: 'en',
      );
      await Future<void>.delayed(Duration.zero);

      currentUid = 'customer-b';
      source.currentUser = _IdentityUser('customer-b');
      UserSession.beginIdentityTransition();
      reloadGate.complete();
      await expectLater(operation, throwsA(isA<FormatException>()));
      expect(api.requests, isEmpty);
      expect(UserSession.userModel, isNull);
      expect(epoch, isNot(UserSession.sessionEpoch));
    },
  );

  test(
    'same UID with a newer session generation cannot finish an old registration',
    () async {
      final user = source.currentUser as _IdentityUser;
      final tokenGate = Completer<String?>();
      user.tokenGate = tokenGate;
      final repository = FirebaseCustomerAuthRepository(
        api: api,
        identitySource: source,
      );
      final operation = repository.completeProfile(
        mobile: '+201012345678',
        locale: 'en',
      );
      await Future<void>.delayed(Duration.zero);
      UserSession.beginIdentityTransition();
      tokenGate.complete('id-token-a');

      await expectLater(operation, throwsA(isA<FormatException>()));
      expect(api.requests, isEmpty);
      expect(UserSession.userModel, isNull);
    },
  );

  test(
    'dispatched registration keeps captured identity and stale response cannot save state',
    () async {
      final response = Completer<ApiResult<Map<String, dynamic>>>();
      api.nextResult = response;
      final epoch = UserSession.sessionEpoch;
      final repository = FirebaseCustomerAuthRepository(
        api: api,
        identitySource: source,
      );
      final operation = repository.completeProfile(
        mobile: '+201012345678',
        locale: 'en',
      );
      await Future<void>.delayed(Duration.zero);
      expect(api.requests.single.identity?.epoch, epoch);
      expect(api.requests.single.identity?.uid, 'customer-a');
      expect(
        api.requests.single.headers?['Authorization'],
        'Bearer id-token-a',
      );

      currentUid = 'customer-b';
      source.currentUser = _IdentityUser('customer-b');
      UserSession.beginIdentityTransition();
      response.complete(ApiResult.success(_profile));
      await expectLater(operation, throwsA(isA<FormatException>()));
      expect(UserSession.userModel, isNull);
      expect(cache.values.containsKey(CacheKeys.userData), isFalse);
    },
  );

  test(
    'simulated restart clears legacy cache and gates restore on current /me',
    () async {
      cache
        ..values[CacheKeys.userData] = {'email': 'old@example.test'}
        ..secure[CacheKeys.authToken] = 'legacy-token';
      source.currentUser = null;
      expect(await UserSession.getUser(), isNull);
      expect(cache.values.containsKey(CacheKeys.userData), isFalse);
      expect(cache.secure.containsKey(CacheKeys.authToken), isFalse);
      expect(api.requests, isEmpty);

      source.currentUser = _IdentityUser('customer-a');
      final restored = await UserSession.getUser();
      expect(restored, isA<UserModel>());
      expect(api.requests.last.method, 'GET /me');
      expect(api.requests.last.identity?.uid, 'customer-a');
      expect(UserSession.userModel?.email, 'synthetic@example.test');
      expect(cache.values[CacheKeys.userData], _profile);
      expect(cache.secure, isEmpty);
      expect(
        cache.values[CacheKeys.userData].toString(),
        isNot(contains('id-token')),
      );
    },
  );

  test(
    'restore leaves unverified users private and fails closed on /me errors',
    () async {
      source.currentUser = _IdentityUser('customer-a', emailVerified: false);
      expect(await UserSession.getUser(), isNull);
      expect(api.requests, isEmpty);

      source.currentUser = _IdentityUser('customer-a');
      api.next = ApiResult.failure(
        ServerFailure(message: 'synthetic outage', code: 'SERVICE_UNAVAILABLE'),
      );
      expect(await UserSession.getUser(), isNull);
      expect(UserSession.userModel, isNull);
      expect(UserSession.authNotifier.value, isFalse);
    },
  );

  test(
    'current restore boundary preserves profile and sync-required states',
    () async {
      final repository = FirebaseCustomerAuthRepository(
        api: api,
        identitySource: source,
      );

      for (final code in ['PROFILE_REQUIRED', 'IDENTITY_SYNC_REQUIRED']) {
        api.next = ApiResult.failure(
          ServerFailure(message: 'synthetic gated identity', code: code),
        );
        await expectLater(
          repository.refreshCurrentCustomer(),
          throwsA(
            isA<FirebaseCustomerApiException>().having(
              (error) => error.failure.code,
              'code',
              code,
            ),
          ),
        );
        expect(UserSession.userModel, isNull);
        expect(UserSession.authNotifier.value, isFalse);
      }
    },
  );
}

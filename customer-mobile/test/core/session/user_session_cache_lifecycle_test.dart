import 'dart:async';

import 'package:customer_mobile/core/cache/interfaces/cache_consumer.dart';
import 'package:customer_mobile/core/cache/interfaces/cache_keys.dart';
import 'package:customer_mobile/core/cache/storage/cache_helper.dart';
import 'package:customer_mobile/core/error/failures.dart';
import 'package:customer_mobile/core/error/result_extensions.dart';
import 'package:customer_mobile/core/locator/service_locator.dart';
import 'package:customer_mobile/core/session/user_session.dart';
import 'package:customer_mobile/src/features/auth/data/model/responses/user_model.dart';
import 'package:dartz/dartz.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

const _customerA = UserModel(
  id: '01J00000000000000000000000',
  email: 'a@example.test',
  mobile: '+201012345678',
  locale: 'en',
  status: 'active',
  version: 1,
);
const _customerB = UserModel(
  id: '01J00000000000000000000001',
  email: 'b@example.test',
  mobile: '+201112345678',
  locale: 'ar',
  status: 'active',
  version: 1,
);

class _MemoryCache implements CacheConsumer {
  final Map<String, Object?> values = {};
  final Map<String, Object?> secureValues = {};
  Completer<void>? blockPut;
  Completer<void>? putStarted;
  Completer<void>? blockDelete;
  Completer<void>? deleteStarted;
  bool failNextPut = false;
  bool failNextDelete = false;

  @override
  Future<Result<T>> get<T>({
    required String key,
    T Function(Map<String, dynamic>)? parser,
    bool secure = false,
  }) async => Left(NoDataFailure(message: 'missing'));
  @override
  Future<Result<List<T>>> getList<T>({
    required String key,
    required T Function(Map<String, dynamic>) parser,
  }) async => Left(NoDataFailure(message: 'missing'));
  @override
  Future<Result<void>> put({
    required String key,
    required Object? value,
    Duration? maxAge,
    bool secure = false,
  }) async {
    if (blockPut != null) {
      putStarted?.complete();
      await blockPut!.future;
      blockPut = null;
    }
    if (failNextPut) {
      failNextPut = false;
      return Left(CacheFailure(message: 'synthetic write failure'));
    }
    (secure ? secureValues : values)[key] = value;
    return const Right(null);
  }

  @override
  Future<Result<void>> delete(String key, {bool secure = false}) async {
    if (blockDelete != null) {
      deleteStarted?.complete();
      await blockDelete!.future;
      blockDelete = null;
    }
    if (failNextDelete) {
      failNextDelete = false;
      return Left(CacheFailure(message: 'synthetic delete failure'));
    }
    (secure ? secureValues : values).remove(key);
    return const Right(null);
  }

  @override
  Future<Result<void>> clear({bool includeSecure = false}) async {
    values.clear();
    if (includeSecure) secureValues.clear();
    return const Right(null);
  }

  @override
  Future<bool> containsKey(String key, {bool secure = false}) async =>
      (secure ? secureValues : values).containsKey(key);
}

void main() {
  late _MemoryCache cache;
  var currentUid = 'customer-a';

  setUp(() async {
    currentUid = 'customer-a';
    await sl.reset();
    SharedPreferences.setMockInitialValues({});
    await CacheHelper.init();
    cache = _MemoryCache();
    sl.registerSingleton<CacheConsumer>(cache);
    UserSession.setIdentityValidatorForTesting(
      (epoch, uid) => epoch == UserSession.sessionEpoch && uid == currentUid,
    );
    UserSession.userModel = null;
    UserSession.userNotifier.value = null;
    UserSession.authNotifier.value = false;
    UserSession.token = '';
    UserSession.etag = '';
    await UserSession.clearLocalState();
  });

  tearDown(() async {
    await UserSession.clearLocalState();
    UserSession.setIdentityValidatorForTesting(null);
    await sl.reset();
  });

  test(
    'logout queued during a delayed save deletes the stale projection',
    () async {
      final epoch = UserSession.sessionEpoch;
      final releasePut = Completer<void>();
      final putStarted = Completer<void>();
      cache
        ..blockPut = releasePut
        ..putStarted = putStarted;
      final save = UserSession.saveCustomer(
        _customerA,
        token: 'synthetic-memory-only-token',
        expectedEpoch: epoch,
        expectedUid: 'customer-a',
      );
      await putStarted.future;
      UserSession.beginIdentityTransition();
      releasePut.complete();
      expect(await save, isFalse);
      await UserSession.waitForCacheMutations();

      expect(cache.values.containsKey(CacheKeys.userData), isFalse);
      expect(cache.secureValues.containsKey(CacheKeys.authToken), isFalse);
      expect(UserSession.userModel, isNull);
      expect(UserSession.authNotifier.value, isFalse);
    },
  );

  test(
    'delayed deletion completes before the next account projection is saved',
    () async {
      final releaseDelete = Completer<void>();
      final deleteStarted = Completer<void>();
      cache
        ..values[CacheKeys.userData] = _customerA.toJson()
        ..blockDelete = releaseDelete
        ..deleteStarted = deleteStarted;
      UserSession.beginIdentityTransition();
      await deleteStarted.future;
      currentUid = 'customer-b';
      final epochB = UserSession.beginIdentityTransition();
      final saveB = UserSession.saveCustomer(
        _customerB,
        token: 'synthetic-b-token',
        expectedEpoch: epochB,
        expectedUid: 'customer-b',
      );
      releaseDelete.complete();

      expect(await saveB, isTrue);
      expect(cache.values[CacheKeys.userData], _customerB.toJson());
      expect(UserSession.userModel?.id, _customerB.id);
      expect(UserSession.authNotifier.value, isTrue);
    },
  );

  test('old account write cannot overtake a new account transition', () async {
    final releasePut = Completer<void>();
    final putStarted = Completer<void>();
    cache
      ..blockPut = releasePut
      ..putStarted = putStarted;
    final epochA = UserSession.sessionEpoch;
    final saveA = UserSession.saveCustomer(
      _customerA,
      token: 'synthetic-a-token',
      expectedEpoch: epochA,
      expectedUid: 'customer-a',
    );
    await putStarted.future;

    currentUid = 'customer-b';
    final epochB = UserSession.beginIdentityTransition();
    final saveB = UserSession.saveCustomer(
      _customerB,
      token: 'synthetic-b-token',
      expectedEpoch: epochB,
      expectedUid: 'customer-b',
    );
    releasePut.complete();

    expect(await saveA, isFalse);
    expect(await saveB, isTrue);
    expect(cache.values[CacheKeys.userData], _customerB.toJson());
    expect(UserSession.userModel?.id, _customerB.id);
  });

  test(
    'cache failure does not poison later successful customer persistence',
    () async {
      final epoch = UserSession.sessionEpoch;
      cache.failNextPut = true;
      await expectLater(
        UserSession.saveCustomer(
          _customerA,
          token: 'synthetic-a-token',
          expectedEpoch: epoch,
          expectedUid: 'customer-a',
        ),
        throwsA(isA<StateError>()),
      );
      expect(UserSession.userModel, isNull);

      expect(
        await UserSession.saveCustomer(
          _customerA,
          token: 'synthetic-a-token',
          expectedEpoch: epoch,
          expectedUid: 'customer-a',
        ),
        isTrue,
      );
      expect(cache.values[CacheKeys.userData], _customerA.toJson());
      expect(
        cache.values[CacheKeys.userData].toString(),
        isNot(contains('token')),
      );
      expect(cache.secureValues, isEmpty);
      expect(UserSession.authNotifier.value, isTrue);
    },
  );

  test(
    'failed legacy cache deletion cannot prevent subsequent cleanup',
    () async {
      cache
        ..values[CacheKeys.userData] = _customerA.toJson()
        ..secureValues[CacheKeys.authToken] = 'legacy-credential'
        ..failNextDelete = true;
      UserSession.beginIdentityTransition();
      await expectLater(
        UserSession.waitForCacheMutations(),
        throwsA(isA<StateError>()),
      );

      expect(cache.values.containsKey(CacheKeys.userData), isTrue);
      expect(cache.secureValues.containsKey(CacheKeys.authToken), isFalse);
      expect(UserSession.authNotifier.value, isFalse);

      UserSession.beginIdentityTransition();
      await UserSession.waitForCacheMutations();
      expect(cache.values.containsKey(CacheKeys.userData), isFalse);
    },
  );
}

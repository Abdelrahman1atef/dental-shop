import 'dart:async';
import 'dart:typed_data';

import 'package:customer_mobile/core/network/interfaces/api_consumer.dart';
import 'package:customer_mobile/core/network/interceptors/auth_interceptor.dart';
import 'package:customer_mobile/core/network/interceptors/retry_interceptor.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

class _Tokens implements CustomerTokenProvider {
  String? uid = 'customer-a';
  int epoch = 1;
  Completer<String?>? nextToken;
  Completer<String?>? nextForcedToken;
  Completer<void>? forcedTokenStarted;
  bool throwOnToken = false;
  int forcedRefreshes = 0;

  @override
  String? get currentUid => uid;

  @override
  Future<String?> getIdToken(String forUid, {required bool forceRefresh}) {
    if (forceRefresh) {
      forcedRefreshes++;
      final forced = nextForcedToken;
      if (forced != null) {
        nextForcedToken = null;
        forcedTokenStarted?.complete();
        return forced.future;
      }
    }
    if (throwOnToken) throw StateError('synthetic provider outage');
    final pending = nextToken;
    if (pending != null) {
      nextToken = null;
      return pending.future;
    }
    return Future.value(forUid == uid ? 'token-$forUid' : null);
  }
}

class _Adapter implements HttpClientAdapter {
  _Adapter(this.onRequest);

  final Future<ResponseBody> Function(RequestOptions options) onRequest;
  final List<RequestOptions> requests = [];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    return onRequest(options);
  }

  @override
  void close({bool force = false}) {}
}

void main() {
  const baseUrl = 'http://127.0.0.1:1/api/v1';

  Dio makeDio(
    _Tokens tokens,
    _Adapter adapter, {
    bool retry = false,
    Future<void> Function(Duration delay)? retryWait,
  }) {
    final auth = AuthInterceptor(
      tokenProvider: tokens,
      currentEpoch: () => tokens.epoch,
    );
    final dio = Dio(BaseOptions(baseUrl: baseUrl));
    auth.bind(dio);
    dio.interceptors.add(auth);
    if (retry) {
      dio.interceptors.add(
        RetryInterceptor(
          dio: dio,
          retryDelay: const Duration(milliseconds: 20),
          maxRetries: 1,
          waitBeforeRetry: retryWait,
          isRequestCurrent: (options) {
            final identity = options.extra['customerRequestIdentity'];
            return identity is! CustomerRequestIdentity ||
                (identity.epoch == tokens.epoch && identity.uid == tokens.uid);
          },
        ),
      );
    }
    dio.httpClientAdapter = adapter;
    return dio;
  }

  test(
    'identity switch during token acquisition cancels before dispatch',
    () async {
      final pendingToken = Completer<String?>();
      final tokens = _Tokens()..nextToken = pendingToken;
      final adapter = _Adapter((_) async => ResponseBody.fromString('{}', 200));
      final dio = makeDio(tokens, adapter);
      final request = dio.get<void>(
        '/me',
        options: Options(
          extra: {
            'customerRequestIdentity': const CustomerRequestIdentity(
              epoch: 1,
              uid: 'customer-a',
            ),
          },
        ),
      );
      await Future<void>.delayed(Duration.zero);
      tokens
        ..uid = 'customer-b'
        ..epoch = 2;
      pendingToken.complete('token-customer-a');

      await expectLater(request, throwsA(isA<DioException>()));
      expect(adapter.requests, isEmpty);
    },
  );

  test(
    'safe read refreshes once while preserving its operation identity',
    () async {
      final tokens = _Tokens();
      var dispatches = 0;
      final adapter = _Adapter((options) async {
        dispatches++;
        if (dispatches == 1) {
          return ResponseBody.fromString(
            '{"status":false,"code":"UNAUTHENTICATED"}',
            401,
            headers: {
              Headers.contentTypeHeader: ['application/json'],
            },
          );
        }
        return ResponseBody.fromString('{}', 200);
      });
      final dio = makeDio(tokens, adapter);
      await dio.get<void>('/me');

      expect(adapter.requests, hasLength(2));
      expect(tokens.forcedRefreshes, 1);
      expect(
        adapter.requests.last.headers['Authorization'],
        'Bearer token-customer-a',
      );
      expect(adapter.requests.last.extra['forcedCustomerTokenRefresh'], isTrue);
    },
  );

  test(
    'account transition during transport backoff prevents queued retry',
    () async {
      final tokens = _Tokens();
      final adapter = _Adapter((_) async => ResponseBody.fromString('{}', 503));
      final delayStarted = Completer<void>();
      final releaseDelay = Completer<void>();
      final dio = makeDio(
        tokens,
        adapter,
        retry: true,
        retryWait: (_) async {
          delayStarted.complete();
          await releaseDelay.future;
        },
      );
      final request = dio.get<void>('/me');
      await delayStarted.future;
      tokens
        ..uid = 'customer-b'
        ..epoch = 2;
      releaseDelay.complete();
      await expectLater(request, throwsA(isA<DioException>()));
      expect(adapter.requests, hasLength(1));
      expect(
        adapter.requests.single.headers['Authorization'],
        'Bearer token-customer-a',
      );
    },
  );

  test(
    'identity transition during forced token refresh prevents replay',
    () async {
      final forcedToken = Completer<String?>();
      final tokens = _Tokens()
        ..nextForcedToken = forcedToken
        ..forcedTokenStarted = Completer<void>();
      final adapter = _Adapter(
        (_) async => ResponseBody.fromString(
          '{"status":false,"code":"UNAUTHENTICATED"}',
          401,
          headers: {
            Headers.contentTypeHeader: ['application/json'],
          },
        ),
      );
      final dio = makeDio(tokens, adapter);
      final request = dio.get<void>('/me');
      await tokens.forcedTokenStarted!.future;
      tokens
        ..uid = 'customer-b'
        ..epoch = 2;
      forcedToken.complete('token-customer-a-refreshed');

      await expectLater(request, throwsA(isA<DioException>()));
      expect(adapter.requests, hasLength(1));
      expect(tokens.forcedRefreshes, 1);
    },
  );

  test('unsafe mutation is never automatically replayed', () async {
    final tokens = _Tokens();
    final adapter = _Adapter((_) async => ResponseBody.fromString('{}', 503));
    final dio = makeDio(tokens, adapter, retry: true);

    await expectLater(
      dio.post<void>('/auth/register', data: {'mobile': '+201012345678'}),
      throwsA(isA<DioException>()),
    );
    expect(adapter.requests, hasLength(1));
  });

  test('stale 401 response cannot invalidate the newer customer', () async {
    final tokens = _Tokens();
    final adapter = _Adapter((_) async {
      tokens
        ..uid = 'customer-b'
        ..epoch = 2;
      return ResponseBody.fromString(
        '{"status":false,"code":"UNAUTHENTICATED"}',
        401,
        headers: {
          Headers.contentTypeHeader: ['application/json'],
        },
      );
    });
    final dio = makeDio(tokens, adapter);
    var invalidations = 0;
    final subscription = dio.interceptors
        .whereType<AuthInterceptor>()
        .single
        .onUnauthorized
        .listen((_) => invalidations++);

    await expectLater(dio.get<void>('/me'), throwsA(isA<DioException>()));
    await Future<void>.delayed(Duration.zero);
    expect(adapter.requests, hasLength(1));
    expect(invalidations, 0);
    await subscription.cancel();
  });

  test(
    'stale sensitive mutation never dispatches under a newer identity',
    () async {
      final tokens = _Tokens()..nextToken = Completer<String?>();
      final pendingToken = tokens.nextToken!;
      final adapter = _Adapter((_) async => ResponseBody.fromString('{}', 200));
      final dio = makeDio(tokens, adapter);
      final request = dio.patch<void>(
        '/me',
        data: {'mobile': '+201012345678'},
        options: Options(
          extra: {
            'customerRequestIdentity': const CustomerRequestIdentity(
              epoch: 1,
              uid: 'customer-a',
            ),
          },
        ),
      );
      await Future<void>.delayed(Duration.zero);
      tokens
        ..uid = null
        ..epoch = 2;
      pendingToken.complete('token-customer-a');
      await expectLater(request, throwsA(isA<DioException>()));
      expect(adapter.requests, isEmpty);
    },
  );

  test(
    'public 401 and provider outage do not invalidate customer session',
    () async {
      final tokens = _Tokens();
      final adapter = _Adapter(
        (_) async => ResponseBody.fromString(
          '{"status":false,"code":"UNAUTHENTICATED"}',
          401,
          headers: {
            Headers.contentTypeHeader: ['application/json'],
          },
        ),
      );
      final dio = makeDio(tokens, adapter);
      var invalidations = 0;
      final subscription = dio.interceptors
          .whereType<AuthInterceptor>()
          .single
          .onUnauthorized
          .listen((_) => invalidations++);

      await expectLater(
        dio.get<void>(
          '/catalog',
          options: Options(
            extra: {
              'customerRequestIdentity': const CustomerRequestIdentity(
                epoch: 1,
                uid: 'customer-a',
                protected: false,
              ),
            },
          ),
        ),
        throwsA(isA<DioException>()),
      );
      tokens.throwOnToken = true;
      await expectLater(dio.get<void>('/me'), throwsA(isA<DioException>()));
      await Future<void>.delayed(Duration.zero);
      expect(invalidations, 0);
      await subscription.cancel();
    },
  );

  test(
    'transient forced-refresh failure does not invalidate from original 401',
    () async {
      final tokens = _Tokens();
      final adapter = _Adapter((_) async {
        tokens.throwOnToken = true;
        return ResponseBody.fromString(
          '{"status":false,"code":"UNAUTHENTICATED"}',
          401,
          headers: {
            Headers.contentTypeHeader: ['application/json'],
          },
        );
      });
      final dio = makeDio(tokens, adapter);
      var invalidations = 0;
      final subscription = dio.interceptors
          .whereType<AuthInterceptor>()
          .single
          .onUnauthorized
          .listen((_) => invalidations++);

      await expectLater(
        dio.get<void>('/me'),
        throwsA(
          isA<DioException>().having(
            (error) => error.type,
            'type',
            DioExceptionType.connectionError,
          ),
        ),
      );
      expect(adapter.requests, hasLength(1));
      await Future<void>.delayed(Duration.zero);
      expect(invalidations, 0);
      await subscription.cancel();
    },
  );

  test(
    '503 from forced-token request does not invalidate the customer',
    () async {
      final tokens = _Tokens();
      var dispatch = 0;
      final adapter = _Adapter((_) async {
        dispatch++;
        return ResponseBody.fromString(
          dispatch == 1
              ? '{"status":false,"code":"UNAUTHENTICATED"}'
              : '{"status":false,"code":"SERVICE_UNAVAILABLE"}',
          dispatch == 1 ? 401 : 503,
          headers: {
            Headers.contentTypeHeader: ['application/json'],
          },
        );
      });
      final dio = makeDio(tokens, adapter);
      var invalidations = 0;
      final subscription = dio.interceptors
          .whereType<AuthInterceptor>()
          .single
          .onUnauthorized
          .listen((_) => invalidations++);

      await expectLater(
        dio.get<void>('/me'),
        throwsA(
          isA<DioException>().having(
            (error) => error.response?.statusCode,
            'statusCode',
            503,
          ),
        ),
      );
      expect(adapter.requests, hasLength(2));
      await Future<void>.delayed(Duration.zero);
      expect(invalidations, 0);
      await subscription.cancel();
    },
  );
}

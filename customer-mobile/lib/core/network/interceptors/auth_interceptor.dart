import 'dart:async';

import 'package:dio/dio.dart';
import 'package:firebase_auth/firebase_auth.dart';

import '../../config/remote_config_service.dart';
import '../interfaces/api_consumer.dart';
import '../../session/user_session.dart';

abstract interface class CustomerTokenProvider {
  String? get currentUid;
  Future<String?> getIdToken(String uid, {required bool forceRefresh});
}

class FirebaseCustomerTokenProvider implements CustomerTokenProvider {
  @override
  String? get currentUid => FirebaseAuth.instance.currentUser?.uid;

  @override
  Future<String?> getIdToken(String uid, {required bool forceRefresh}) async {
    final user = FirebaseAuth.instance.currentUser;
    if (user == null || user.uid != uid) return null;
    return user.getIdToken(forceRefresh);
  }
}

/// Adds Firebase ID tokens only to the configured Laravel customer API origin.
class AuthInterceptor extends Interceptor {
  AuthInterceptor({
    CustomerTokenProvider? tokenProvider,
    int Function()? currentEpoch,
  }) : _tokenProvider = tokenProvider ?? FirebaseCustomerTokenProvider(),
       _currentEpoch = currentEpoch ?? (() => UserSession.sessionEpoch);

  final CustomerTokenProvider _tokenProvider;
  final int Function() _currentEpoch;
  final StreamController<void> _unauthorizedController =
      StreamController<void>.broadcast();
  late Dio _dio;

  Stream<void> get onUnauthorized => _unauthorizedController.stream;
  void bind(Dio dio) => _dio = dio;

  @override
  void onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    final apiBase = Uri.tryParse(RemoteConfigService.baseUrl);
    final target = options.uri;
    final trusted =
        apiBase != null &&
        target.origin == apiBase.origin &&
        target.path.startsWith('/api/v1/') &&
        !target.path.startsWith('/api/v1/admin/');
    if (!trusted) {
      options.headers.remove('Authorization');
      handler.next(options);
      return;
    }
    final supplied = options.extra['customerRequestIdentity'];
    final currentUid = _tokenProvider.currentUid;
    final identity = supplied is CustomerRequestIdentity
        ? supplied
        : (currentUid == null
              ? null
              : CustomerRequestIdentity(
                  epoch: _currentEpoch(),
                  uid: currentUid,
                ));
    options.extra['customerRequestIdentity'] = identity;
    options.extra['customerProtected'] = identity?.protected == true;
    if (identity == null || !identity.protected) {
      options.headers.remove('Authorization');
      handler.next(options);
      return;
    }
    options.extra['customerSessionEpoch'] = identity.epoch;
    options.extra['customerUid'] = identity.uid;
    if (!_isCurrent(identity)) {
      handler.reject(_staleRequest(options));
      return;
    }
    final pinnedToken = options.extra['customerIdTokenOverride'];
    final suppliedToken = options.headers['Authorization'];
    if (pinnedToken is String) {
      options.headers['Authorization'] = 'Bearer $pinnedToken';
      handler.next(options);
      return;
    }
    if (suppliedToken is String && suppliedToken.startsWith('Bearer ')) {
      handler.next(options);
      return;
    }
    try {
      final token = await _tokenProvider.getIdToken(
        identity.uid,
        forceRefresh: false,
      );
      if (!_isCurrent(identity)) {
        handler.reject(_staleRequest(options));
        return;
      }
      if (token == null || token.isEmpty) {
        handler.reject(_staleRequest(options));
        return;
      }
      options.headers['Authorization'] = 'Bearer $token';
    } catch (_) {
      handler.reject(
        DioException(
          requestOptions: options,
          type: DioExceptionType.connectionError,
          message: 'Customer identity provider is temporarily unavailable.',
        ),
      );
      return;
    }
    handler.next(options);
  }

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) async {
    final options = err.requestOptions;
    final body = err.response?.data;
    final mayRefresh =
        options.method.toUpperCase() == 'GET' &&
        options.extra['customerProtected'] == true &&
        _identityIsCurrent(options) &&
        options.extra['forcedCustomerTokenRefresh'] != true &&
        err.response?.statusCode == 401 &&
        body is Map &&
        body['code'] == 'UNAUTHENTICATED';
    if (mayRefresh) {
      try {
        final identity =
            options.extra['customerRequestIdentity'] as CustomerRequestIdentity;
        final token = await _tokenProvider.getIdToken(
          identity.uid,
          forceRefresh: true,
        );
        if (token != null && token.isNotEmpty && _isCurrent(identity)) {
          final retry = options.copyWith(
            headers: {...options.headers, 'Authorization': 'Bearer $token'},
            extra: {
              ...options.extra,
              'customerIdTokenOverride': token,
              'forcedCustomerTokenRefresh': true,
            },
          );
          handler.resolve(await _dio.fetch(retry));
          return;
        }
        handler.reject(
          DioException(
            requestOptions: options,
            type: DioExceptionType.connectionError,
            message: 'Customer token refresh is temporarily unavailable.',
          ),
        );
        return;
      } on DioException catch (error) {
        if (error.response?.statusCode == 503 ||
            error.type == DioExceptionType.connectionError ||
            error.type == DioExceptionType.connectionTimeout ||
            error.type == DioExceptionType.receiveTimeout) {
          handler.reject(error);
          return;
        }
        // The nested retry interceptor owns any 401 invalidation from the
        // forced request; do not emit another event from the stale response.
        handler.reject(error);
        return;
      } on FirebaseAuthException catch (error) {
        if (_isTransientProviderError(error)) {
          handler.reject(
            DioException(
              requestOptions: options,
              type: DioExceptionType.connectionError,
              message: 'Customer token refresh is temporarily unavailable.',
              error: error,
            ),
          );
          return;
        }
      } catch (error) {
        handler.reject(
          DioException(
            requestOptions: options,
            type: DioExceptionType.connectionError,
            message: 'Customer token refresh is temporarily unavailable.',
            error: error,
          ),
        );
        return;
      }
    }
    if (err.response?.statusCode == 401 &&
        options.extra['customerProtected'] == true &&
        _identityIsCurrent(options) &&
        options.headers['Authorization'] is String) {
      _unauthorizedController.add(null);
    }
    handler.next(err);
  }

  bool _identityIsCurrent(RequestOptions options) {
    final identity = options.extra['customerRequestIdentity'];
    return identity is CustomerRequestIdentity && _isCurrent(identity);
  }

  bool _isCurrent(CustomerRequestIdentity identity) =>
      identity.epoch == _currentEpoch() &&
      identity.uid == _tokenProvider.currentUid;

  DioException _staleRequest(RequestOptions options) => DioException(
    requestOptions: options,
    type: DioExceptionType.cancel,
    message: 'Customer request belongs to an expired identity operation.',
  );

  bool _isTransientProviderError(FirebaseAuthException error) => const {
    'network-request-failed',
    'too-many-requests',
    'internal-error',
  }.contains(error.code);

  void dispose() => _unauthorizedController.close();
}

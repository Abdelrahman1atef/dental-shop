import 'dart:async';

import 'package:dio/dio.dart';
import 'package:firebase_auth/firebase_auth.dart';

import '../../config/remote_config_service.dart';
import '../../session/user_session.dart';

/// Adds Firebase ID tokens only to the configured Laravel customer API origin.
class AuthInterceptor extends Interceptor {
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
    options.headers.remove('Authorization');
    if (!trusted) {
      handler.next(options);
      return;
    }
    final isAuthExchange = target.path.startsWith('/api/v1/auth/');
    options.extra['customerProtected'] = !isAuthExchange;
    options.extra['customerSessionEpoch'] = UserSession.sessionEpoch;
    try {
      final user = FirebaseAuth.instance.currentUser;
      if (user != null) {
        final token = await user.getIdToken();
        if (token != null && token.isNotEmpty) {
          options.headers['Authorization'] = 'Bearer $token';
        }
      }
    } catch (_) {
      // The request proceeds without credentials and the API fails closed.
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
        options.extra['customerSessionEpoch'] == UserSession.sessionEpoch &&
        options.extra['forcedCustomerTokenRefresh'] != true &&
        err.response?.statusCode == 401 &&
        body is Map &&
        body['code'] == 'UNAUTHENTICATED';
    if (mayRefresh) {
      try {
        final user = FirebaseAuth.instance.currentUser;
        final token = await user?.getIdToken(true);
        if (token != null &&
            token.isNotEmpty &&
            options.extra['customerSessionEpoch'] == UserSession.sessionEpoch) {
          final retry = options.copyWith(
            headers: {...options.headers, 'Authorization': 'Bearer $token'},
            extra: {...options.extra, 'forcedCustomerTokenRefresh': true},
          );
          handler.resolve(await _dio.fetch(retry));
          return;
        }
      } catch (_) {
        // Fall through to scoped invalidation; do not replay a mutation.
      }
    }
    if (err.response?.statusCode == 401 &&
        options.extra['customerProtected'] == true &&
        options.extra['customerSessionEpoch'] == UserSession.sessionEpoch) {
      _unauthorizedController.add(null);
    }
    handler.next(err);
  }

  void dispose() => _unauthorizedController.close();
}

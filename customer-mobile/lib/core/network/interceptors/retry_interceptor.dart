import 'package:dio/dio.dart';

/// Interceptor for automatic retry on failed requests.
///
/// [dio] must be the same configured instance this interceptor is attached
/// to, so retries keep the base URL, headers, and the auth interceptor.
class RetryInterceptor extends Interceptor {
  final Dio dio;
  final int maxRetries;
  final Duration retryDelay;
  final List<int> retryStatusCodes;

  RetryInterceptor({
    required this.dio,
    this.maxRetries = 3,
    this.retryDelay = const Duration(seconds: 1),
    this.retryStatusCodes = const [500, 502, 503, 504],
  });

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) async {
    final shouldRetry = _shouldRetry(err);
    final requestOptions = err.requestOptions;

    if (shouldRetry && _getRetryCount(requestOptions) < maxRetries) {
      _incrementRetryCount(requestOptions);

      await Future.delayed(retryDelay);

      try {
        final response = await dio.fetch(requestOptions);
        handler.resolve(response);
        return;
      } catch (e) {
        // If retry fails, continue with error
      }
    }

    super.onError(err, handler);
  }

  bool _shouldRetry(DioException err) {
    // Automatic replay is restricted to safe reads; mutations require their
    // operation contract and idempotency policy to authorize a retry.
    if (err.requestOptions.method.toUpperCase() != 'GET') return false;
    return err.type == DioExceptionType.connectionTimeout ||
        err.type == DioExceptionType.receiveTimeout ||
        err.type == DioExceptionType.connectionError ||
        (err.response != null &&
            retryStatusCodes.contains(err.response!.statusCode));
  }

  int _getRetryCount(RequestOptions options) {
    return options.extra['retryCount'] as int? ?? 0;
  }

  void _incrementRetryCount(RequestOptions options) {
    options.extra['retryCount'] = _getRetryCount(options) + 1;
  }
}

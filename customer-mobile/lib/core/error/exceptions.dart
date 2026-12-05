/// Base exception class for application-specific exceptions.
///
/// Deliberately small: HTTP errors never become exceptions (the Dio layer
/// maps them straight to `Failure`s in `DioFailureMapper`). These exist for
/// the local layers — cache, device services, and custom data sources.
abstract class AppException implements Exception {
  final String message;
  final String? code;
  final dynamic originalError;

  const AppException({required this.message, this.code, this.originalError});

  @override
  String toString() => 'AppException(code: $code, message: $message)';
}

/// Server exception (5xx errors)
class ServerException extends AppException {
  const ServerException({
    String? message,
    super.code = 'SERVER_ERROR',
    super.originalError,
  }) : super(message: message ?? 'Server error occurred');
}

/// Network exception (connection issues)
class NetworkException extends AppException {
  const NetworkException({
    String? message,
    super.code = 'NETWORK_ERROR',
    super.originalError,
  }) : super(message: message ?? 'Network error occurred');
}

/// Cache exception (SharedPreferences / Hive / SecureStorage)
class CacheException extends AppException {
  const CacheException({
    String? message,
    super.code = 'CACHE_ERROR',
    super.originalError,
  }) : super(message: message ?? 'Cache error occurred');
}

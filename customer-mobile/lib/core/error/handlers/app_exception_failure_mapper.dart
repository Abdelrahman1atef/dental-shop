import '../exceptions.dart';
import '../failures.dart';

class AppExceptionFailureMapper {
  const AppExceptionFailureMapper._();

  static Failure map(AppException exception, StackTrace? stackTrace) {
    if (exception is ServerException) {
      return ServerFailure(
        message: exception.message,
        code: exception.code,
        originalError: exception.originalError,
        stackTrace: stackTrace,
      );
    }

    if (exception is NetworkException) {
      return NetworkFailure(
        message: exception.message,
        code: exception.code,
        originalError: exception.originalError,
        stackTrace: stackTrace,
      );
    }

    if (exception is CacheException) {
      return CacheFailure(
        message: exception.message,
        code: exception.code,
        originalError: exception.originalError,
        stackTrace: stackTrace,
      );
    }

    return UnknownFailure(
      message: exception.message,
      code: exception.code,
      originalError: exception.originalError,
      stackTrace: stackTrace,
    );
  }
}

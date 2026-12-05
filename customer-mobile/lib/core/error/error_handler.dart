import 'dart:io';

import 'package:dio/dio.dart';
import 'package:easy_localization/easy_localization.dart';

import '../localization/locale_keys.g.dart';
import 'exceptions.dart';
import 'failures.dart';
import 'handlers/app_exception_failure_mapper.dart';
import 'handlers/dio_failure_mapper.dart';

class ErrorHandler {
  const ErrorHandler._();

  static Failure handleDioException(DioException error) {
    return DioFailureMapper.map(error);
  }

  static Failure handleException(Object exception, [StackTrace? stackTrace]) {
    if (exception is AppException) {
      return AppExceptionFailureMapper.map(exception, stackTrace);
    }

    if (exception is DioException) {
      return handleDioException(exception);
    }

    if (exception is SocketException) {
      return NoInternetFailure(
        originalError: exception,
        stackTrace: stackTrace,
      );
    }

    if (exception is FormatException) {
      return UnknownFailure(
        message: LocaleKeys.errors_data_format.tr(),
        code: 'FORMAT_ERROR',
      );
    }

    return UnknownFailure(
      message: exception.toString(),
      originalError: exception,
      stackTrace: stackTrace,
    );
  }
}

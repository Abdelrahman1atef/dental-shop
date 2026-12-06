import 'dart:io';

import 'package:dio/dio.dart';
import 'package:easy_localization/easy_localization.dart';

import '../../localization/locale_keys.g.dart';
import '../failures.dart';

class DioFailureMapper {
  const DioFailureMapper._();

  static Failure map(DioException error) {
    switch (error.type) {
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
      case DioExceptionType.transformTimeout:
        return TimeoutFailure(
          originalError: error,
          stackTrace: error.stackTrace,
        );

      case DioExceptionType.badResponse:
        return _handleResponseError(error);

      case DioExceptionType.connectionError:
        if (error.error is SocketException) {
          return NoInternetFailure(
            originalError: error,
            stackTrace: error.stackTrace,
          );
        }
        return NetworkFailure(
          originalError: error,
          stackTrace: error.stackTrace,
        );

      case DioExceptionType.cancel:
        return UnknownFailure(
          message: LocaleKeys.errors_request_cancelled.tr(),
          code: 'REQUEST_CANCELLED',
        );

      case DioExceptionType.badCertificate:
        return NetworkFailure(
          message: LocaleKeys.errors_bad_certificate.tr(),
          code: 'BAD_CERTIFICATE',
        );

      case DioExceptionType.unknown:
        if (error.error is SocketException) {
          return NoInternetFailure(
            originalError: error,
            stackTrace: error.stackTrace,
          );
        }
        return UnknownFailure(
          message: error.message,
          originalError: error,
          stackTrace: error.stackTrace,
        );
    }
  }

  static Failure _handleResponseError(DioException error) {
    final statusCode = error.response?.statusCode;
    final parsedError = _ParsedResponseError.from(error.response?.data);

    switch (statusCode) {
      case 400:
        return BadRequestFailure(
          message: parsedError.message,
          originalError: error,
          stackTrace: error.stackTrace,
        );
      case 401:
        return AuthFailure(
          message: parsedError.message,
          originalError: error,
          stackTrace: error.stackTrace,
        );
      case 403:
        return PermissionFailure(
          message: parsedError.message,
          code: parsedError.code ?? 'FORBIDDEN',
          originalError: error,
          stackTrace: error.stackTrace,
        );
      case 404:
        return NotFoundFailure(
          message: parsedError.message,
          originalError: error,
          stackTrace: error.stackTrace,
        );
      case 422:
        return ValidationFailure(
          message: parsedError.message,
          code: parsedError.code ?? 'VALIDATION_ERROR',
          errors: parsedError.validationErrors,
          originalError: error,
          stackTrace: error.stackTrace,
        );
      case 409:
      case 412:
      case 428:
        return UnknownFailure(
          message: parsedError.message ?? LocaleKeys.errors_unexpected.tr(),
          code: parsedError.code ?? 'HTTP_$statusCode',
          originalError: error,
          stackTrace: error.stackTrace,
        );
      case 429:
        return ServerFailure(
          message: LocaleKeys.errors_too_many_requests.tr(),
          code: 'TOO_MANY_REQUESTS',
        );
      case 500:
      case 502:
      case 503:
      case 504:
        return ServerFailure(
          message: parsedError.message,
          code:
              parsedError.code ??
              (statusCode == 503 ? 'SERVICE_UNAVAILABLE' : 'SERVER_ERROR'),
          statusCode: statusCode,
          originalError: error,
          stackTrace: error.stackTrace,
        );
      default:
        return UnknownFailure(
          message: parsedError.message ?? LocaleKeys.errors_unexpected.tr(),
          code: 'HTTP_$statusCode',
          originalError: error,
          stackTrace: error.stackTrace,
        );
    }
  }
}

class _ParsedResponseError {
  final String? message;
  final String? code;
  final Map<String, List<String>>? validationErrors;

  const _ParsedResponseError({this.message, this.code, this.validationErrors});

  factory _ParsedResponseError.from(dynamic data) {
    if (data is String && data.isNotEmpty) {
      return _ParsedResponseError(message: data);
    }

    if (data is! Map<String, dynamic>) {
      return const _ParsedResponseError();
    }

    final validationErrors = _validationErrorsFrom(data['errors']);
    final responseMessage = _messageFrom(data);
    final message = responseMessage ?? validationErrors?.values.first.first;

    return _ParsedResponseError(
      message: message,
      code: data['code'] is String ? data['code'] as String : null,
      validationErrors: validationErrors,
    );
  }

  static String? _messageFrom(Map<String, dynamic> data) {
    return data['message']?.toString() ??
        data['msg']?.toString() ??
        (data['error'] is Map
            ? data['error']['message']?.toString()
            : data['error']?.toString());
  }

  static Map<String, List<String>>? _validationErrorsFrom(dynamic errors) {
    if (errors is! Map) return null;

    final validationErrors = errors.map(
      (key, value) => MapEntry(
        key.toString(),
        value is List
            ? value.map((item) => item.toString()).toList()
            : [value.toString()],
      ),
    );

    return validationErrors.isEmpty ? null : validationErrors;
  }
}

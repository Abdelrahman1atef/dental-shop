import 'package:easy_localization/easy_localization.dart';

import 'failure_base.dart';

class ServerFailure extends Failure {
  final int? statusCode;

  ServerFailure({
    String? message,
    super.code = 'SERVER_ERROR',
    this.statusCode,
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.server'.tr());
}

class NetworkFailure extends Failure {
  NetworkFailure({
    String? message,
    super.code = 'NETWORK_ERROR',
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.network'.tr());
}

class NoInternetFailure extends Failure {
  NoInternetFailure({
    String? message,
    super.code = 'NO_INTERNET',
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.no_internet'.tr());
}

class TimeoutFailure extends Failure {
  TimeoutFailure({
    String? message,
    super.code = 'TIMEOUT',
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.timeout'.tr());
}

class CacheFailure extends Failure {
  CacheFailure({
    String? message,
    super.code = 'CACHE_ERROR',
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.cache'.tr());
}

class AuthFailure extends Failure {
  AuthFailure({
    String? message,
    super.code = 'AUTH_ERROR',
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.unauthorized'.tr());
}

class PermissionFailure extends Failure {
  PermissionFailure({
    String? message,
    super.code = 'PERMISSION_ERROR',
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.forbidden'.tr());
}

class NotFoundFailure extends Failure {
  NotFoundFailure({
    String? message,
    super.code = 'NOT_FOUND',
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.not_found'.tr());
}

class ValidationFailure extends Failure {
  final Map<String, List<String>>? errors;

  ValidationFailure({
    String? message,
    super.code = 'VALIDATION_ERROR',
    this.errors,
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.invalid_input'.tr());
}

class BadRequestFailure extends Failure {
  BadRequestFailure({
    String? message,
    super.code = 'BAD_REQUEST',
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.bad_request'.tr());
}

class NoDataFailure extends Failure {
  NoDataFailure({
    String? message,
    super.code = 'NO_DATA',
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.no_data'.tr());
}

class UnknownFailure extends Failure {
  UnknownFailure({
    String? message,
    super.code = 'UNKNOWN_ERROR',
    super.originalError,
    super.stackTrace,
  }) : super(message: message ?? 'errors.unexpected'.tr());
}

import 'package:easy_localization/easy_localization.dart';

import '../../localization/locale_keys.g.dart';
import 'failure_base.dart';
import 'failure_types.dart';

extension FailureExtensions on Failure {
  bool get isNetworkError =>
      this is NetworkFailure ||
      this is NoInternetFailure ||
      this is TimeoutFailure;

  bool get isServerError => this is ServerFailure;

  bool get isCacheError => this is CacheFailure;

  bool get isValidationError => this is ValidationFailure;

  bool get isAuthError => this is AuthFailure || this is PermissionFailure;

  bool get shouldLogout => this is AuthFailure;

  String get userMessage {
    if (isNetworkError) {
      return LocaleKeys.errors_check_internet.tr();
    }

    if (isServerError) {
      return LocaleKeys.errors_server_try_later.tr();
    }

    if (isAuthError) {
      return LocaleKeys.errors_login_again.tr();
    }

    if (isValidationError) {
      return LocaleKeys.errors_check_input.tr();
    }

    return message;
  }

  Map<String, List<String>>? get validationErrors {
    if (this is ValidationFailure) {
      return (this as ValidationFailure).errors;
    }
    return null;
  }
}

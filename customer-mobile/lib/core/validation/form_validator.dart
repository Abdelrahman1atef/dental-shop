import 'package:easy_localization/easy_localization.dart';

import '../localization/locale_keys.g.dart';

class FormValidator {
  static String? validateName(String? value) {
    if (value == null || value.trim().isEmpty) {
      return LocaleKeys.validation_required.tr();
    }
    return null;
  }

  static String? validatePhone(String? value) {
    if (value == null || value.trim().isEmpty) {
      return LocaleKeys.validation_required_phone.tr();
    }
    if (value.length < 8) {
      return LocaleKeys.validation_invalid_phone.tr();
    }
    return null;
  }

  static String? validateEmail(String? value) {
    if (value == null || value.trim().isEmpty) {
      return LocaleKeys.validation_required_email.tr();
    }
    final emailRegex = RegExp(r'^[\w-\.]+@([\w-]+\.)+[\w-]{2,4}$');
    if (!emailRegex.hasMatch(value)) {
      return LocaleKeys.validation_invalid_email.tr();
    }
    return null;
  }

  static String? validateRequired(dynamic value, String errorMessage) {
    if (value == null || (value is String && value.trim().isEmpty)) {
      return errorMessage;
    }
    return null;
  }

  static String? validatePassword(String? value) {
    if (value == null || value.isEmpty) {
      return LocaleKeys.validation_required_password.tr();
    }
    if (value.length < 6) {
      return LocaleKeys.validation_password_too_short.tr();
    }
    return null;
  }

  static String? validateConfirmPassword(String? value, String? password) {
    if (value == null || value.isEmpty) {
      return LocaleKeys.validation_required_confirm_password.tr();
    }
    if (value != password) {
      return LocaleKeys.validation_passwords_do_not_match.tr();
    }
    return null;
  }
}

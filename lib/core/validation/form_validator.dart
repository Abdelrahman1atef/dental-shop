import 'package:easy_localization/easy_localization.dart';

class FormValidator {
  static String? validateName(String? value) {
    if (value == null || value.trim().isEmpty) {
      return 'validation.required'.tr();
    }
    return null;
  }

  static String? validatePhone(String? value) {
    if (value == null || value.trim().isEmpty) {
      return 'validation.required_phone'.tr();
    }
    if (value.length < 8) {
      return 'validation.invalid_phone'.tr();
    }
    return null;
  }

  static String? validateEmail(String? value) {
    if (value == null || value.trim().isEmpty) {
      return 'validation.required_email'.tr();
    }
    final emailRegex = RegExp(r'^[\w-\.]+@([\w-]+\.)+[\w-]{2,4}$');
    if (!emailRegex.hasMatch(value)) {
      return 'validation.invalid_email'.tr();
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
      return 'validation.required_password'.tr();
    }
    if (value.length < 6) {
      return 'validation.password_too_short'.tr();
    }
    return null;
  }

  static String? validateConfirmPassword(String? value, String? password) {
    if (value == null || value.isEmpty) {
      return 'validation.required_confirm_password'.tr();
    }
    if (value != password) {
      return 'validation.passwords_do_not_match'.tr();
    }
    return null;
  }
}

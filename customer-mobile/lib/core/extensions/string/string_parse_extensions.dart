import 'package:flutter/material.dart';

import 'string_digit_extensions.dart';

/// Parsing a string into another type.
extension StringParseExtensions on String {
  /// Parses to a double, defaulting to 0. Arabic-Indic digits are normalized
  /// first, so `'١٢٣'` gives `123` — see [StringDigitExtensions.toEnglishDigits].
  double toDouble() => double.tryParse(toEnglishDigits) ?? 0;

  /// Parses a hex color, with or without a leading `#`, and with or without an
  /// alpha channel. Returns null if the string is not a valid hex color.
  ///
  /// Prefer a token from `AppColors` — this is for colors that only exist at
  /// runtime (an API response, remote config).
  Color? toColor() {
    var hexColor = replaceAll("#", "");
    if (hexColor.length == 6) {
      hexColor = "FF$hexColor";
    }
    if (hexColor.length == 8) {
      final value = int.tryParse(hexColor, radix: 16);
      return value == null ? null : Color(value);
    }
    return null;
  }
}

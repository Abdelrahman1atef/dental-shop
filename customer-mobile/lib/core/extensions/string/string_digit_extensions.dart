/// Digit-script conversion.
///
/// The app is Arabic-first, so text coming from the user (typed on an Arabic
/// keyboard) or from a formatted date can contain Arabic-Indic digits. Anything
/// that leaves the UI — an API payload, `int.parse`, a phone number, an OTP —
/// must be normalized to ASCII digits first.
///
/// This file is intentionally dependency-free (pure Dart, no Flutter) so the
/// data layer can use it without pulling in the widget tree. It is re-exported
/// from `extensions.dart`, so UI code that already imports that file gets it
/// for free.
extension StringDigitExtensions on String {
  /// Arabic-Indic `٠-٩` (U+0660) and Extended/Persian `۰-۹` (U+06F0).
  static const int _arabicIndicZero = 0x0660;
  static const int _extendedArabicIndicZero = 0x06F0;
  static const int _asciiZero = 0x30;

  /// Converts every Arabic-Indic digit to its ASCII equivalent, and the Arabic
  /// decimal (`٫`) / thousands (`٬`) separators to `.` and `,`.
  ///
  /// Non-digit characters are left untouched, and a string that is already
  /// ASCII comes back unchanged:
  ///
  /// ```dart
  /// '٠١٢٣٤٥٦٧٨٩'.toEnglishDigits;  // '0123456789'
  /// '٠١٢ ريال'.toEnglishDigits;     // '012 ريال'
  /// '١٢٣٫٤٥'.toEnglishDigits;       // '123.45'
  /// '0550000000'.toEnglishDigits;   // '0550000000'
  /// ```
  String get toEnglishDigits {
    if (isEmpty) return this;
    final buffer = StringBuffer();
    for (final rune in runes) {
      if (rune >= _arabicIndicZero && rune <= _arabicIndicZero + 9) {
        buffer.writeCharCode(rune - _arabicIndicZero + _asciiZero);
      } else if (rune >= _extendedArabicIndicZero &&
          rune <= _extendedArabicIndicZero + 9) {
        buffer.writeCharCode(rune - _extendedArabicIndicZero + _asciiZero);
      } else if (rune == 0x066B) {
        buffer.write('.'); // Arabic decimal separator
      } else if (rune == 0x066C) {
        buffer.write(','); // Arabic thousands separator
      } else {
        buffer.writeCharCode(rune);
      }
    }
    return buffer.toString();
  }

  /// Converts every ASCII digit to Arabic-Indic. Display only — never send the
  /// result to an API or feed it to `int.parse`.
  String get toArabicDigits {
    if (isEmpty) return this;
    final buffer = StringBuffer();
    for (final rune in runes) {
      if (rune >= _asciiZero && rune <= _asciiZero + 9) {
        buffer.writeCharCode(rune - _asciiZero + _arabicIndicZero);
      } else {
        buffer.writeCharCode(rune);
      }
    }
    return buffer.toString();
  }
}

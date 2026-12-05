import '../extensions/string/string_digit_extensions.dart';

/// Safe JSON and dynamic value parsing utilities
class ParseUtils {
  ParseUtils._();

  /// Safely parse any dynamic value to int, defaulting to 0.
  ///
  /// Arabic-Indic digits are normalized first, so `'١٢٣'` parses to `123`
  /// instead of silently falling back to `0`.
  static int ensureInt(dynamic value) {
    if (value == null) return 0;
    if (value is num) return value.toInt();
    if (value is String) return int.tryParse(value.toEnglishDigits) ?? 0;
    return 0;
  }

  /// Safely parse any dynamic value to String, defaulting to empty string
  static String ensureString(dynamic value) {
    if (value == null) return '';
    if (value is String) return value;
    return value.toString();
  }

  /// Safely parse any dynamic value to double, defaulting to 0.0.
  ///
  /// Arabic-Indic digits and the Arabic decimal separator are normalized first,
  /// so `'١٢٣٫٤٥'` parses to `123.45`.
  static double ensureDouble(dynamic value) {
    if (value == null) return 0.0;
    if (value is num) return value.toDouble();
    if (value is String) return double.tryParse(value.toEnglishDigits) ?? 0.0;
    return 0.0;
  }

  /// Safely parse any dynamic value to bool, defaulting to false
  static bool ensureBool(dynamic value) {
    if (value == null) return false;
    if (value is bool) return value;
    if (value is num) return value != 0;
    if (value is String) {
      final lowercase = value.toLowerCase();
      return lowercase == 'true' || lowercase == '1';
    }
    return false;
  }

  /// Safely parse a JSON array of objects into a `List<T>`, defaulting to `[]`.
  ///
  /// A missing key, `null`, or a value that is not a list all yield an empty
  /// list instead of throwing, and non-map entries inside the list are skipped.
  /// Use this instead of `(json['x'] as List).map(...)`, which throws a
  /// `TypeError` the moment the backend sends an object where a list was
  /// expected.
  ///
  /// ```dart
  /// faqs: ParseUtils.ensureList(json['faqs'], FaqItemModel.fromJson),
  /// ```
  static List<T> ensureList<T>(
    dynamic value,
    T Function(Map<String, dynamic> json) parser,
  ) {
    if (value is! List) return const [];
    return value.whereType<Map<String, dynamic>>().map(parser).toList();
  }

  /// Safely parse a JSON array of scalars into a `List<String>`, defaulting
  /// to `[]`. Entries are coerced with [ensureString].
  static List<String> ensureStringList(dynamic value) {
    if (value is! List) return const [];
    return value.map(ensureString).toList();
  }

  /// Safely parse a nested JSON object to `Map<String, dynamic>`, defaulting
  /// to `{}`. Use this instead of `json['x'] as Map<String, dynamic>`.
  static Map<String, dynamic> ensureMap(dynamic value) {
    if (value is Map<String, dynamic>) return value;
    if (value is Map) {
      return value.map((key, val) => MapEntry(ensureString(key), val));
    }
    return const {};
  }
}

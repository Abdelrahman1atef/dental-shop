import 'package:easy_localization/easy_localization.dart';

/// Formatting a `DateTime` for display or for the API.
extension DateTimeExtensions on DateTime {
  /// `'2026-07-20 14:30'` — always English digits, safe to send to the API.
  String get formatedDateTime =>
      DateFormat("yyyy-MM-dd HH:mm", "en").format(this);
}

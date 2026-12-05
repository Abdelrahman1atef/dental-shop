import 'package:easy_localization/easy_localization.dart';

import '../../router/app_router.dart';

/// Formatting a date that arrives from the backend as a string.
///
/// All of these parse with `DateTime.tryParse`, so an unparsable string falls
/// back to "now" rather than throwing.
extension StringDateExtensions on String {
  /// `'2026-07-20T14:30:00'.formateDate` -> `'2026-07-20 14:30'`
  String get formateDate {
    final date = DateTime.tryParse(this) ?? DateTime.now();
    return DateFormat("yyyy-MM-dd HH:mm", "en").format(date);
  }

  /// `'2026-07-20T14:30:00'.formateDateTime` -> `'2026-07-20 14:30:00'`
  String get formateDateTime {
    final date = DateTime.tryParse(this) ?? DateTime.now();
    return DateFormat("yyyy-MM-dd HH:mm:ss", "en").format(date);
  }

  /// `'2026-07-20T14:30:00'.formateDateOnly` -> `'2026-07-20'`
  String get formateDateOnly {
    final date = DateTime.tryParse(this) ?? DateTime.now();
    return DateFormat("yyyy-MM-dd", "en").format(date);
  }

  /// Converts a 12-hour time to 24-hour, e.g. `'02:30 PM'` -> `'14:30'`.
  /// Parsed in the current locale, formatted in English for the API.
  String get to24h {
    final lang =
        AppRouter.navigatorKey.currentContext?.locale.languageCode ?? 'en';
    final parsed = DateFormat("hh:mm a", lang).parse(this);
    return DateFormat("HH:mm", "en_us").format(parsed);
  }

  /// Formats for display in the user's current language. Returns the original
  /// string unchanged if it is not a date, and `''` if it is empty.
  String formattedDate([String format = "d - M - y"]) {
    if (isEmpty) return "";
    final date = DateTime.tryParse(this);
    if (date == null) return this;
    return DateFormat(
      format,
      AppRouter.navigatorKey.currentContext?.locale.languageCode == 'ar'
          ? "ar"
          : 'en',
    ).format(date);
  }
}

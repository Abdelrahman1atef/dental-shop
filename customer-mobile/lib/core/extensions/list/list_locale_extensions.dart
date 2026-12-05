import 'package:easy_localization/easy_localization.dart';

import '../../router/app_router.dart';

/// Locale-aware list helpers.
extension ListLocaleExtensions<T> on List<T> {
  /// Reverses the list in Arabic (RTL) and leaves it as-is in English.
  ///
  /// Only for lists whose *visual* order should mirror with the layout —
  /// a stepper, a row of progress dots. Do not use it on data lists; wrap the
  /// widget in a `Directionality` instead.
  List<T> get reverseLocal =>
      AppRouter.navigatorKey.currentContext?.locale.languageCode == 'ar'
      ? reversed.toList()
      : this;
}

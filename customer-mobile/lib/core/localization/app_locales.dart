import 'package:flutter/widgets.dart';

/// Single source of truth for the app's locale configuration.
abstract class AppLocales {
  AppLocales._();

  static const Locale arabic = Locale('ar');
  static const Locale english = Locale('en');
  static const List<Locale> supported = [arabic, english];
  static const Locale fallback = arabic;
  static const String translationsPath = 'assets/translations';
}

import 'package:flutter/material.dart';

/// One complete set of color values. The app ships two — [AppPalette.light] and
/// [AppPalette.dark] — and `AppColors` reads from whichever one is active.
///
/// **Starting a new project from this base?** Edit the brand values in both
/// palettes (the first block of each) and leave the rest alone.
///
/// Every field is a *role*, not a shade. `accentLight` means "the muted
/// background for accent content" — in the light palette that is a pale gold,
/// in the dark palette it is a deep gold-brown. Both satisfy the same role, so
/// a widget written against the role works in either theme.
@immutable
class AppPalette {
  const AppPalette({
    required this.brightness,
    required this.primary,
    required this.primaryLight,
    required this.primaryDark,
    required this.primary50,
    required this.accent,
    required this.accentLight,
    required this.accentDark,
    required this.secondary,
    required this.onPrimary,
    required this.gray50,
    required this.gray100,
    required this.gray200,
    required this.gray300,
    required this.gray400,
    required this.gray600,
    required this.gray800,
    required this.success,
    required this.successLight,
    required this.successDark,
    required this.warning,
    required this.warningLight,
    required this.warningDark,
    required this.error,
    required this.errorLight,
    required this.errorDark,
    required this.info,
    required this.infoLight,
    required this.background,
    required this.surface,
    required this.surfaceAlt,
    required this.border,
    required this.borderSoft,
    required this.disabled,
    required this.textPrimary,
    required this.textSecondary,
    required this.shimmerBase,
    required this.shimmerHighlight,
  });

  final Brightness brightness;

  // === Brand ===
  final Color primary;
  final Color primaryLight;
  final Color primaryDark;
  final Color primary50;
  final Color accent;
  final Color accentLight;
  final Color accentDark;
  final Color secondary;

  /// Foreground on top of [primary] — stays near-white in both themes.
  final Color onPrimary;

  // === Neutrals ===
  final Color gray50;
  final Color gray100;
  final Color gray200;
  final Color gray300;
  final Color gray400;
  final Color gray600;
  final Color gray800;

  // === Semantic ===
  final Color success;
  final Color successLight;
  final Color successDark;
  final Color warning;
  final Color warningLight;
  final Color warningDark;
  final Color error;
  final Color errorLight;
  final Color errorDark;
  final Color info;
  final Color infoLight;

  // === Surfaces ===
  final Color background;
  final Color surface;
  final Color surfaceAlt;
  final Color border;
  final Color borderSoft;
  final Color disabled;

  // === Text ===
  final Color textPrimary;
  final Color textSecondary;

  // === Effects ===
  final Color shimmerBase;
  final Color shimmerHighlight;

  bool get isDark => brightness == Brightness.dark;

  // ==========================================================================
  // Light
  // ==========================================================================
  static const AppPalette light = AppPalette(
    brightness: Brightness.light,

    // Brand — change these per project
    primary: Color(0xFF0E6E78),
    primaryLight: Color(0xFF2D8991),
    primaryDark: Color(0xFF07555D),
    primary50: Color(0xFFE7F3F4),
    accent: Color(0xFF3D5159),
    accentLight: Color(0xFFEEF2F4),
    accentDark: Color(0xFF263B43),
    secondary: Color(0xFF3D5159),
    onPrimary: Color(0xFFFFFFFF),

    gray50: Color(0xFFF5F8F9),
    gray100: Color(0xFFEEF2F4),
    gray200: Color(0xFFDDE5E8),
    gray300: Color(0xFFB9C7CC),
    gray400: Color(0xFF75868E),
    gray600: Color(0xFF596C74),
    gray800: Color(0xFF12262E),

    success: Color(0xFF1F7A50),
    successLight: Color(0xFFE6F4EC),
    successDark: Color(0xFF145B3A),
    warning: Color(0xFF8F5B0C),
    warningLight: Color(0xFFFCF3E3),
    warningDark: Color(0xFF714600),
    error: Color(0xFFB3342C),
    errorLight: Color(0xFFFBEAE8),
    errorDark: Color(0xFF8D2923),
    info: Color(0xFF2F5FA7),
    infoLight: Color(0xFFEAF0FA),

    background: Color(0xFFF5F8F9),
    surface: Color(0xFFFFFFFF),
    surfaceAlt: Color(0xFFF8FAFB),
    border: Color(0xFFDDE5E8),
    borderSoft: Color(0xFFEEF2F4),
    disabled: Color(0xFFB9C7CC),

    textPrimary: Color(0xFF12262E),
    textSecondary: Color(0xFF596C74),

    shimmerBase: Color(0xFFCEE0E3),
    shimmerHighlight: Color(0xFFF9FAFB),
  );

  // ==========================================================================
  // Dark
  //
  // Brand hues are lifted (a mid-tone brand color goes muddy on a dark
  // background), the neutral ramp is inverted so `gray800` stays "the strongest
  // text tone", and every `…Light` role becomes a deep tint while every
  // `…Dark` role becomes the bright readable tone on top of it.
  // ==========================================================================
  static const AppPalette dark = AppPalette(
    brightness: Brightness.dark,

    // Brand — change these per project
    primary: Color(0xFF43B4BC),
    primaryLight: Color(0xFF69C9CF),
    primaryDark: Color(0xFF0E6E78),
    primary50: Color(0xFF14363A),
    accent: Color(0xFFC1D4D8),
    accentLight: Color(0xFF26383C),
    accentDark: Color(0xFFE4EEF0),
    secondary: Color(0xFFB8C9CD),
    onPrimary: Color(0xFF082C30),

    gray50: Color(0xFF111A1D),
    gray100: Color(0xFF1B292D),
    gray200: Color(0xFF293A3F),
    gray300: Color(0xFF3D5159),
    gray400: Color(0xFF75868E),
    gray600: Color(0xFFB8C8CC),
    gray800: Color(0xFFEAF1F2),

    success: Color(0xFF22C55E),
    successLight: Color(0xFF10281A),
    successDark: Color(0xFF6EE7A0),
    warning: Color(0xFFF59E0B),
    warningLight: Color(0xFF2E2410),
    warningDark: Color(0xFFFBBF24),
    error: Color(0xFFEF4444),
    errorLight: Color(0xFF331717),
    errorDark: Color(0xFFFCA5A5),
    info: Color(0xFF38BDF8),
    infoLight: Color(0xFF102A3A),

    background: Color(0xFF111A1D),
    surface: Color(0xFF182326),
    surfaceAlt: Color(0xFF202D31),
    border: Color(0xFF34464B),
    borderSoft: Color(0xFF29383C),
    disabled: Color(0xFF3D5159),

    textPrimary: Color(0xFFEAF1F2),
    textSecondary: Color(0xFFB8C8CC),

    shimmerBase: Color(0xFF1E262B),
    shimmerHighlight: Color(0xFF2A343A),
  );
}

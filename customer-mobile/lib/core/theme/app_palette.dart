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
    primary: Color(0xFF1A7A5E),
    primaryLight: Color(0xFF2ABFA0),
    primaryDark: Color(0xFF0D4A3A),
    primary50: Color(0xFFE0F5F1),
    accent: Color(0xFFC9A227),
    accentLight: Color(0xFFF5E6B8),
    accentDark: Color(0xFF7A5A00),
    secondary: Color(0xFF6B5F4E),
    onPrimary: Color(0xFFFFFFFF),

    gray50: Color(0xFFF9FAFB),
    gray100: Color(0xFFF3F4F6),
    gray200: Color(0xFFE5E7EB),
    gray300: Color(0xFFCBD5E1),
    gray400: Color(0xFF9CA3AF),
    gray600: Color(0xFF64748B),
    gray800: Color(0xFF1F2937),

    success: Color(0xFF22C55E),
    successLight: Color(0xFFDCFCE7),
    successDark: Color(0xFF2D6E2D),
    warning: Color(0xFFF59E0B),
    warningLight: Color(0xFFFEF3C7),
    warningDark: Color(0xFF8A4F00),
    error: Color(0xFFEF4444),
    errorLight: Color(0xFFFEE2E2),
    errorDark: Color(0xFF8B1F1F),
    info: Color(0xFF1D92CC),
    infoLight: Color(0xFFBAE6FD),

    background: Color(0xFFF5F5F7),
    surface: Color(0xFFFFFFFF),
    surfaceAlt: Color(0xFFFAFAF7),
    border: Color(0xFFE5E7EB),
    borderSoft: Color(0xFFEEECEA),
    disabled: Color(0xFFCBD5E1),

    textPrimary: Color(0xFF1F2937),
    textSecondary: Color(0xFF9CA3AF),

    shimmerBase: Color(0xFFA8D5C8),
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
    primary: Color(0xFF2ABFA0),
    primaryLight: Color(0xFF5FD9C0),
    primaryDark: Color(0xFF1A7A5E),
    primary50: Color(0xFF12332C),
    accent: Color(0xFFD4AF37),
    accentLight: Color(0xFF3A3115),
    accentDark: Color(0xFFE8C86A),
    secondary: Color(0xFFB8A98A),
    onPrimary: Color(0xFF06231C),

    gray50: Color(0xFF11171B),
    gray100: Color(0xFF1B2227),
    gray200: Color(0xFF2A343A),
    gray300: Color(0xFF3D4A52),
    gray400: Color(0xFF94A3B8),
    gray600: Color(0xFFCBD5E1),
    gray800: Color(0xFFF1F5F9),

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

    background: Color(0xFF0F1417),
    surface: Color(0xFF171D21),
    surfaceAlt: Color(0xFF1E262B),
    border: Color(0xFF2A343A),
    borderSoft: Color(0xFF232B30),
    disabled: Color(0xFF3D4A52),

    textPrimary: Color(0xFFF1F5F9),
    textSecondary: Color(0xFF94A3B8),

    shimmerBase: Color(0xFF1E262B),
    shimmerHighlight: Color(0xFF2A343A),
  );
}

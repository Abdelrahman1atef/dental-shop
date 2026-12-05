import 'package:flutter/material.dart';

import 'app_palette.dart';

/// The app's color design system — the single source of truth for every color.
///
/// Every token below is a *role* that resolves against the active
/// [AppPalette], so `AppColors.surface` is white in the light theme and near
/// black in the dark theme with no change at the call site. The active palette
/// is swapped by `AppThemeManager` before the widget tree rebuilds.
///
/// Rules:
/// - No hex literal anywhere outside `app_palette.dart`.
/// - Need a lighter/darker shade of an existing token? Use
///   `color.withValues(alpha: ...)` — do **not** add a near-duplicate token.
/// - A new token is justified only by a new *role*, never by a new *shade*.
///   Add it to [AppPalette] (both palettes) and expose it here.
/// - Only [white], [black] and [transparent] are absolute. Use [white] for a
///   foreground on a colored background — for a card or sheet background use
///   [surface], which follows the theme.
abstract class AppColors {
  AppColors._();

  static AppPalette _palette = AppPalette.light;

  /// The palette currently in effect.
  static AppPalette get palette => _palette;

  /// True when the dark palette is active. For widget code prefer
  /// `context.isDark`, which rebuilds correctly.
  static bool get isDark => _palette.isDark;

  /// Swaps the active palette. Called by `AppThemeManager` — do not call this
  /// from feature code.
  static void apply(AppPalette palette) => _palette = palette;

  // ==========================================================================
  // Absolutes — identical in both themes
  // ==========================================================================
  static const Color white = Color(0xFFFFFFFF);
  static const Color black = Color(0xFF000000);
  static const Color transparent = Colors.transparent;

  // ==========================================================================
  // Brand
  // ==========================================================================
  static Color get primary => _palette.primary;
  static Color get primaryLight => _palette.primaryLight;
  static Color get primaryDark => _palette.primaryDark;
  static Color get primary50 => _palette.primary50;
  static Color get accent => _palette.accent;
  static Color get accentLight => _palette.accentLight;
  static Color get accentDark => _palette.accentDark;
  static Color get secondary => _palette.secondary;

  /// Foreground on top of [primary] — use this instead of [white] on a brand
  /// coloured button, so it stays readable in both themes.
  static Color get onPrimary => _palette.onPrimary;

  // ==========================================================================
  // Neutrals
  // ==========================================================================
  static Color get gray50 => _palette.gray50;
  static Color get gray100 => _palette.gray100;
  static Color get gray200 => _palette.gray200;
  static Color get gray300 => _palette.gray300;
  static Color get gray400 => _palette.gray400;
  static Color get gray600 => _palette.gray600;
  static Color get gray800 => _palette.gray800;

  // ==========================================================================
  // Semantic — each family is (base, Light background, Dark text/icon)
  // ==========================================================================
  static Color get success => _palette.success;
  static Color get successLight => _palette.successLight;
  static Color get successDark => _palette.successDark;

  static Color get warning => _palette.warning;
  static Color get warningLight => _palette.warningLight;
  static Color get warningDark => _palette.warningDark;

  static Color get error => _palette.error;
  static Color get errorLight => _palette.errorLight;
  static Color get errorDark => _palette.errorDark;

  static Color get info => _palette.info;
  static Color get infoLight => _palette.infoLight;

  // ==========================================================================
  // Surfaces
  // ==========================================================================
  /// Scaffold background.
  static Color get background => _palette.background;

  /// Cards, sheets, dialogs — anything raised above [background].
  static Color get surface => _palette.surface;

  /// Inset surfaces: inputs, wells, read-only fields.
  static Color get surfaceAlt => _palette.surfaceAlt;

  static Color get border => _palette.border;
  static Color get borderSoft => _palette.borderSoft;
  static Color get disabled => _palette.disabled;

  // ==========================================================================
  // Text
  // ==========================================================================
  static Color get textPrimary => _palette.textPrimary;
  static Color get textSecondary => _palette.textSecondary;

  // ==========================================================================
  // Effects
  // ==========================================================================
  static Color get gradientStart => _palette.primaryDark;
  static Color get gradientEnd => _palette.primaryLight;
  static Color get shimmerBase => _palette.shimmerBase;
  static Color get shimmerHighlight => _palette.shimmerHighlight;
}

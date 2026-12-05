import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'app_colors.dart';
import 'app_palette.dart';

/// Owns the app's theme mode: which one is active, persisting the user's
/// choice, and keeping [AppColors] pointed at the matching palette.
///
/// ## Light-only projects
///
/// Set [supportsDarkMode] to `false` and the app is locked to light: the stored
/// preference is ignored, the device setting is ignored, and the theme option
/// disappears from the More screen. That is the only change needed — no widget
/// code is touched.
class AppThemeManager {
  AppThemeManager._();

  static final AppThemeManager instance = AppThemeManager._();

  /// Flip to `false` for a project that ships light mode only.
  static const bool supportsDarkMode = false;

  static const String _storageKey = 'theme_mode';

  /// The active theme mode. `MaterialApp` listens to this.
  final ValueNotifier<ThemeMode> themeNotifier = ValueNotifier(
    ThemeMode.system,
  );

  ThemeMode get themeMode => themeNotifier.value;

  /// Restores the saved choice. Called once during boot, before `runApp`.
  Future<void> initialize() async {
    if (!supportsDarkMode) {
      _set(ThemeMode.light, persist: false);
    } else {
      final prefs = await SharedPreferences.getInstance();
      _set(
        _decode(prefs.getString(_storageKey)) ?? ThemeMode.system,
        persist: false,
      );
    }
    // Point AppColors at the right palette before the first frame, otherwise a
    // dark-mode user sees one light frame before `PaletteScope` catches up.
    syncPalette(
      resolvePalette(
        WidgetsBinding.instance.platformDispatcher.platformBrightness,
      ),
    );
  }

  /// Follows the device setting.
  void setSystemTheme() => _set(ThemeMode.system);

  void setLightTheme() => _set(ThemeMode.light);

  void setDarkTheme() => _set(ThemeMode.dark);

  void setThemeMode(ThemeMode mode) => _set(mode);

  /// Flips between light and dark, resolving `system` against the device first.
  void toggleTheme(BuildContext context) {
    final isDark = resolvePalette(
      MediaQuery.platformBrightnessOf(context),
    ).isDark;
    _set(isDark ? ThemeMode.light : ThemeMode.dark);
  }

  /// The palette that should be active for the current [themeMode], given the
  /// device brightness.
  AppPalette resolvePalette(Brightness platformBrightness) {
    if (!supportsDarkMode) return AppPalette.light;
    return switch (themeMode) {
      ThemeMode.light => AppPalette.light,
      ThemeMode.dark => AppPalette.dark,
      ThemeMode.system =>
        platformBrightness == Brightness.dark
            ? AppPalette.dark
            : AppPalette.light,
    };
  }

  /// Points [AppColors] at [palette]. Returns true when it actually changed, so
  /// the caller knows whether a rebuild is needed.
  bool syncPalette(AppPalette palette) {
    if (identical(AppColors.palette, palette)) return false;
    AppColors.apply(palette);
    return true;
  }

  void _set(ThemeMode mode, {bool persist = true}) {
    final resolved = supportsDarkMode ? mode : ThemeMode.light;
    themeNotifier.value = resolved;
    if (persist) _persist(resolved);
  }

  Future<void> _persist(ThemeMode mode) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_storageKey, mode.name);
  }

  ThemeMode? _decode(String? value) {
    if (value == null) return null;
    for (final mode in ThemeMode.values) {
      if (mode.name == value) return mode;
    }
    return null;
  }

  void dispose() => themeNotifier.dispose();
}

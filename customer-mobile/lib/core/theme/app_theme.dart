import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'app_palette.dart';
import 'app_spacing.dart';
import 'app_typography.dart';

/// The app's `ThemeData`, built from an [AppPalette] so light and dark share
/// one definition and can never drift apart.
///
/// Add a widget theme here rather than restyling the same widget in every
/// screen.
abstract class AppTheme {
  AppTheme._();

  static ThemeData get light => _build(AppPalette.light);
  static ThemeData get dark => _build(AppPalette.dark);

  static ThemeData _build(AppPalette palette) {
    final isDark = palette.isDark;

    return ThemeData(
      useMaterial3: true,
      brightness: palette.brightness,
      fontFamily: AppStyles.fontFamily,
      scaffoldBackgroundColor: palette.background,
      canvasColor: palette.background,
      dividerColor: palette.border,

      colorScheme: ColorScheme(
        brightness: palette.brightness,
        primary: palette.primary,
        onPrimary: palette.onPrimary,
        secondary: palette.accent,
        onSecondary: palette.textPrimary,
        surface: palette.surface,
        onSurface: palette.textPrimary,
        error: palette.error,
        onError: palette.onPrimary,
        outline: palette.border,
      ),

      textTheme: _textTheme(palette),

      appBarTheme: AppBarTheme(
        backgroundColor: palette.background,
        foregroundColor: palette.textPrimary,
        elevation: 0,
        centerTitle: true,
        iconTheme: IconThemeData(color: palette.textPrimary),
        titleTextStyle: AppStyles.s16Bold.withColor(palette.textPrimary),
        systemOverlayStyle: SystemUiOverlayStyle(
          statusBarColor: palette.primary,
          statusBarIconBrightness: Brightness.light,
          statusBarBrightness: isDark ? Brightness.dark : Brightness.light,
        ),
      ),

      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: palette.primary,
          foregroundColor: palette.onPrimary,
          disabledBackgroundColor: palette.disabled,
          elevation: 0,
          padding: const EdgeInsets.symmetric(
            vertical: AppSizes.s16,
            horizontal: AppSizes.s24,
          ),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(AppSizes.rPill),
          ),
          textStyle: AppStyles.s15Bold,
        ),
      ),

      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: palette.surfaceAlt,
        contentPadding: const EdgeInsets.symmetric(
          horizontal: AppSizes.s16,
          vertical: AppSizes.s12,
        ),
        border: _inputBorder(palette.gray400),
        enabledBorder: _inputBorder(palette.gray400),
        focusedBorder: _inputBorder(palette.primary),
        errorBorder: _inputBorder(palette.error),
        focusedErrorBorder: _inputBorder(palette.error),
        hintStyle: AppStyles.s12Medium.withColor(palette.textSecondary),
        labelStyle: AppStyles.s15Regular.withColor(palette.textPrimary),
      ),

      cardTheme: CardThemeData(
        color: palette.surface,
        elevation: 0,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppSizes.r16),
          side: BorderSide(color: palette.gray400),
        ),
      ),

      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: palette.surface,
        surfaceTintColor: Colors.transparent,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(
            top: Radius.circular(AppSizes.r24),
          ),
        ),
      ),

      dialogTheme: DialogThemeData(
        backgroundColor: palette.surface,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(AppSizes.r16),
        ),
      ),

      dividerTheme: DividerThemeData(color: palette.border, thickness: 1),

      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size.fromHeight(48),
          backgroundColor: palette.primary,
          foregroundColor: palette.onPrimary,
          disabledBackgroundColor: palette.disabled,
          padding: const EdgeInsets.symmetric(
            horizontal: AppSizes.s20,
            vertical: AppSizes.s12,
          ),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(AppSizes.r12),
          ),
          textStyle: AppStyles.s15SemiBold,
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size.fromHeight(48),
          foregroundColor: palette.textPrimary,
          side: BorderSide(color: palette.border),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(AppSizes.r12),
          ),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          minimumSize: const Size(48, 48),
          foregroundColor: palette.primary,
        ),
      ),

      iconTheme: IconThemeData(color: palette.textPrimary),

      switchTheme: SwitchThemeData(
        thumbColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected)
              ? palette.primary
              : palette.gray400,
        ),
        trackColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected)
              ? palette.primary.withValues(alpha: 0.4)
              : palette.gray200,
        ),
      ),
    );
  }

  static TextTheme _textTheme(AppPalette palette) {
    final primary = palette.textPrimary;
    return TextTheme(
      displayLarge: AppStyles.s28ExtraBold.withColor(primary),
      displayMedium: AppStyles.s22ExtraBold.withColor(primary),
      headlineMedium: AppStyles.s22ExtraBold.withColor(primary),
      titleMedium: AppStyles.s19ExtraBold.withColor(primary),
      bodyLarge: AppStyles.s15Regular.withColor(primary),
      bodyMedium: AppStyles.s15Regular.withColor(primary),
      labelSmall: AppStyles.s12Medium.withColor(palette.textSecondary),
    );
  }

  static OutlineInputBorder _inputBorder(Color color) => OutlineInputBorder(
    borderRadius: BorderRadius.circular(AppSizes.r12),
    borderSide: BorderSide(color: color),
  );
}

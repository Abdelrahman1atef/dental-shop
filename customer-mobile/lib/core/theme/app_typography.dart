import 'package:flutter/material.dart';

import 'app_colors.dart';

/// The single source of truth for every text style in the app.
///
/// Usage: `AppStyles.s12Medium.primary`, `AppStyles.s16Bold.white`,
/// `AppStyles.s14Regular.withColor(someColor)`.
///
/// Naming is `s<size><Weight>`: `Light` w300, `Regular` w400, `Medium` w500,
/// `SemiBold` w600, `Bold` w700, `ExtraBold` w800. For w900 (or any off-scale
/// size) use `AppStyles.of(size, weight)` / `32.0.black`.
///
/// The font family is declared **once** in [fontFamily] — change it there and
/// the whole app follows.
abstract class AppStyles {
  /// The one and only font family used across the app.
  static const String fontFamily = 'Cairo';

  /// Default line height. Large sizes use [_tightHeight] so headings do not
  /// get airy.
  static const double _height = 1.5;
  static const double _tightHeight = 1.2;

  static TextStyle _style(double size, {FontWeight? weight}) => TextStyle(
    fontFamily: fontFamily,
    fontSize: size,
    fontWeight: weight,
    height: size >= 32 ? _tightHeight : _height,
    color: AppColors.textPrimary,
  );

  // === 10px ===
  static TextStyle get s10 => _style(10);
  static TextStyle get s10Light => _style(10, weight: FontWeight.w300);
  static TextStyle get s10Regular => _style(10, weight: FontWeight.w400);
  static TextStyle get s10Medium => _style(10, weight: FontWeight.w500);
  static TextStyle get s10SemiBold => _style(10, weight: FontWeight.w600);
  static TextStyle get s10Bold => _style(10, weight: FontWeight.w700);
  static TextStyle get s10ExtraBold => _style(10, weight: FontWeight.w800);

  // === 11px ===
  static TextStyle get s11 => _style(11);
  static TextStyle get s11Light => _style(11, weight: FontWeight.w300);
  static TextStyle get s11Regular => _style(11, weight: FontWeight.w400);
  static TextStyle get s11Medium => _style(11, weight: FontWeight.w500);
  static TextStyle get s11SemiBold => _style(11, weight: FontWeight.w600);
  static TextStyle get s11Bold => _style(11, weight: FontWeight.w700);
  static TextStyle get s11ExtraBold => _style(11, weight: FontWeight.w800);

  // === 12px ===
  static TextStyle get s12 => _style(12);
  static TextStyle get s12Light => _style(12, weight: FontWeight.w300);
  static TextStyle get s12Regular => _style(12, weight: FontWeight.w400);
  static TextStyle get s12Medium => _style(12, weight: FontWeight.w500);
  static TextStyle get s12SemiBold => _style(12, weight: FontWeight.w600);
  static TextStyle get s12Bold => _style(12, weight: FontWeight.w700);
  static TextStyle get s12ExtraBold => _style(12, weight: FontWeight.w800);

  // === 13px ===
  static TextStyle get s13 => _style(13);
  static TextStyle get s13Light => _style(13, weight: FontWeight.w300);
  static TextStyle get s13Regular => _style(13, weight: FontWeight.w400);
  static TextStyle get s13Medium => _style(13, weight: FontWeight.w500);
  static TextStyle get s13SemiBold => _style(13, weight: FontWeight.w600);
  static TextStyle get s13Bold => _style(13, weight: FontWeight.w700);
  static TextStyle get s13ExtraBold => _style(13, weight: FontWeight.w800);

  // === 14px ===
  static TextStyle get s14 => _style(14);
  static TextStyle get s14Light => _style(14, weight: FontWeight.w300);
  static TextStyle get s14Regular => _style(14, weight: FontWeight.w400);
  static TextStyle get s14Medium => _style(14, weight: FontWeight.w500);
  static TextStyle get s14SemiBold => _style(14, weight: FontWeight.w600);
  static TextStyle get s14Bold => _style(14, weight: FontWeight.w700);
  static TextStyle get s14ExtraBold => _style(14, weight: FontWeight.w800);

  // === 15px ===
  static TextStyle get s15 => _style(15);
  static TextStyle get s15Light => _style(15, weight: FontWeight.w300);
  static TextStyle get s15Regular => _style(15, weight: FontWeight.w400);
  static TextStyle get s15Medium => _style(15, weight: FontWeight.w500);
  static TextStyle get s15SemiBold => _style(15, weight: FontWeight.w600);
  static TextStyle get s15Bold => _style(15, weight: FontWeight.w700);
  static TextStyle get s15ExtraBold => _style(15, weight: FontWeight.w800);

  // === 16px ===
  static TextStyle get s16 => _style(16);
  static TextStyle get s16Light => _style(16, weight: FontWeight.w300);
  static TextStyle get s16Regular => _style(16, weight: FontWeight.w400);
  static TextStyle get s16Medium => _style(16, weight: FontWeight.w500);
  static TextStyle get s16SemiBold => _style(16, weight: FontWeight.w600);
  static TextStyle get s16Bold => _style(16, weight: FontWeight.w700);
  static TextStyle get s16ExtraBold => _style(16, weight: FontWeight.w800);

  // === 17px ===
  static TextStyle get s17 => _style(17);
  static TextStyle get s17Light => _style(17, weight: FontWeight.w300);
  static TextStyle get s17Regular => _style(17, weight: FontWeight.w400);
  static TextStyle get s17Medium => _style(17, weight: FontWeight.w500);
  static TextStyle get s17SemiBold => _style(17, weight: FontWeight.w600);
  static TextStyle get s17Bold => _style(17, weight: FontWeight.w700);
  static TextStyle get s17ExtraBold => _style(17, weight: FontWeight.w800);

  // === 18px ===
  static TextStyle get s18 => _style(18);
  static TextStyle get s18Light => _style(18, weight: FontWeight.w300);
  static TextStyle get s18Regular => _style(18, weight: FontWeight.w400);
  static TextStyle get s18Medium => _style(18, weight: FontWeight.w500);
  static TextStyle get s18SemiBold => _style(18, weight: FontWeight.w600);
  static TextStyle get s18Bold => _style(18, weight: FontWeight.w700);
  static TextStyle get s18ExtraBold => _style(18, weight: FontWeight.w800);

  // === 19px ===
  static TextStyle get s19 => _style(19);
  static TextStyle get s19Light => _style(19, weight: FontWeight.w300);
  static TextStyle get s19Regular => _style(19, weight: FontWeight.w400);
  static TextStyle get s19Medium => _style(19, weight: FontWeight.w500);
  static TextStyle get s19SemiBold => _style(19, weight: FontWeight.w600);
  static TextStyle get s19Bold => _style(19, weight: FontWeight.w700);
  static TextStyle get s19ExtraBold => _style(19, weight: FontWeight.w800);

  // === 20px ===
  static TextStyle get s20 => _style(20);
  static TextStyle get s20Light => _style(20, weight: FontWeight.w300);
  static TextStyle get s20Regular => _style(20, weight: FontWeight.w400);
  static TextStyle get s20Medium => _style(20, weight: FontWeight.w500);
  static TextStyle get s20SemiBold => _style(20, weight: FontWeight.w600);
  static TextStyle get s20Bold => _style(20, weight: FontWeight.w700);
  static TextStyle get s20ExtraBold => _style(20, weight: FontWeight.w800);

  // === 22px ===
  static TextStyle get s22 => _style(22);
  static TextStyle get s22Light => _style(22, weight: FontWeight.w300);
  static TextStyle get s22Regular => _style(22, weight: FontWeight.w400);
  static TextStyle get s22Medium => _style(22, weight: FontWeight.w500);
  static TextStyle get s22SemiBold => _style(22, weight: FontWeight.w600);
  static TextStyle get s22Bold => _style(22, weight: FontWeight.w700);
  static TextStyle get s22ExtraBold => _style(22, weight: FontWeight.w800);

  // === 24px ===
  static TextStyle get s24 => _style(24);
  static TextStyle get s24Light => _style(24, weight: FontWeight.w300);
  static TextStyle get s24Regular => _style(24, weight: FontWeight.w400);
  static TextStyle get s24Medium => _style(24, weight: FontWeight.w500);
  static TextStyle get s24SemiBold => _style(24, weight: FontWeight.w600);
  static TextStyle get s24Bold => _style(24, weight: FontWeight.w700);
  static TextStyle get s24ExtraBold => _style(24, weight: FontWeight.w800);

  // === 26px ===
  static TextStyle get s26 => _style(26);
  static TextStyle get s26Light => _style(26, weight: FontWeight.w300);
  static TextStyle get s26Regular => _style(26, weight: FontWeight.w400);
  static TextStyle get s26Medium => _style(26, weight: FontWeight.w500);
  static TextStyle get s26SemiBold => _style(26, weight: FontWeight.w600);
  static TextStyle get s26Bold => _style(26, weight: FontWeight.w700);
  static TextStyle get s26ExtraBold => _style(26, weight: FontWeight.w800);

  // === 28px ===
  static TextStyle get s28 => _style(28);
  static TextStyle get s28Light => _style(28, weight: FontWeight.w300);
  static TextStyle get s28Regular => _style(28, weight: FontWeight.w400);
  static TextStyle get s28Medium => _style(28, weight: FontWeight.w500);
  static TextStyle get s28SemiBold => _style(28, weight: FontWeight.w600);
  static TextStyle get s28Bold => _style(28, weight: FontWeight.w700);
  static TextStyle get s28ExtraBold => _style(28, weight: FontWeight.w800);

  // === 32px ===
  static TextStyle get s32 => _style(32);
  static TextStyle get s32Light => _style(32, weight: FontWeight.w300);
  static TextStyle get s32Regular => _style(32, weight: FontWeight.w400);
  static TextStyle get s32Medium => _style(32, weight: FontWeight.w500);
  static TextStyle get s32SemiBold => _style(32, weight: FontWeight.w600);
  static TextStyle get s32Bold => _style(32, weight: FontWeight.w700);
  static TextStyle get s32ExtraBold => _style(32, weight: FontWeight.w800);

  /// Escape hatch for a size that is not on the scale above.
  static TextStyle of(double size, FontWeight weight) =>
      _style(size, weight: weight);
}

/// Color modifiers: `AppStyles.s12Medium.primary`.
extension AppTextStyleColors on TextStyle {
  TextStyle get primary => withColor(AppColors.primary);
  TextStyle get primaryLight => withColor(AppColors.primaryLight);
  TextStyle get primaryDark => withColor(AppColors.primaryDark);
  TextStyle get accent => withColor(AppColors.accent);
  TextStyle get accentLight => withColor(AppColors.accentLight);
  TextStyle get accentDark => withColor(AppColors.accentDark);

  TextStyle get textPrimary => withColor(AppColors.textPrimary);
  TextStyle get secondary => withColor(AppColors.textSecondary);
  TextStyle get muted => withColor(AppColors.gray600);

  TextStyle get white => withColor(AppColors.white);
  TextStyle get black => withColor(AppColors.black);
  TextStyle get gray400 => withColor(AppColors.gray400);
  TextStyle get gray600 => withColor(AppColors.gray600);
  TextStyle get gray800 => withColor(AppColors.gray800);

  TextStyle get error => withColor(AppColors.error);
  TextStyle get success => withColor(AppColors.success);
  TextStyle get warning => withColor(AppColors.warning);
}

/// Other modifiers: `AppStyles.s16Bold.tight`, `.underline`, `.italic`.
extension TextStyleHelpers on TextStyle {
  TextStyle withColor(Color color) => copyWith(color: color);
  TextStyle withSize(double size) => copyWith(fontSize: size);
  TextStyle withWeight(FontWeight weight) => copyWith(fontWeight: weight);
  TextStyle withHeight(double height) => copyWith(height: height);

  TextStyle get tight => copyWith(height: 1.2);
  TextStyle get italic => copyWith(fontStyle: FontStyle.italic);
  TextStyle get underline => copyWith(decoration: TextDecoration.underline);
  TextStyle get lineThrough => copyWith(decoration: TextDecoration.lineThrough);
}

/// Shorthand for an off-scale size: `16.0.bold`, `12.0.regular`.
extension DoubleExt on double {
  TextStyle get light => AppStyles.of(this, FontWeight.w300);
  TextStyle get regular => AppStyles.of(this, FontWeight.w400);
  TextStyle get medium => AppStyles.of(this, FontWeight.w500);
  TextStyle get semiBold => AppStyles.of(this, FontWeight.w600);
  TextStyle get bold => AppStyles.of(this, FontWeight.w700);
  TextStyle get extraBold => AppStyles.of(this, FontWeight.w800);
}

/// Size modifiers: `AppStyles.s12Medium.s13` keeps the weight and swaps the
/// size — so `AppStyles.s12Medium.s13` is exactly `AppStyles.s13Medium`.
extension AppTextStyleSizes on TextStyle {
  TextStyle get s10 => withSize(10);
  TextStyle get s11 => withSize(11);
  TextStyle get s12 => withSize(12);
  TextStyle get s13 => withSize(13);
  TextStyle get s14 => withSize(14);
  TextStyle get s15 => withSize(15);
  TextStyle get s16 => withSize(16);
  TextStyle get s17 => withSize(17);
  TextStyle get s18 => withSize(18);
  TextStyle get s19 => withSize(19);
  TextStyle get s20 => withSize(20);
  TextStyle get s22 => withSize(22);
  TextStyle get s24 => withSize(24);
  TextStyle get s26 => withSize(26);
  TextStyle get s28 => withSize(28);
  TextStyle get s32 => withSize(32);
}

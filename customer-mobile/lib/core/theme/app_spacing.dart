/// The app's spacing and radius scale — the single source of truth for every
/// padding, gap, and corner radius.
///
/// Naming is the value itself: `AppSizes.s16` is 16dp, `AppSizes.r12` is a 12dp
/// radius. No t-shirt sizes (`sm`/`md`/`lg`) — they hide the real value and
/// drift in meaning between projects.
///
/// Rules:
/// - No raw number in a `padding`, `margin`, or `BorderRadius` — use a token.
/// - Vertical/horizontal gaps between widgets use the `16.ph` / `12.pw`
///   extensions instead, never `SizedBox`.
/// - Need a value that is not on the scale? Round to the nearest token rather
///   than adding one. The scale is deliberately closed.
abstract class AppSizes {
  // ==========================================================================
  // Spacing — padding, margin, insets
  // ==========================================================================
  static const double s2 = 2.0;
  static const double s3 = 3.0;
  static const double s4 = 4.0;
  static const double s6 = 6.0;
  static const double s8 = 8.0;
  static const double s10 = 10.0;
  static const double s12 = 12.0;
  static const double s16 = 16.0;
  static const double s20 = 20.0;
  static const double s24 = 24.0;
  static const double s32 = 32.0;
  static const double s40 = 40.0;
  static const double s48 = 48.0;
  static const double s56 = 56.0;
  static const double s64 = 64.0;

  // ==========================================================================
  // Radius — corners
  // ==========================================================================
  static const double r4 = 4.0;
  static const double r8 = 8.0;
  static const double r10 = 10.0;
  static const double r12 = 12.0;
  static const double r14 = 14.0;
  static const double r16 = 16.0;
  static const double r20 = 20.0;
  static const double r24 = 24.0;

  /// Fully rounded — pills, chips, and pill-shaped buttons.
  static const double rPill = 99.0;

  // ==========================================================================
  // Layout — screen-level constants, not part of the scale above
  // ==========================================================================
  /// Horizontal margin of a screen's content.
  static const double screenPadding = 20.0;

  /// Bottom breathing room above the safe area.
  static const double screenBottomPadding = 24.0;
}

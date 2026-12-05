import 'package:flutter/widgets.dart';

/// Gaps between widgets. Use these instead of a raw `SizedBox`.
extension NumSpacingExtensions on num {
  /// Vertical gap: `16.ph`
  SizedBox get ph => SizedBox(height: toDouble());

  /// Horizontal gap: `12.pw`
  SizedBox get pw => SizedBox(width: toDouble());
}

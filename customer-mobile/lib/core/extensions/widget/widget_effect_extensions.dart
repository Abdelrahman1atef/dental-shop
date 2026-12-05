import 'dart:ui';

import 'package:flutter/material.dart';
import 'package:shimmer/shimmer.dart';

import '../../theme/app_colors.dart';

extension WidgetEffectExtensions on Widget {
  ClipRRect withGlassEffect({
    double? height,
    double? width,
    Color? color,
    bool hasBorder = true,
    double radius = 21,
    double padding = 22,
  }) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(radius),
      child: BackdropFilter(
        filter: ImageFilter.blur(sigmaX: 25.0, sigmaY: 25.0),
        child: Container(
          height: height ?? 60,
          width: width,
          padding: EdgeInsets.all(padding),
          decoration: BoxDecoration(
            color: color ?? AppColors.white.withValues(alpha: 0.4),
            borderRadius: BorderRadius.circular(radius),
            border: hasBorder
                ? Border.all(
                    color: color ?? AppColors.white.withValues(alpha: 0.6),
                    width: 1.5,
                  )
                : null,
          ),
          child: this,
        ),
      ),
    );
  }

  Widget withShaderMask(
    List<Color> colors, {
    BlendMode blendMode = BlendMode.srcATop,
  }) {
    return withShaderMaskGradient(
      LinearGradient(colors: colors),
      blendMode: blendMode,
    );
  }

  Widget withShaderMaskGradient(
    Gradient gradient, {
    BlendMode blendMode = BlendMode.srcATop,
  }) {
    return ShaderMask(
      shaderCallback: (rect) => gradient.createShader(rect),
      blendMode: blendMode,
      child: this,
    );
  }

  Widget withShimmer({
    Duration duration = const Duration(seconds: 1),
    Color? baseColor,
    Color? highlightColor,
    bool buildWhen = true,
  }) {
    if (!buildWhen) return this;

    // Resolved here rather than as parameter defaults: AppColors follows the
    // active theme, so it is not a compile-time constant.
    baseColor ??= AppColors.shimmerBase;
    highlightColor ??= AppColors.shimmerHighlight;

    if (this is SizedBox) {
      final box = this as SizedBox;
      return SizedBox(
        width: box.width,
        height: box.height,
        child: _shimmer(duration, baseColor, highlightColor),
      );
    }

    if (this is CircleAvatar) {
      final avatar = this as CircleAvatar;
      return CircleAvatar(
        radius: avatar.radius,
        backgroundColor: AppColors.transparent,
        child: _shimmer(duration, baseColor, highlightColor),
      );
    }

    return _shimmer(duration, baseColor, highlightColor);
  }

  Widget _shimmer(Duration duration, Color baseColor, Color highlightColor) {
    return Shimmer.fromColors(
      period: duration,
      baseColor: baseColor.withValues(alpha: 0.1),
      highlightColor: highlightColor.withValues(alpha: 0.25),
      child: this,
    );
  }
}

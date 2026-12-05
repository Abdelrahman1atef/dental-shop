import 'package:dotted_border/dotted_border.dart';
import 'package:flutter/material.dart';

Duration transitionDuration = const Duration(milliseconds: 300);

extension WidgetContainerExtensions on Widget {
  Container setContainerToView({
    double? height,
    double? width,
    double? margin,
    EdgeInsets? padding,
    double? radius,
    BorderRadiusGeometry? borderRadius,
    Color? color,
    Color? borderColor,
    AlignmentGeometry? alignment,
    List<BoxShadow>? shadows,
  }) {
    return Container(
      width: width,
      height: height,
      alignment: alignment,
      margin: EdgeInsets.all(margin ?? 0),
      padding: padding,
      decoration: ShapeDecoration(
        color: color,
        shape: RoundedRectangleBorder(
          borderRadius:
              borderRadius ?? BorderRadius.all(Radius.circular(radius ?? 0)),
          side: borderColor != null
              ? BorderSide(color: borderColor, width: 2.0)
              : BorderSide.none,
        ),
        shadows: shadows,
      ),
      child: this,
    );
  }

  DottedBorder setDashedContainerToView({
    double? height,
    double? width,
    double? margin,
    EdgeInsets? padding,
    double? radius,
    BorderRadiusGeometry? borderRadius,
    Color? color,
    Color? borderColor,
    AlignmentGeometry? alignment,
    List<BoxShadow>? shadows,
  }) {
    return DottedBorder(
      child: setContainerToView(
        color: color,
        radius: radius,
        width: width,
        height: height,
        alignment: alignment,
        padding: padding,
        shadows: shadows,
      ),
    );
  }
}

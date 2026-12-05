import 'package:flutter/material.dart';

extension LayoutExtensions on Widget {
  SizedBox withWidth(double width) => SizedBox(width: width, child: this);

  SizedBox withHeight(double height) => SizedBox(height: height, child: this);

  SizedBox withSize(double width, double height) {
    return SizedBox(width: width, height: height, child: this);
  }

  Widget form(GlobalKey<FormState> formKey) => Form(key: formKey, child: this);

  Widget direction({bool rightToLeft = true}) => Directionality(
    textDirection: rightToLeft ? TextDirection.rtl : TextDirection.ltr,
    child: this,
  );

  Widget scrollable({
    EdgeInsets? padding,
    bool primary = true,
    bool reverse = false,
    ScrollPhysics? physics,
  }) {
    return SingleChildScrollView(
      primary: primary,
      padding:
          padding ?? const EdgeInsets.symmetric(horizontal: 16, vertical: 24),
      physics: physics ?? const AlwaysScrollableScrollPhysics(),
      reverse: reverse,
      child: this,
    );
  }

  Widget expand({flex = 1}) => Expanded(flex: flex, child: this);

  Widget flexible({flex = 1, FlexFit? fit, bool buildWhen = true}) {
    return buildWhen
        ? Flexible(flex: flex, fit: fit ?? FlexFit.loose, child: this)
        : this;
  }

  Widget fit({BoxFit? fit, AlignmentGeometry? alignment}) {
    return FittedBox(
      fit: fit ?? BoxFit.contain,
      alignment: alignment ?? Alignment.center,
      child: this,
    );
  }

  SliverToBoxAdapter toSliver() => SliverToBoxAdapter(child: this);

  Directionality withDirectionality(TextDirection textDirection) {
    return Directionality(textDirection: textDirection, child: this);
  }
}

import 'package:flutter/material.dart';

import '../../theme/app_colors.dart';
import 'widget_padding_extensions.dart';

extension WidgetInteractionExtensions on Widget {
  Widget setTitle(
    BuildContext context, {
    String? title,
    Widget? titleIcon,
    double? fontSize,
    TextStyle? titleStyle,
    double gap = 8.0,
    double titlePadding = 0,
  }) {
    return title != null
        ? Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    title,
                    style: titleStyle,
                  ).paddingHorizontal(titlePadding),
                  titleIcon ?? const SizedBox.shrink(),
                ],
              ),
              this,
            ],
          )
        : this;
  }

  Widget visible(bool visible, {Widget? defaultWidget}) {
    return visible ? this : (defaultWidget ?? const SizedBox());
  }

  Widget center({double? heightFactor, double? widthFactor}) {
    return Center(
      heightFactor: heightFactor,
      widthFactor: widthFactor,
      child: this,
    );
  }

  Widget onTap(
    Function? function, {
    Color? splashColor,
    Color? hoverColor,
    Color? highlightColor,
    BorderRadius? borderRadius,
  }) {
    return InkWell(
      onTap: function as void Function()?,
      splashColor: splashColor,
      hoverColor: hoverColor,
      highlightColor: highlightColor,
      borderRadius: borderRadius,
      child: this,
    );
  }

  Widget withTooltip({required String msg}) {
    return Tooltip(message: msg, child: this);
  }

  RefreshIndicator makeRefreshable(
    BuildContext context,
    Future<void> Function() onRefresh, {
    EdgeInsetsGeometry? padding,
  }) {
    return RefreshIndicator(
      backgroundColor: AppColors.primary,
      color: AppColors.primary,
      onRefresh: onRefresh,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: padding ?? const EdgeInsets.only(bottom: 16),
        children: [this],
      ),
    );
  }
}

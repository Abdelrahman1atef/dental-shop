import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../theme/app_colors.dart';

class CustomBackButton extends StatelessWidget {
  final Color? bgColor;
  final Color? iconColor;
  final double? borderRadius;
  final IconData? icon;
  final bool hasBorder;

  const CustomBackButton({
    super.key,
    this.bgColor,
    this.borderRadius,
    this.icon,
    this.iconColor,
    this.hasBorder = false,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () {
        context.pop();
      },
      borderRadius: BorderRadius.circular(borderRadius ?? 20),
      child: Container(
        width: 40,
        height: 40,
        decoration: BoxDecoration(
          color: bgColor ?? AppColors.white.withValues(alpha: 0.2),
          shape: BoxShape.circle,
          border: hasBorder ? Border.all(color: AppColors.border) : null,
        ),
        child: Center(
          child: Icon(
            icon ?? Icons.arrow_back,
            color: iconColor ?? AppColors.white,
            size: 20,
          ),
        ),
      ),
    );
  }
}

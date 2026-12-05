import 'package:flutter/material.dart';
import '../../theme/app_colors.dart';

import '../../theme/app_typography.dart';

class ItemOfContact extends StatelessWidget {
  final void Function()? onTap;
  final bool choose, isImage;
  final String? title;
  const ItemOfContact({
    super.key,
    this.onTap,
    this.choose = false,
    this.title,
    this.isImage = false,
  });

  @override
  Widget build(BuildContext context) {
    return (isImage)
        ? Container(
            alignment: Alignment.center,
            margin: const EdgeInsets.symmetric(vertical: 4),
            padding: const EdgeInsets.symmetric(vertical: 16, horizontal: 21),
            decoration: BoxDecoration(
              color: choose ? AppColors.primary : AppColors.surface,
              borderRadius: BorderRadius.circular(10),
              border: Border.all(
                color: choose
                    ? AppColors.transparent
                    : AppColors.primaryDark.withValues(alpha: .4),
              ),
            ),
            child: Row(
              children: [
                Text(title ?? '', style: AppStyles.s16Medium),
                const Spacer(),
                choose
                    ? Icon(Icons.camera_alt_outlined, color: AppColors.primary)
                    : Icon(Icons.image_outlined, color: AppColors.primary),
              ],
            ),
          )
        : Container(
            alignment: Alignment.center,
            margin: const EdgeInsets.symmetric(vertical: 4),
            padding: const EdgeInsets.symmetric(vertical: 16, horizontal: 21),
            height: 70,
            decoration: BoxDecoration(
              color: choose ? AppColors.secondary : AppColors.surface,
              borderRadius: BorderRadius.circular(10),
              border: Border.all(
                color: choose
                    ? AppColors.transparent
                    : AppColors.primaryDark.withValues(alpha: .4),
              ),
            ),
            child: Row(
              children: [
                Text(title ?? '', style: AppStyles.s16Medium),
                const Spacer(),
                choose
                    ? Icon(
                        Icons.check_circle_outline_rounded,
                        color: AppColors.primary,
                        size: 30,
                      )
                    : Container(
                        height: 25,
                        width: 25,
                        decoration: BoxDecoration(
                          color: AppColors.surface,
                          border: Border.all(color: AppColors.primary),
                          shape: BoxShape.circle,
                        ),
                      ),
              ],
            ),
          );
  }
}

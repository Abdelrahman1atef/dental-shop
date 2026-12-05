import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../extensions/extensions.dart';
import '../../../localization/locale_keys.g.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_spacing.dart';
import '../../../theme/app_typography.dart';
import '../media/custom_image.dart';

class PublicLogoMark extends StatelessWidget {
  final double size;
  final bool showText;

  const PublicLogoMark({super.key, this.size = 56, this.showText = true});

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          padding: const EdgeInsets.all(6),
          width: size,
          height: size,
          decoration: BoxDecoration(
            border: Border.all(color: AppColors.primary),
            color: AppColors.surface,
            boxShadow: [
              BoxShadow(
                color: AppColors.primary.withValues(alpha: 0.2),
                blurRadius: 10,
                spreadRadius: 2,
                offset: const Offset(0, 4),
              ),
            ],
            borderRadius: BorderRadius.circular(12),
          ),
          child: CustomImage('logo'.png(), fit: BoxFit.cover),
        ),
        if (showText) ...[
          const SizedBox(width: AppSizes.s8),
          Text(
            LocaleKeys.app_name.tr(),
            style: AppStyles.s18Bold.copyWith(color: AppColors.primary),
          ),
        ],
      ],
    );
  }
}

class PublicLogoCircle extends StatelessWidget {
  final double size;
  final bool showText;

  const PublicLogoCircle({super.key, this.size = 56, this.showText = true});

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (showText) ...[
          Text(
            LocaleKeys.app_name.tr(),
            style: AppStyles.s18Bold.copyWith(color: AppColors.primary),
          ),
          const SizedBox(width: AppSizes.s8),
        ],
        Container(
          padding: const EdgeInsets.all(10),
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: AppColors.surface,
            boxShadow: [
              BoxShadow(
                color: AppColors.primary.withValues(alpha: 0.2),
                blurRadius: 10,
                spreadRadius: 2,
                offset: const Offset(0, 4),
              ),
            ],
          ),
          child: CustomImage('logo'.png()),
        ),
      ],
    );
  }
}

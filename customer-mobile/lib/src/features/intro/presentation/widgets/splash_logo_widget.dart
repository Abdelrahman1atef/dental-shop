import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/common/widgets/layout/public_logo_mark.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_colors.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../../../../../core/theme/app_typography.dart';

class SplashLogoWidget extends StatelessWidget {
  const SplashLogoWidget({super.key});

  @override
  Widget build(BuildContext context) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        const PublicLogoMark(size: 96, showText: false),
        const SizedBox(height: AppSizes.s24),
        Text(
          LocaleKeys.app_name.tr(),
          style: AppStyles.s28ExtraBold.copyWith(color: AppColors.primary),
        ),
        const SizedBox(height: AppSizes.s8),
        Text(
          LocaleKeys.app_tagline.tr(),
          style: AppStyles.s14Regular.copyWith(color: AppColors.textSecondary),
        ),
      ],
    );
  }
}

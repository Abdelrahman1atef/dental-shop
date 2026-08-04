import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../core/common/widgets/layout/public_logo_mark.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';

/// Pure UI for the placeholder home: logo, welcome line, and a hint that
/// this screen should be replaced by the project's real home.
class HomePlaceholderContentWidget extends StatelessWidget {
  const HomePlaceholderContentWidget({super.key, required this.name});

  final String name;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(AppSizes.screenPadding),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            const PublicLogoMark(),
            const SizedBox(height: AppSizes.s24),
            Text(
              'home.welcome'.tr(namedArgs: {'name': name}),
              style: AppStyles.s20Bold,
              textAlign: TextAlign.center,
            ),
            const SizedBox(height: AppSizes.s8),
            Text(
              'home.placeholder_hint'.tr(),
              style: AppStyles.s14Regular.copyWith(
                color: AppColors.textSecondary,
              ),
              textAlign: TextAlign.center,
            ),
          ],
        ),
      ),
    );
  }
}

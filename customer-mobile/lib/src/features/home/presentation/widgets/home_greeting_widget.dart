import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_colors.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../../../../../core/theme/app_typography.dart';

/// Pure UI: the home header greeting line + items title.
class HomeGreetingWidget extends StatelessWidget {
  const HomeGreetingWidget({super.key, required this.name});

  final String name;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(
        horizontal: AppSizes.screenPadding,
        vertical: AppSizes.s16,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            LocaleKeys.home_welcome.tr(namedArgs: {'name': name}),
            style: AppStyles.s20Bold,
          ),
          const SizedBox(height: AppSizes.s4),
          Text(
            LocaleKeys.home_items_title.tr(),
            style: AppStyles.s14Regular.copyWith(
              color: AppColors.textSecondary,
            ),
          ),
        ],
      ),
    );
  }
}

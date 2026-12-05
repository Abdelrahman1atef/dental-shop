import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_colors.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../../../../../core/theme/app_typography.dart';
import '../sections/language_selection_section.dart';

class LanguageView extends StatelessWidget {
  const LanguageView({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(AppSizes.s24),
          children: [
            const SizedBox(height: AppSizes.s48),
            Text(
              LocaleKeys.intro_choose_language.tr(),
              style: AppStyles.s28ExtraBold.copyWith(
                color: AppColors.textPrimary,
              ),
            ),
            const SizedBox(height: AppSizes.s8),
            Text(
              LocaleKeys.intro_choose_language_hint.tr(),
              style: AppStyles.s14Regular.copyWith(
                color: AppColors.textSecondary,
              ),
            ),
            const SizedBox(height: AppSizes.s32),
            const LanguageSelectionSection(),
          ],
        ),
      ),
    );
  }
}

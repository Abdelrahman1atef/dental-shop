import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/common/widgets/sheets/sheet_handle.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_colors.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../../../../../core/theme/app_typography.dart';
import 'language_option_card.dart';

/// Pure presentation for the language picker; state and persistence belong to its section.
class LanguageBottomSheet extends StatelessWidget {
  const LanguageBottomSheet({
    super.key,
    required this.selectedLanguageCode,
    required this.onLanguageSelected,
  });

  final String selectedLanguageCode;
  final ValueChanged<String> onLanguageSelected;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.fromLTRB(24, 16, 24, 40),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: const BorderRadius.vertical(
          top: Radius.circular(AppSizes.r24),
        ),
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const SheetHandle(),
          const SizedBox(height: AppSizes.s24),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Text(
              LocaleKeys.intro_choose_language.tr(),
              style: AppStyles.s22ExtraBold.copyWith(
                color: AppColors.textPrimary,
                fontWeight: FontWeight.bold,
              ),
            ),
          ),
          const SizedBox(height: AppSizes.s24),
          LanguageOptionCard(
            title: 'العربية',
            subtitle: 'Arabic',
            isSelected: selectedLanguageCode == 'ar',
            onTap: () => onLanguageSelected('ar'),
          ),
          const SizedBox(height: AppSizes.s16),
          LanguageOptionCard(
            title: 'English',
            subtitle: 'الإنجليزية',
            isSelected: selectedLanguageCode == 'en',
            onTap: () => onLanguageSelected('en'),
          ),
        ],
      ),
    );
  }
}

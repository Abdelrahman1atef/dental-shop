import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/common/widgets/buttons/custom_button.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_spacing.dart';
import 'language_option_card.dart';

class LanguageOptionsWidget extends StatelessWidget {
  final String selectedLanguageCode;
  final ValueChanged<String> onLanguageTap;
  final VoidCallback onContinue;

  const LanguageOptionsWidget({
    super.key,
    required this.selectedLanguageCode,
    required this.onLanguageTap,
    required this.onContinue,
  });

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        LanguageOptionCard(
          title: 'العربية',
          subtitle: 'Arabic',
          isSelected: selectedLanguageCode == 'ar',
          onTap: () => onLanguageTap('ar'),
        ),
        const SizedBox(height: AppSizes.s16),
        LanguageOptionCard(
          title: 'English',
          subtitle: 'الإنجليزية',
          isSelected: selectedLanguageCode == 'en',
          onTap: () => onLanguageTap('en'),
        ),
        const SizedBox(height: AppSizes.s32),
        CustomButton(
          text: LocaleKeys.intro_continue_btn.tr(),
          onPressed: onContinue,
        ),
      ],
    );
  }
}

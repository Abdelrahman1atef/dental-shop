import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import '../../../../../core/common/widgets/sheets/sheet_handle.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/locator/service_locator.dart';
import '../../../../../core/theme/app_colors.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../../../../../core/theme/app_typography.dart';

import '../../cubit/intro_cubit.dart';
import '../../cubit/intro_states.dart';
import 'language_option_card.dart';

class LanguageBottomSheet extends StatelessWidget {
  final VoidCallback? onLanguageSelected;

  const LanguageBottomSheet({super.key, this.onLanguageSelected});

  static Future<void> show(
    BuildContext context, {
    VoidCallback? onLanguageSelected,
  }) {
    return showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.transparent,
      useRootNavigator: true,
      builder: (_) => BlocProvider(
        create: (_) => sl<IntroCubit>(),
        child: LanguageBottomSheet(onLanguageSelected: onLanguageSelected),
      ),
    );
  }

  void _selectLanguage(BuildContext context, String code) {
    // The cubit persists the choice (language + has_chosen_language flag).
    context.read<IntroCubit>().selectLanguage(code);
    context.setLocale(Locale(code));
    Navigator.of(context).pop();
    onLanguageSelected?.call();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<IntroCubit, IntroStates>(
      buildWhen: (previous, current) =>
          previous.selectedLanguageCode != current.selectedLanguageCode,
      builder: (context, state) {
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
                isSelected: state.selectedLanguageCode == 'ar',
                onTap: () => _selectLanguage(context, 'ar'),
              ),
              const SizedBox(height: AppSizes.s16),
              LanguageOptionCard(
                title: 'English',
                subtitle: 'الإنجليزية',
                isSelected: state.selectedLanguageCode == 'en',
                onTap: () => _selectLanguage(context, 'en'),
              ),
            ],
          ),
        );
      },
    );
  }
}

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/common/widgets/buttons/custom_button.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_colors.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../../../../../core/theme/app_typography.dart';
import 'onboarding_page_widget.dart';
import 'page_indicator_widget.dart';

class OnboardingPagerWidget extends StatelessWidget {
  final PageController pageController;
  final int currentPage;
  final int totalPages;
  final ValueChanged<int> onPageChanged;
  final VoidCallback onNext;
  final VoidCallback onSkip;

  const OnboardingPagerWidget({
    super.key,
    required this.pageController,
    required this.currentPage,
    required this.totalPages,
    required this.onPageChanged,
    required this.onNext,
    required this.onSkip,
  });

  bool get _isLastPage => currentPage == totalPages - 1;

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Align(
          alignment: AlignmentDirectional.centerEnd,
          child: TextButton(
            onPressed: onSkip,
            child: Text(
              LocaleKeys.intro_onboarding_skip.tr(),
              style: AppStyles.s14Bold.copyWith(color: AppColors.textSecondary),
            ),
          ),
        ),
        Expanded(
          child: PageView.builder(
            controller: pageController,
            itemCount: totalPages,
            onPageChanged: onPageChanged,
            itemBuilder: (context, index) {
              return OnboardingPageWidget(
                icon: _icons[index],
                title: 'intro.onboarding.page${index + 1}_title'.tr(),
                subtitle: 'intro.onboarding.page${index + 1}_subtitle'.tr(),
              );
            },
          ),
        ),
        Padding(
          padding: const EdgeInsets.all(AppSizes.s24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              PageIndicatorWidget(
                currentPage: currentPage,
                totalPages: totalPages,
              ),
              const SizedBox(height: AppSizes.s24),
              CustomButton(
                text: _isLastPage
                    ? LocaleKeys.intro_onboarding_start.tr()
                    : LocaleKeys.intro_onboarding_next.tr(),
                onPressed: onNext,
              ),
            ],
          ),
        ),
      ],
    );
  }

  static const List<IconData> _icons = [
    Icons.rocket_launch_outlined,
    Icons.verified_outlined,
    Icons.support_agent_outlined,
  ];
}

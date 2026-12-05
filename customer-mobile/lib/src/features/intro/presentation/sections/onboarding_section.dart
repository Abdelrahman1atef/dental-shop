import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../auth/routes/auth_routes.dart';
import '../../cubit/intro_cubit.dart';
import '../../cubit/intro_states.dart';
import '../widgets/onboarding_pager_widget.dart';

/// Bridges the onboarding pager to [IntroCubit]: tracks the current page and
/// finishes the flow into the login screen.
class OnboardingSection extends StatefulWidget {
  const OnboardingSection({super.key});

  @override
  State<OnboardingSection> createState() => _OnboardingSectionState();
}

class _OnboardingSectionState extends State<OnboardingSection> {
  final PageController _pageController = PageController();

  @override
  void dispose() {
    _pageController.dispose();
    super.dispose();
  }

  Future<void> _finish() async {
    await context.read<IntroCubit>().completeOnboarding();
    if (!mounted) return;
    context.go(AuthRoutes.login);
  }

  void _next(int currentPage) {
    if (currentPage >= OnboardingPageChanged.totalPages - 1) {
      _finish();
      return;
    }
    _pageController.nextPage(
      duration: const Duration(milliseconds: 300),
      curve: Curves.easeOut,
    );
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<IntroCubit, IntroStates>(
      buildWhen: (previous, current) => current is OnboardingPageChanged,
      builder: (context, state) {
        final int currentPage = state is OnboardingPageChanged
            ? state.pageIndex
            : 0;
        return OnboardingPagerWidget(
          pageController: _pageController,
          currentPage: currentPage,
          totalPages: OnboardingPageChanged.totalPages,
          onPageChanged: (index) =>
              context.read<IntroCubit>().setOnboardingPage(index),
          onNext: () => _next(currentPage),
          onSkip: _finish,
        );
      },
    );
  }
}

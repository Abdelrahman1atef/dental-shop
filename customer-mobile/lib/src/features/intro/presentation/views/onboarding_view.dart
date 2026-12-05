import 'package:flutter/material.dart';

import '../sections/onboarding_section.dart';

class OnboardingView extends StatelessWidget {
  const OnboardingView({super.key});

  @override
  Widget build(BuildContext context) {
    return const Scaffold(body: SafeArea(child: OnboardingSection()));
  }
}

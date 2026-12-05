import 'package:flutter/material.dart';

import '../sections/splash_navigation_section.dart';
import '../widgets/splash_logo_widget.dart';

class SplashView extends StatelessWidget {
  const SplashView({super.key});

  @override
  Widget build(BuildContext context) {
    return const Scaffold(
      body: SplashNavigationSection(child: Center(child: SplashLogoWidget())),
    );
  }
}

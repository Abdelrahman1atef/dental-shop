import 'package:flutter/material.dart';

import '../../../core/router/route_names.dart';
import '../sections/home_greeting_section.dart';

/// Placeholder home — replaced by the real layout/home feature in each
/// project built on this base.
class HomePlaceholderView extends StatelessWidget {
  const HomePlaceholderView({super.key});

  static const String route = RouteNames.home;

  @override
  Widget build(BuildContext context) {
    return const Scaffold(body: SafeArea(child: HomeGreetingSection()));
  }
}

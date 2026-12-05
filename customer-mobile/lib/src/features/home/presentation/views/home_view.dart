import 'package:flutter/material.dart';

import '../sections/home_greeting_section.dart';
import '../sections/home_items_section.dart';

/// Example home screen — demonstrates the full feature pattern
/// (remote/mock/local data sources, CachePolicy, cubit, sections).
/// Replace its content with the project's real home.
class HomeView extends StatelessWidget {
  const HomeView({super.key});

  @override
  Widget build(BuildContext context) {
    return const Scaffold(
      body: SafeArea(
        child: Column(
          children: [
            HomeGreetingSection(),
            Expanded(child: HomeItemsSection()),
          ],
        ),
      ),
    );
  }
}

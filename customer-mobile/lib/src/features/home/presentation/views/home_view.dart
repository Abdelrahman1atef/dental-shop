import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../auth/routes/auth_routes.dart';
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
      appBar: _CustomerHomeAppBar(),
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

class _CustomerHomeAppBar extends StatelessWidget
    implements PreferredSizeWidget {
  const _CustomerHomeAppBar();

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  @override
  Widget build(BuildContext context) => AppBar(
    actions: [
      IconButton(
        tooltip: context.locale.languageCode == 'ar'
            ? 'إعدادات هوية العميل'
            : 'Customer identity settings',
        icon: const Icon(Icons.manage_accounts_outlined),
        onPressed: () => context.push(AuthRoutes.identitySettings),
      ),
    ],
  );
}

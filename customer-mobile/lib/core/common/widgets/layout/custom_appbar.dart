import 'package:flutter/material.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_typography.dart';
import '../../../extensions/extensions.dart';

import '../buttons/custom_back_button.dart';

class CustomAppBar extends StatelessWidget implements PreferredSizeWidget {
  final String title;
  final List<Widget> actions;
  final bool canNavigateUp;
  final Color? backgroundColor;

  const CustomAppBar({
    super.key,
    required this.title,
    this.actions = const [],
    this.canNavigateUp = true,
    this.backgroundColor,
  });

  @override
  Widget build(BuildContext context) {
    return AppBar(
      backgroundColor: backgroundColor ?? AppColors.background,
      title: Text(
        title,
        style: AppStyles.s20Bold.copyWith(color: AppColors.textPrimary),
      ),
      centerTitle: true,
      actions: actions,
      forceMaterialTransparency: true,
      leading: canNavigateUp
          ? const Padding(
              padding: EdgeInsets.all(8.0),
              child: CustomBackButton(),
            )
          : 0.pw,
    );
  }

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);
}

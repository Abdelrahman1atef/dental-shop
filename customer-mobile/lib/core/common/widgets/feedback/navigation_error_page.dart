import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../localization/locale_keys.g.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_typography.dart';
import '../../../extensions/extensions.dart';

class NavigationErrorPage extends StatelessWidget {
  final String uri;

  const NavigationErrorPage({super.key, required this.uri});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      body: Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(Icons.error_outline, size: 72, color: AppColors.error),
              16.ph,
              Text(
                LocaleKeys.router_page_not_found.tr(),
                style: AppStyles.s22ExtraBold,
              ),
              8.ph,
              Text(
                uri,
                style: AppStyles.s12Medium.copyWith(
                  color: AppColors.textSecondary,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

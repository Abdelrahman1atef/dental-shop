import 'package:flutter/material.dart';

import '../../../../../core/theme/app_colors.dart';
import '../../../../../core/theme/app_typography.dart';

/// "Question + tappable action" row used under auth forms
/// (e.g. "Don't have an account? Create one").
class AuthFooterLinkWidget extends StatelessWidget {
  final String text;
  final String actionText;
  final VoidCallback onTap;

  const AuthFooterLinkWidget({
    super.key,
    required this.text,
    required this.actionText,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        Text(
          text,
          style: AppStyles.s14Regular.copyWith(color: AppColors.textSecondary),
        ),
        TextButton(
          onPressed: onTap,
          child: Text(
            actionText,
            style: AppStyles.s14Bold.copyWith(color: AppColors.primary),
          ),
        ),
      ],
    );
  }
}

import '../../../localization/locale_keys.g.dart';
import '../buttons/custom_button.dart';
import 'custom_sheet.dart';
import '../../../services/alerts.dart';
import '../../../session/user_session.dart';
import '../../../theme/app_colors.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../../router/route_names.dart';

class RequireAuthBottomSheet extends StatelessWidget {
  const RequireAuthBottomSheet({super.key});

  static Future<T?> show<T>(BuildContext context) {
    return Alerts.bottomSheet<T>(
      context,
      child: const RequireAuthBottomSheet(),
      backgroundColor: AppColors.surface,
    );
  }

  @override
  Widget build(BuildContext context) {
    return CustomSheet(
      iconWidget: DecoratedBox(
        decoration: BoxDecoration(
          color: AppColors.accentLight.withValues(alpha: 0.35),
          shape: BoxShape.circle,
          border: Border.all(color: AppColors.accent.withValues(alpha: 0.35)),
        ),
        child: Icon(
          Icons.lock_outline_rounded,
          color: AppColors.accent,
          size: 30,
        ),
      ),
      title: LocaleKeys.auth_require_auth_title.tr(),
      description: LocaleKeys.auth_require_auth_subtitle.tr(),
      primaryButtonText: LocaleKeys.auth_require_auth_continue_btn.tr(),
      onPrimaryPressed: () {
        final router = GoRouter.of(context);
        Navigator.of(context, rootNavigator: true).pop();
        UserSession.setGuest(false);
        router.go(RouteNames.login, extra: false);
      },
      secondaryButtonText: LocaleKeys.auth_require_auth_cancel.tr(),
      secondaryButtonVariant: CustomButtonVariant.ghost,
      onSecondaryPressed: () =>
          Navigator.of(context, rootNavigator: true).pop(),
    );
  }
}

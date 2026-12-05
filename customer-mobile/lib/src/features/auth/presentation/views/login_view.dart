import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/common/widgets/layout/auth_header_widget.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../sections/guest_mode_section.dart';
import '../sections/login_form_section.dart';

class LoginView extends StatelessWidget {
  const LoginView({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.symmetric(
            horizontal: AppSizes.s24,
            vertical: AppSizes.s32,
          ),
          children: [
            AuthHeaderWidget(
              title: LocaleKeys.auth_login_title.tr(),
              subtitle: LocaleKeys.auth_login_subtitle.tr(),
            ),
            const SizedBox(height: AppSizes.s32),
            const LoginFormSection(),
            const SizedBox(height: AppSizes.s16),
            const GuestModeSection(),
          ],
        ),
      ),
    );
  }
}

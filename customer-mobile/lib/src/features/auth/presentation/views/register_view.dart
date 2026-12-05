import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/common/widgets/widgets.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../sections/register_form_section.dart';

class RegisterView extends StatelessWidget {
  const RegisterView({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: ListView(
          children: [
            const HeaderRowAuth(),
            Padding(
              padding: const EdgeInsets.all(AppSizes.s24),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  AuthTitleSubTitle(
                    title: LocaleKeys.auth_register_title.tr(),
                    subtitle: LocaleKeys.auth_register_subtitle.tr(),
                  ),
                  const SizedBox(height: AppSizes.s32),
                  const RegisterFormSection(),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

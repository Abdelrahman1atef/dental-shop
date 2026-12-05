import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/common/widgets/widgets.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../sections/otp_form_section.dart';
import '../sections/otp_resend_section.dart';

class OtpView extends StatelessWidget {
  final String phone;

  const OtpView({super.key, required this.phone});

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
                    title: LocaleKeys.auth_otp_title.tr(),
                    subtitle: '${LocaleKeys.auth_otp_subtitle.tr()} $phone',
                  ),
                  const SizedBox(height: AppSizes.s32),
                  const OtpFormSection(),
                  const SizedBox(height: AppSizes.s24),
                  const OtpResendSection(),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

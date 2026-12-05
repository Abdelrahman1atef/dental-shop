import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../../../core/common/widgets/widgets.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../../../../../core/validation/form_validator.dart';
import 'auth_footer_link_widget.dart';

class LoginFormWidget extends StatelessWidget {
  final GlobalKey<FormState> formKey;
  final TextEditingController phoneController;
  final bool isLoading;
  final VoidCallback onSubmit;
  final VoidCallback onRegisterTap;

  const LoginFormWidget({
    super.key,
    required this.formKey,
    required this.phoneController,
    required this.isLoading,
    required this.onSubmit,
    required this.onRegisterTap,
  });

  @override
  Widget build(BuildContext context) {
    return Form(
      key: formKey,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          CustomTextField(
            controller: phoneController,
            label: LocaleKeys.auth_login_phone_label.tr(),
            hintText: LocaleKeys.auth_login_phone_hint.tr(),
            keyboardType: TextInputType.phone,
            textInputAction: TextInputAction.done,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            validator: FormValidator.validatePhone,
            onSubmitted: (_) => onSubmit(),
          ),
          const SizedBox(height: AppSizes.s24),
          CustomButton(
            text: LocaleKeys.auth_login_send_otp.tr(),
            isLoading: isLoading,
            onPressed: onSubmit,
          ),
          const SizedBox(height: AppSizes.s16),
          AuthFooterLinkWidget(
            text: LocaleKeys.auth_login_no_account.tr(),
            actionText: LocaleKeys.auth_login_create_account.tr(),
            onTap: onRegisterTap,
          ),
        ],
      ),
    );
  }
}

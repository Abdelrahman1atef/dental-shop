import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../../../core/common/widgets/widgets.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../../../../../core/validation/form_validator.dart';
import 'auth_footer_link_widget.dart';

class RegisterFormWidget extends StatelessWidget {
  final GlobalKey<FormState> formKey;
  final TextEditingController nameController;
  final TextEditingController phoneController;
  final bool isLoading;
  final VoidCallback onSubmit;
  final VoidCallback onLoginTap;

  const RegisterFormWidget({
    super.key,
    required this.formKey,
    required this.nameController,
    required this.phoneController,
    required this.isLoading,
    required this.onSubmit,
    required this.onLoginTap,
  });

  @override
  Widget build(BuildContext context) {
    return Form(
      key: formKey,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          CustomTextField(
            controller: nameController,
            label: 'auth.register.name_label'.tr(),
            hintText: 'auth.register.name_hint'.tr(),
            textInputAction: TextInputAction.next,
            validator: FormValidator.validateName,
          ),
          const SizedBox(height: AppSizes.s16),
          CustomTextField(
            controller: phoneController,
            label: 'auth.register.phone_label'.tr(),
            hintText: 'auth.register.phone_hint'.tr(),
            keyboardType: TextInputType.phone,
            textInputAction: TextInputAction.done,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            validator: FormValidator.validatePhone,
            onSubmitted: (_) => onSubmit(),
          ),
          const SizedBox(height: AppSizes.s24),
          CustomButton(
            text: 'auth.register.submit'.tr(),
            isLoading: isLoading,
            onPressed: onSubmit,
          ),
          const SizedBox(height: AppSizes.s16),
          AuthFooterLinkWidget(
            text: 'auth.register.have_account'.tr(),
            actionText: 'auth.register.login'.tr(),
            onTap: onLoginTap,
          ),
        ],
      ),
    );
  }
}

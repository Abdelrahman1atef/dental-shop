import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/common/widgets/buttons/custom_button.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_spacing.dart';
import 'otp_code_field.dart';

class OtpFormWidget extends StatelessWidget {
  static const int otpLength = OtpCodeField.length;

  final TextEditingController otpController;
  final bool isLoading;
  final ValueChanged<String> onCompleted;
  final VoidCallback onSubmit;

  const OtpFormWidget({
    super.key,
    required this.otpController,
    required this.isLoading,
    required this.onCompleted,
    required this.onSubmit,
  });

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        OtpCodeField(controller: otpController, onCompleted: onCompleted),
        const SizedBox(height: AppSizes.s32),
        CustomButton(
          text: LocaleKeys.auth_otp_verify.tr(),
          isLoading: isLoading,
          onPressed: onSubmit,
        ),
      ],
    );
  }
}

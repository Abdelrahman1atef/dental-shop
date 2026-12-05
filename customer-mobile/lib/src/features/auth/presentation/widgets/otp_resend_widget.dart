import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_colors.dart';
import '../../../../../core/theme/app_typography.dart';

class OtpResendWidget extends StatelessWidget {
  final int secondsLeft;
  final bool isLoading;
  final VoidCallback onResend;

  const OtpResendWidget({
    super.key,
    required this.secondsLeft,
    required this.isLoading,
    required this.onResend,
  });

  @override
  Widget build(BuildContext context) {
    if (isLoading) {
      return const Center(
        child: SizedBox(
          width: 20,
          height: 20,
          child: CircularProgressIndicator(strokeWidth: 2),
        ),
      );
    }

    if (secondsLeft > 0) {
      return Text(
        LocaleKeys.auth_otp_resend_in.tr(
          namedArgs: {'seconds': '$secondsLeft'},
        ),
        textAlign: TextAlign.center,
        style: AppStyles.s14Regular.copyWith(color: AppColors.textSecondary),
      );
    }

    return TextButton(
      onPressed: onResend,
      child: Text(
        LocaleKeys.auth_otp_resend.tr(),
        style: AppStyles.s14Bold.copyWith(color: AppColors.primary),
      ),
    );
  }
}

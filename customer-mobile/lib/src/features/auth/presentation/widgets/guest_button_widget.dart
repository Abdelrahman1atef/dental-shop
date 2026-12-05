import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../../../core/common/widgets/buttons/custom_button.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../../../../../core/theme/app_colors.dart';

class GuestButtonWidget extends StatelessWidget {
  final VoidCallback onTap;

  const GuestButtonWidget({super.key, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return CustomButton(
      text: LocaleKeys.auth_login_continue_as_guest.tr(),
      variant: CustomButtonVariant.ghost,
      textColor: AppColors.primary,
      onPressed: onTap,
    );
  }
}

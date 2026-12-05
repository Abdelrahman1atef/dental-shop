import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../theme/app_colors.dart';
import '../../../theme/app_spacing.dart';
import '../../../theme/app_typography.dart';
import 'public_logo_mark.dart';

class AuthHeaderWidget extends StatelessWidget {
  final String title;
  final String subtitle;
  final double size;
  final bool compact;
  final bool circle;

  const AuthHeaderWidget({
    super.key,
    required this.title,
    required this.subtitle,
    this.compact = false,
    this.circle = false,
    this.size = 56,
  });

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: circle
          ? CrossAxisAlignment.center
          : CrossAxisAlignment.start,
      children: [
        circle ? PublicLogoCircle(showText: false) : PublicLogoMark(size: size),
        SizedBox(height: compact ? AppSizes.s20 : AppSizes.s32),
        Text(
          title,
          textAlign: TextAlign.start,
          style: AppStyles.s28ExtraBold.copyWith(color: AppColors.textPrimary),
        ),
        const SizedBox(height: AppSizes.s8),
        Text(
          subtitle,
          textAlign: TextAlign.start,
          style: AppStyles.s14Regular.copyWith(color: AppColors.textSecondary),
        ),
      ],
    );
  }
}

class HeaderRowAuth extends StatelessWidget {
  const HeaderRowAuth({super.key, this.onTap});
  final void Function()? onTap;
  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Padding(
          padding: const EdgeInsetsGeometry.directional(start: 12.0),
          child: InkWell(
            onTap: onTap ?? () => context.pop(),
            child: Container(
              padding: const EdgeInsets.all(AppSizes.s8),
              decoration: BoxDecoration(
                color: AppColors.accentLight.withValues(alpha: 0.5),
                borderRadius: BorderRadius.circular(AppSizes.r12),
                border: Border.all(color: AppColors.accentLight),
              ),
              child: Transform.flip(
                flipX: context.locale.languageCode == 'ar',
                child: Icon(
                  Icons.arrow_forward,
                  color: AppColors.primary,
                  size: 20,
                ),
              ),
            ),
          ),
        ),
        Container(
          padding: const EdgeInsets.symmetric(horizontal: 30, vertical: 50),
          decoration: BoxDecoration(
            color: AppColors.primary.withValues(alpha: .2),
            borderRadius: const BorderRadiusDirectional.only(
              bottomStart: Radius.circular(40),
            ),
          ),
          child: const PublicLogoMark(size: 40),
        ),
      ],
    );
  }
}

class AuthTitleSubTitle extends StatelessWidget {
  const AuthTitleSubTitle({
    super.key,
    required this.title,
    required this.subtitle,
  });
  final String title;
  final String subtitle;
  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          title,
          textAlign: TextAlign.start,
          style: AppStyles.s28ExtraBold.copyWith(color: AppColors.textPrimary),
        ),
        const SizedBox(height: AppSizes.s8),
        Text(
          subtitle,
          textAlign: TextAlign.start,
          style: AppStyles.s14Regular.copyWith(color: AppColors.textSecondary),
        ),
      ],
    );
  }
}

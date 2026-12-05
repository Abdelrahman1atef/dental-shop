import '../buttons/custom_button.dart';
import '../media/custom_image.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_spacing.dart';
import '../../../theme/app_typography.dart';
import '../../../extensions/extensions.dart';

class CustomSheet extends StatelessWidget {
  final String title;
  final String? description;
  final String? icon;
  final Widget? iconWidget;
  final Widget? widget;

  // Primary Action
  final String? primaryButtonText;
  final VoidCallback? onPrimaryPressed;
  final CustomButtonVariant primaryButtonVariant;

  // Secondary Action
  final String? secondaryButtonText;
  final VoidCallback? onSecondaryPressed;
  final CustomButtonVariant secondaryButtonVariant;

  /// When true and both buttons exist, they render side-by-side instead of
  /// stacked (the confirm/cancel layout).
  final bool buttonsInRow;

  const CustomSheet({
    super.key,
    required this.title,
    this.description,
    this.icon,
    this.iconWidget,
    this.primaryButtonText,
    this.onPrimaryPressed,
    this.primaryButtonVariant = CustomButtonVariant.primary,
    this.secondaryButtonText,
    this.onSecondaryPressed,
    this.secondaryButtonVariant = CustomButtonVariant.ghost,
    this.buttonsInRow = false,
    this.widget,
  });
  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(
        bottom: MediaQuery.of(context).viewInsets.bottom,
      ),
      child: SingleChildScrollView(
        child: Padding(
          padding: const EdgeInsets.symmetric(
            vertical: AppSizes.s48,
            horizontal: AppSizes.s48,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (iconWidget != null)
                SizedBox(height: 62, width: 62, child: iconWidget)
              else if (icon != null)
                CustomImage(icon!, width: 62, height: 62),

              if (icon != null || iconWidget != null) 16.ph,

              Text(
                title,
                style: AppStyles.s16Bold.copyWith(color: AppColors.secondary),
                textAlign: TextAlign.center,
              ),

              if (description != null) ...[
                8.ph,
                Text(
                  description!,
                  style: AppStyles.s12Regular.copyWith(
                    color: AppColors.textSecondary,
                  ),
                  textAlign: TextAlign.center,
                ),
              ],
              if (widget != null) ...[25.ph, widget!],
              if (buttonsInRow &&
                  primaryButtonText != null &&
                  secondaryButtonText != null) ...[
                22.ph,
                Row(
                  spacing: AppSizes.s12,
                  children: [
                    Expanded(child: _SecondarySheetButton(sheet: this)),
                    Expanded(child: _PrimarySheetButton(sheet: this)),
                  ],
                ),
              ] else ...[
                if (primaryButtonText != null) ...[
                  22.ph,
                  _PrimarySheetButton(sheet: this),
                ],
                if (secondaryButtonText != null) ...[
                  10.ph,
                  _SecondarySheetButton(sheet: this),
                ],
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _PrimarySheetButton extends StatelessWidget {
  final CustomSheet sheet;

  const _PrimarySheetButton({required this.sheet});

  @override
  Widget build(BuildContext context) {
    return CustomButton(
      text: sheet.primaryButtonText!,
      variant: sheet.primaryButtonVariant,
      onPressed: sheet.onPrimaryPressed,
    );
  }
}

class _SecondarySheetButton extends StatelessWidget {
  final CustomSheet sheet;

  const _SecondarySheetButton({required this.sheet});

  @override
  Widget build(BuildContext context) {
    final bool isGhost =
        sheet.secondaryButtonVariant == CustomButtonVariant.ghost;
    return CustomButton(
      text: sheet.secondaryButtonText!,
      variant: sheet.secondaryButtonVariant,
      backgroundColor: isGhost ? AppColors.black.withValues(alpha: .05) : null,
      textColor: isGhost ? AppColors.textSecondary : null,
      onPressed: sheet.onSecondaryPressed ?? () => context.pop(),
    );
  }
}

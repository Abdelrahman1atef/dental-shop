import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../localization/locale_keys.g.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_spacing.dart';
import '../../../theme/app_typography.dart';
import '../buttons/custom_button.dart';

/// The single confirmation dialog for the app (logout, delete account,
/// destructive actions, …).
///
/// Returns `true` when confirmed, `false`/`null` otherwise:
/// ```dart
/// final ok = await ConfirmDialog.show(
///   context,
///   title: LocaleKeys.common_delete.tr(),
///   message: LocaleKeys.common_delete.tr(),
///   confirmLabel: LocaleKeys.common_yes.tr(),
///   isDestructive: true,
/// );
/// ```
class ConfirmDialog extends StatelessWidget {
  final String title;
  final String message;
  final String confirmLabel;
  final String? cancelLabel;
  final IconData icon;
  final bool isDestructive;

  const ConfirmDialog({
    super.key,
    required this.title,
    required this.message,
    required this.confirmLabel,
    this.cancelLabel,
    this.icon = Icons.help_outline_rounded,
    this.isDestructive = false,
  });

  static Future<bool?> show(
    BuildContext context, {
    required String title,
    required String message,
    required String confirmLabel,
    String? cancelLabel,
    IconData icon = Icons.help_outline_rounded,
    bool isDestructive = false,
  }) {
    return showDialog<bool>(
      context: context,
      builder: (_) => ConfirmDialog(
        title: title,
        message: message,
        confirmLabel: confirmLabel,
        cancelLabel: cancelLabel,
        icon: icon,
        isDestructive: isDestructive,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final Color accent = isDestructive ? AppColors.error : AppColors.primary;

    return Dialog(
      backgroundColor: AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(AppSizes.r20),
      ),
      child: Padding(
        padding: const EdgeInsets.all(AppSizes.s24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            DecoratedBox(
              decoration: BoxDecoration(
                color: accent.withValues(alpha: 0.1),
                shape: BoxShape.circle,
              ),
              child: Padding(
                padding: const EdgeInsets.all(AppSizes.s16),
                child: Icon(icon, color: accent, size: 32),
              ),
            ),
            const SizedBox(height: AppSizes.s16),
            Text(
              title,
              textAlign: TextAlign.center,
              style: AppStyles.s16Bold.copyWith(color: AppColors.textPrimary),
            ),
            const SizedBox(height: AppSizes.s8),
            Text(
              message,
              textAlign: TextAlign.center,
              style: AppStyles.s14Regular.copyWith(
                color: AppColors.textSecondary,
              ),
            ),
            const SizedBox(height: AppSizes.s24),
            Row(
              spacing: AppSizes.s12,
              children: [
                Expanded(
                  child: CustomButton(
                    text: cancelLabel ?? LocaleKeys.common_cancel.tr(),
                    variant: CustomButtonVariant.ghost,
                    backgroundColor: AppColors.black.withValues(alpha: .05),
                    textColor: AppColors.textSecondary,
                    onPressed: () => Navigator.of(context).pop(false),
                  ),
                ),
                Expanded(
                  child: CustomButton(
                    text: confirmLabel,
                    variant: isDestructive
                        ? CustomButtonVariant.danger
                        : CustomButtonVariant.primary,
                    onPressed: () => Navigator.of(context).pop(true),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';

import '../../../localization/locale_keys.g.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_typography.dart';
import '../../../extensions/extensions.dart';
import '../media/custom_image.dart';

/// Visual flavour of an [AppStateMessage].
///
/// Only drives the default icon/colors — layout is identical for both.
enum AppStateMessageVariant { empty, error }

/// The single placeholder used for every non-content state in the app:
/// errors, empty lists, "nothing here yet" screens.
///
/// This is the one and only implementation. `AppErrorWidget`, `EmptyWidget`
/// and `CustomEmptyState` are thin deprecated wrappers around it — new code
/// must use [AppStateMessage] (usually indirectly, through
/// `StateBuilder`).
class AppStateMessage extends StatelessWidget {
  const AppStateMessage({
    super.key,
    required this.title,
    this.subtitle,
    this.variant = AppStateMessageVariant.empty,
    this.icon,
    this.imageKey,
    this.image,
    this.imageWidth,
    this.imageColor,
    this.actionLabel,
    this.onAction,
    this.actionIcon,
    this.iconColor,
    this.iconBackgroundColor,
    this.titleColor,
    this.isCard = true,
  });

  /// Error placeholder with the shared defaults (icon, retry button, wording).
  factory AppStateMessage.error({
    Key? key,
    String? title,
    String? message,
    VoidCallback? onRetry,
    String? buttonLabel,
    IconData? icon,
    Color? iconColor,
    Color? iconBackgroundColor,
    bool isCard = true,
  }) => AppStateMessage(
    key: key,
    variant: AppStateMessageVariant.error,
    title: title ?? LocaleKeys.errors_title.tr(),
    subtitle: message,
    icon: icon ?? Icons.wifi_off_rounded,
    actionLabel: onRetry == null
        ? null
        : (buttonLabel ?? LocaleKeys.errors_retry.tr()),
    onAction: onRetry,
    actionIcon: Icons.refresh_rounded,
    iconColor: iconColor,
    iconBackgroundColor: iconBackgroundColor,
    isCard: isCard,
  );

  /// Empty placeholder with the shared defaults.
  factory AppStateMessage.empty({
    Key? key,
    required String title,
    String? subtitle,
    String? imageKey,
    String? actionLabel,
    VoidCallback? onAction,
    IconData? icon,
    Color? iconColor,
    Color? iconBackgroundColor,
    bool isCard = true,
  }) => AppStateMessage(
    key: key,
    title: title,
    subtitle: subtitle,
    imageKey: imageKey,
    icon: icon,
    actionLabel: actionLabel,
    onAction: onAction,
    iconColor: iconColor,
    iconBackgroundColor: iconBackgroundColor,
    isCard: isCard,
  );

  final String title;
  final String? subtitle;
  final AppStateMessageVariant variant;

  /// Icon shown inside the circular badge. Ignored when [imageKey] or [image]
  /// is provided.
  final IconData? icon;

  /// Asset key (without extension) rendered as an svg inside the badge.
  final String? imageKey;

  /// Full asset path rendered stand-alone (no badge), for illustration-style
  /// placeholders.
  final String? image;
  final double? imageWidth;
  final Color? imageColor;

  final String? actionLabel;
  final VoidCallback? onAction;
  final IconData? actionIcon;

  final Color? iconColor;
  final Color? iconBackgroundColor;
  final Color? titleColor;

  /// Wraps the content in the standard white rounded card.
  final bool isCard;

  bool get _isError => variant == AppStateMessageVariant.error;

  Color get _accent =>
      iconColor ?? (_isError ? AppColors.error : AppColors.primary);

  @override
  Widget build(BuildContext context) {
    final content = Column(
      mainAxisSize: MainAxisSize.min,
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        if (image != null)
          CustomImage(image!, width: imageWidth ?? 150, color: imageColor)
        else
          _Badge(
            icon:
                icon ??
                (_isError
                    ? Icons.wifi_off_rounded
                    : Icons.hourglass_empty_rounded),
            imageKey: imageKey,
            color: _accent,
            backgroundColor:
                iconBackgroundColor ?? _accent.withValues(alpha: 0.1),
          ),
        16.ph,
        Text(
          title,
          style: AppStyles.s16Bold.copyWith(
            color: titleColor ?? AppColors.textPrimary,
          ),
          textAlign: TextAlign.center,
        ),
        if (subtitle != null && subtitle!.isNotEmpty) ...[
          6.ph,
          Text(
            subtitle!,
            style: AppStyles.s14Regular.copyWith(
              color: AppColors.textSecondary,
            ),
            textAlign: TextAlign.center,
          ),
        ],
        if (actionLabel != null && onAction != null) ...[
          20.ph,
          _ActionButton(
            label: actionLabel!,
            icon: actionIcon,
            onPressed: onAction!,
          ),
        ],
      ],
    );

    if (!isCard) {
      return Padding(
        padding: const EdgeInsets.symmetric(horizontal: 24),
        child: content,
      );
    }

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 56),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(16),
        boxShadow: [
          BoxShadow(
            color: AppColors.black.withValues(alpha: 0.07),
            blurRadius: 12,
            offset: const Offset(0, 2),
          ),
        ],
      ),
      child: content,
    );
  }
}

class _Badge extends StatelessWidget {
  const _Badge({
    required this.icon,
    required this.color,
    required this.backgroundColor,
    this.imageKey,
  });

  final IconData icon;
  final String? imageKey;
  final Color color;
  final Color backgroundColor;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 80,
      height: 80,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: backgroundColor, shape: BoxShape.circle),
      child: imageKey == null
          ? Icon(icon, size: 36, color: color)
          : CustomImage(imageKey!.svg(), width: 36),
    );
  }
}

class _ActionButton extends StatelessWidget {
  const _ActionButton({
    required this.label,
    required this.onPressed,
    this.icon,
  });

  final String label;
  final IconData? icon;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    final style = ElevatedButton.styleFrom(
      backgroundColor: AppColors.primary,
      foregroundColor: AppColors.white,
      padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 10),
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(33)),
      elevation: 0,
      minimumSize: const Size(0, 44),
    );
    final text = Text(
      label,
      style: AppStyles.s14Bold.copyWith(color: AppColors.white),
    );

    if (icon == null) {
      return ElevatedButton(onPressed: onPressed, style: style, child: text);
    }
    return ElevatedButton.icon(
      onPressed: onPressed,
      style: style,
      icon: Icon(icon, size: 18),
      label: text,
    );
  }
}

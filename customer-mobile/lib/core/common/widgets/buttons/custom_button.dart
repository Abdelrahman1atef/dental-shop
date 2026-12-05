import 'package:flutter/material.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_spacing.dart';
import '../../../theme/app_typography.dart';

enum CustomButtonVariant { primary, secondary, outline, ghost, danger }

enum CustomButtonSize {
  /// Height 40
  small,

  /// Height 48
  medium,

  /// Height 56
  large,
}

class CustomButton extends StatelessWidget {
  final String? text;
  final TextStyle? textStyle;
  final VoidCallback? onPressed;
  final CustomButtonVariant variant;
  final CustomButtonSize size;
  final bool isLoading;
  final bool isDisabled;
  final Widget? leadingIcon;
  final Widget? trailingIcon;
  final double? width;
  final double? height;
  final BorderRadius? borderRadius;

  // Overrides for legacy support / special cases
  final Color? backgroundColor;
  final Color? textColor;
  final Color? borderColor;
  final EdgeInsets? padding;

  const CustomButton({
    super.key,
    this.text,
    this.onPressed,
    this.variant = CustomButtonVariant.primary,
    this.size = CustomButtonSize.medium,
    this.isLoading = false,
    this.isDisabled = false,
    this.leadingIcon,
    this.trailingIcon,
    this.width,
    this.height,
    this.borderRadius,
    this.backgroundColor,
    this.textColor,
    this.borderColor,
    this.textStyle,
    this.padding,
    this.child,
  });

  const CustomButton.outlined({
    super.key,
    this.text,
    this.onPressed,
    this.size = CustomButtonSize.medium,
    this.isLoading = false,
    this.isDisabled = false,
    this.leadingIcon,
    this.trailingIcon,
    this.width,
    this.height,
    this.borderRadius,
    this.backgroundColor,
    this.textColor,
    this.borderColor,
    this.textStyle,
    this.padding,
    this.child,
  }) : variant = CustomButtonVariant.outline;

  final Widget? child;

  bool get _isEnabled => !isDisabled && !isLoading && onPressed != null;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: width,
      child: Material(
        color: AppColors.transparent,
        child: InkWell(
          onTap: _isEnabled ? onPressed : null,
          borderRadius: borderRadius ?? BorderRadius.circular(AppSizes.rPill),
          child: Container(
            height: height ?? _getHeight(),
            padding: padding ?? const EdgeInsets.symmetric(horizontal: 16),
            decoration: BoxDecoration(
              color: _isEnabled
                  ? (backgroundColor ?? _getBackgroundColor())
                  : _getBackgroundColor(),
              border: borderColor != null
                  ? Border.all(color: borderColor!)
                  : _getBorder(),
              borderRadius:
                  borderRadius ?? BorderRadius.circular(AppSizes.rPill),
            ),
            child: Center(
              child: isLoading
                  ? const SizedBox(
                      height: 20,
                      width: 20,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        valueColor: AlwaysStoppedAnimation<Color>(
                          AppColors.white,
                        ),
                      ),
                    )
                  : child ??
                        Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          mainAxisSize: MainAxisSize.min,
                          spacing: 8,
                          children: [
                            ?leadingIcon,
                            if (text != null)
                              Text(
                                text!,
                                style:
                                    textStyle ??
                                    AppStyles.s16Bold.withColor(
                                      variant == CustomButtonVariant.outline
                                          ? textColor ?? AppColors.primary
                                          : textColor ?? AppColors.white,
                                    ),
                              ),
                            ?trailingIcon,
                          ],
                        ),
            ),
          ),
        ),
      ),
    );
  }

  Color _getBackgroundColor() {
    if (!_isEnabled) return AppColors.disabled;

    switch (variant) {
      case CustomButtonVariant.primary:
        return AppColors.primary;
      case CustomButtonVariant.secondary:
        return AppColors.accentLight;
      case CustomButtonVariant.outline:
      case CustomButtonVariant.ghost:
        return AppColors.transparent;
      case CustomButtonVariant.danger:
        return AppColors.error;
    }
  }

  BoxBorder? _getBorder() {
    if (variant == CustomButtonVariant.outline && _isEnabled) {
      return Border.all(color: AppColors.primary, width: 1);
    }
    return null;
  }

  double _getHeight() {
    switch (size) {
      case CustomButtonSize.small:
        return 40;
      case CustomButtonSize.medium:
        return 48;
      case CustomButtonSize.large:
        return 56;
    }
  }
}

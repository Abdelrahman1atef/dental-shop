import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_typography.dart';
import '../../../extensions/extensions.dart';

class CustomTextField extends StatelessWidget {
  final TextEditingController? controller;
  final String? hintText;
  final String? label;
  final String? errorText;
  final bool obscureText;
  final TextInputType? keyboardType;
  final TextInputAction? textInputAction;
  final ValueChanged<String>? onChanged;
  final ValueChanged<String>? onSubmitted;
  final FormFieldValidator<String>? validator;
  final bool enabled;
  final bool showFlag;
  final bool readOnly;
  final bool autofocus;
  final bool star;
  final int? maxLines;
  final int? minLines;
  final int? maxLength;
  final Widget? prefixIcon;
  final Widget? suffixIcon;
  final List<TextInputFormatter>? inputFormatters;
  final VoidCallback? onTap;
  final String? counterText;
  final Color? fillColor;
  final EdgeInsetsGeometry? contentPadding;
  final double borderRadius;
  final bool hasBorder;

  const CustomTextField({
    super.key,
    this.controller,
    this.hintText,
    this.label,
    this.errorText,
    this.obscureText = false,
    this.keyboardType,
    this.textInputAction,
    this.onChanged,
    this.onSubmitted,
    this.validator,
    this.enabled = true,
    this.readOnly = false,
    this.autofocus = false,
    this.maxLines = 1,
    this.minLines,
    this.maxLength,
    this.prefixIcon,
    this.suffixIcon,
    this.inputFormatters,
    this.onTap,
    this.counterText,
    this.showFlag = false,
    this.star = false,
    this.fillColor,
    this.contentPadding,
    this.borderRadius = 35.0,
    this.hasBorder = true,
  });

  /// One `OutlineInputBorder` for every state of the field — they only ever
  /// differ by color. Respects [hasBorder] and [borderRadius] in one place.
  OutlineInputBorder _border({Color? color, double width = 1}) {
    return OutlineInputBorder(
      borderRadius: BorderRadius.circular(borderRadius),
      borderSide: hasBorder
          ? BorderSide(color: color ?? AppColors.border, width: width)
          : BorderSide.none,
    );
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        if (label != null) ...[
          Row(
            children: [
              Text(label!, style: AppStyles.s14Medium.textPrimary),
              if (star == true) ...[
                Text(' *', style: TextStyle(color: AppColors.error)),
              ],
            ],
          ),
          8.ph,
        ],
        TextFormField(
          onTapOutside: (event) {
            FocusScope.of(context).unfocus();
          },
          controller: controller,
          decoration: InputDecoration(
            counterText: counterText,
            hintText: hintText,
            hintStyle: AppStyles.s14Regular.withColor(
              AppColors.textSecondary.withValues(alpha: 0.5),
            ),
            errorText: errorText,
            filled: true,
            fillColor: fillColor ?? AppColors.surface,
            contentPadding:
                contentPadding ??
                const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
            border: _border(),
            enabledBorder: _border(),
            focusedBorder: _border(color: AppColors.primary),
            errorBorder: _border(color: AppColors.error),
            focusedErrorBorder: _border(color: AppColors.error),
            prefixIcon: prefixIcon,
            suffixIcon: suffixIcon,
            prefixIconConstraints: BoxConstraints(
              maxWidth: 48,
              minWidth: 48,
              maxHeight: 28,
              minHeight: 28,
            ),
          ),
          style: AppStyles.s16SemiBold.textPrimary,
          obscureText: obscureText,
          keyboardType: keyboardType,
          textInputAction: textInputAction,
          onChanged: onChanged,
          onFieldSubmitted: onSubmitted,
          validator: validator,
          enabled: enabled,
          readOnly: readOnly,
          autofocus: autofocus,
          maxLines: maxLines,
          minLines: minLines,
          maxLength: maxLength,
          inputFormatters: inputFormatters,
          onTap: onTap,
          cursorColor: AppColors.primary,
        ),
      ],
    );
  }
}

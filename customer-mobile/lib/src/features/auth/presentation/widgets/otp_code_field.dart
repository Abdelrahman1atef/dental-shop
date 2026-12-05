import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../../../core/theme/app_colors.dart';
import '../../../../../core/theme/app_spacing.dart';
import '../../../../../core/theme/app_typography.dart';

/// Segmented OTP input: one hidden [TextField] drives [length] display boxes,
/// so paste, backspace, and keyboard focus all behave like a normal field.
class OtpCodeField extends StatefulWidget {
  static const int length = 4;

  final TextEditingController controller;
  final ValueChanged<String> onCompleted;

  const OtpCodeField({
    super.key,
    required this.controller,
    required this.onCompleted,
  });

  @override
  State<OtpCodeField> createState() => _OtpCodeFieldState();
}

class _OtpCodeFieldState extends State<OtpCodeField> {
  final FocusNode _focusNode = FocusNode();

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_onChanged);
  }

  @override
  void dispose() {
    widget.controller.removeListener(_onChanged);
    _focusNode.dispose();
    super.dispose();
  }

  void _onChanged() {
    setState(() {});
    if (widget.controller.text.length == OtpCodeField.length) {
      widget.onCompleted(widget.controller.text);
    }
  }

  @override
  Widget build(BuildContext context) {
    final code = widget.controller.text;

    return GestureDetector(
      onTap: () => _focusNode.requestFocus(),
      child: Stack(
        alignment: Alignment.center,
        children: [
          // Invisible input that owns the actual text and keyboard.
          Opacity(
            opacity: 0,
            child: TextField(
              controller: widget.controller,
              focusNode: _focusNode,
              keyboardType: TextInputType.number,
              maxLength: OtpCodeField.length,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              autofocus: true,
            ),
          ),
          Directionality(
            textDirection: TextDirection.ltr,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              spacing: AppSizes.s12,
              children: List.generate(OtpCodeField.length, (index) {
                final bool isFilled = index < code.length;
                final bool isActive =
                    _focusNode.hasFocus && index == code.length;
                return Container(
                  width: 56,
                  height: 56,
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: AppColors.surface,
                    borderRadius: BorderRadius.circular(AppSizes.r12),
                    border: Border.all(
                      color: isActive || isFilled
                          ? AppColors.primary
                          : AppColors.border,
                      width: isActive ? 2 : 1,
                    ),
                  ),
                  child: Text(
                    isFilled ? code[index] : '',
                    style: AppStyles.s22ExtraBold.copyWith(
                      color: AppColors.textPrimary,
                    ),
                  ),
                );
              }),
            ),
          ),
        ],
      ),
    );
  }
}

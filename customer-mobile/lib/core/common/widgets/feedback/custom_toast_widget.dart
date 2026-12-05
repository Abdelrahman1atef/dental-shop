import 'package:flutter/material.dart';
import '../../../services/alerts.dart'; // For SnackState enum
import '../../../theme/app_colors.dart';
import '../../../extensions/extensions.dart';
import '../../../theme/app_typography.dart';

class CustomToastWidget extends StatelessWidget {
  const CustomToastWidget({
    super.key,
    required this.text,
    this.state = SnackState.success,
  });

  final String text;
  final SnackState state;

  @override
  Widget build(BuildContext context) {
    return Align(
      alignment: Alignment.bottomCenter,
      child:
          Row(
            mainAxisAlignment: MainAxisAlignment.start,
            children: [
              Icon(
                state == SnackState.success ? Icons.check_circle : Icons.error,
                color: AppColors.white,
                size: 28,
              ),
              12.pw,
              Expanded(
                child: Text(
                  text,
                  textAlign: TextAlign.start,
                  style: AppStyles.s15Regular.copyWith(
                    color: AppColors.white,
                    fontWeight: FontWeight.bold,
                  ),
                ),
              ),
            ],
          ).setContainerToView(
            color: state == SnackState.success
                ? AppColors.primary
                : AppColors.error,
            margin: 20,
            radius: 8,
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 10),
          ),
    );
  }
}

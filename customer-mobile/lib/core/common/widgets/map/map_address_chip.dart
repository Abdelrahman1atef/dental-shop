import 'package:flutter/material.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_typography.dart';
import '../../../extensions/extensions.dart';

class MapAddressChip extends StatelessWidget {
  final String address;
  final bool isLoading;

  const MapAddressChip({
    super.key,
    required this.address,
    required this.isLoading,
  });

  @override
  Widget build(BuildContext context) {
    if (address.isEmpty && !isLoading) {
      return const SizedBox.shrink();
    }

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 18),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(
            Icons.location_on_rounded,
            color: AppColors.primaryLight,
            size: 20,
          ),
          8.pw,
          Flexible(
            child: isLoading
                ? const SizedBox(
                    height: 16,
                    width: 16,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : Text(
                    address,
                    style: AppStyles.s14Bold.copyWith(
                      color: AppColors.primaryDark,
                    ),
                    overflow: TextOverflow.ellipsis,
                  ),
          ),
        ],
      ),
    );
  }
}

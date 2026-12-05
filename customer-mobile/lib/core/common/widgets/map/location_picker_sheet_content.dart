import 'package:flutter/material.dart';
import 'package:google_maps_flutter/google_maps_flutter.dart';
import '../buttons/custom_button.dart';
import 'map_picker_widget.dart';
import '../../../theme/app_colors.dart';
import '../../../theme/app_typography.dart';
import '../../../extensions/extensions.dart';

class LocationPickerSheetContent extends StatelessWidget {
  final String title;
  final String subtitle;
  final String confirmLabel;
  final String skipLabel;
  final Set<Marker>? markers;
  final void Function(double lat, double lng, String address) onLocationPicked;
  final VoidCallback onConfirmTap;
  final VoidCallback? onSkipTap;

  const LocationPickerSheetContent({
    super.key,
    required this.title,
    required this.subtitle,
    required this.confirmLabel,
    required this.skipLabel,
    required this.markers,
    required this.onLocationPicked,
    required this.onConfirmTap,
    required this.onSkipTap,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      child: Column(
        children: [
          8.ph,
          const _SheetHandle(),
          16.ph,
          Icon(Icons.location_on_sharp, size: 48, color: AppColors.gray50),
          12.ph,
          Text(
            title,
            style: AppStyles.s16Bold.copyWith(color: AppColors.primaryDark),
          ),
          12.ph,
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 24),
            child: Text(
              subtitle,
              style: AppStyles.s14Medium.copyWith(
                color: AppColors.textSecondary,
              ),
              textAlign: TextAlign.center,
            ),
          ),
          16.ph,
          Expanded(
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              child: MapPickerWidget(
                onLocationPicked: onLocationPicked,
                markers: markers,
              ),
            ),
          ),
          20.ph,
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20),
            child: CustomButton(
              text: confirmLabel,
              onPressed: onConfirmTap,
              backgroundColor: AppColors.primaryLight,
              textColor: AppColors.white,
              borderRadius: BorderRadius.circular(30),
              padding: const EdgeInsets.symmetric(vertical: 16),
              textStyle: AppStyles.s16Bold.copyWith(color: AppColors.white),
            ),
          ),
          18.ph,
          if (onSkipTap != null)
            _SkipButton(label: skipLabel, onTap: onSkipTap!)
          else
            30.ph,
        ],
      ),
    );
  }
}

class _SheetHandle extends StatelessWidget {
  const _SheetHandle();

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 40,
      height: 4,
      decoration: BoxDecoration(
        color: AppColors.textSecondary.withValues(alpha: 0.4),
        borderRadius: BorderRadius.circular(2),
      ),
    );
  }
}

class _SkipButton extends StatelessWidget {
  final String label;
  final VoidCallback onTap;

  const _SkipButton({required this.label, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.only(bottom: 40),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Text(
              label,
              style: AppStyles.s14Bold.copyWith(color: AppColors.textSecondary),
            ),
            4.pw,
            Icon(Icons.arrow_forward, color: AppColors.textSecondary, size: 16),
          ],
        ),
      ),
    );
  }
}

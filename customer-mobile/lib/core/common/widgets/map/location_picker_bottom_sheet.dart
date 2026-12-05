import '../../../localization/locale_keys.g.dart';
import 'location_picker_sheet_content.dart';
import '../../../theme/app_colors.dart';
import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:google_maps_flutter/google_maps_flutter.dart';

/// A reusable bottom sheet that wraps [MapPickerWidget].
///
/// Shows a header, the map, a confirm button, and an optional skip link.
/// Use [LocationPickerBottomSheet.show] as a convenience static method.
///
/// Example:
/// ```dart
/// LocationPickerBottomSheet.show(
///   context,
///   onConfirm: (lat, lng, address) { ... },
///   onSkip: () { ... },
/// );
/// ```
class LocationPickerBottomSheet extends StatefulWidget {
  /// Callback when the user confirms their address.
  final void Function(double lat, double lng, String address) onConfirm;

  /// Optional callback to skip address picking.
  final VoidCallback? onSkip;

  /// Sheet title. Defaults to the localized `map.pick_title`.
  final String? title;

  /// Subtitle shown below the title. Defaults to `map.pick_subtitle`.
  final String? subtitle;

  /// Confirm button label. Defaults to `map.confirm`.
  final String? confirmLabel;

  /// Skip link label (defaults to `map.skip`). Hidden when [onSkip] is null.
  final String? skipLabel;

  /// Optional list of markers to show on the map.
  final Set<Marker>? markers;

  const LocationPickerBottomSheet({
    super.key,
    required this.onConfirm,
    this.onSkip,
    this.title,
    this.subtitle,
    this.confirmLabel,
    this.skipLabel,
    this.markers,
  });

  /// Convenience method – shows the sheet as a modal bottom sheet.
  static Future<T?> show<T>(
    BuildContext context, {
    required void Function(double lat, double lng, String address) onConfirm,
    VoidCallback? onSkip,
    String? title,
    String? subtitle,
    String? confirmLabel,
    String? skipLabel,
    Set<Marker>? markers,
  }) {
    return showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.transparent,
      builder: (_) => LocationPickerBottomSheet(
        onConfirm: onConfirm,
        onSkip: onSkip,
        title: title,
        subtitle: subtitle,
        confirmLabel: confirmLabel,
        skipLabel: skipLabel,
        markers: markers,
      ),
    );
  }

  @override
  State<LocationPickerBottomSheet> createState() =>
      _LocationPickerBottomSheetState();
}

class _LocationPickerBottomSheetState extends State<LocationPickerBottomSheet> {
  double? _lat;
  double? _lng;
  String _address = '';

  @override
  Widget build(BuildContext context) {
    return DraggableScrollableSheet(
      initialChildSize: 0.92,
      maxChildSize: 0.95,
      minChildSize: 0.6,
      builder: (_, __) {
        return LocationPickerSheetContent(
          title: widget.title ?? LocaleKeys.map_pick_title.tr(),
          subtitle: widget.subtitle ?? LocaleKeys.map_pick_subtitle.tr(),
          confirmLabel: widget.confirmLabel ?? LocaleKeys.map_confirm.tr(),
          skipLabel: widget.skipLabel ?? LocaleKeys.map_skip.tr(),
          markers: widget.markers,
          onLocationPicked: (lat, lng, address) {
            _lat = lat;
            _lng = lng;
            _address = address;
          },
          onConfirmTap: () {
            Navigator.pop(context);
            widget.onConfirm(_lat ?? 0, _lng ?? 0, _address);
          },
          onSkipTap: widget.onSkip == null
              ? null
              : () {
                  Navigator.pop(context);
                  widget.onSkip!();
                },
        );
      },
    );
  }
}

import 'package:flutter/foundation.dart';
import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:google_maps_flutter/google_maps_flutter.dart';
import '../../../theme/app_colors.dart';

class MapViewArea extends StatelessWidget {
  final LatLng current;
  final double initialZoom;
  final Set<Marker>? markers;
  final bool isLoadingLocation;
  final void Function(GoogleMapController controller) onMapCreated;
  final void Function(CameraPosition position) onCameraMove;
  final VoidCallback onCameraIdle;

  const MapViewArea({
    super.key,
    required this.current,
    required this.initialZoom,
    required this.markers,
    required this.isLoadingLocation,
    required this.onMapCreated,
    required this.onCameraMove,
    required this.onCameraIdle,
  });

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(16),
      child: Stack(
        alignment: Alignment.center,
        children: [
          GoogleMap(
            initialCameraPosition: CameraPosition(
              target: current,
              zoom: initialZoom,
            ),
            onMapCreated: onMapCreated,
            onCameraMove: onCameraMove,
            onCameraIdle: onCameraIdle,
            myLocationEnabled: true,
            myLocationButtonEnabled: true,
            zoomControlsEnabled: false,
            markers: markers ?? {},
            gestureRecognizers: <Factory<OneSequenceGestureRecognizer>>{
              Factory<OneSequenceGestureRecognizer>(
                () => EagerGestureRecognizer(),
              ),
            },
          ),
          if (markers == null || markers!.isEmpty)
            Icon(Icons.location_pin, color: AppColors.primaryLight, size: 40),
          if (isLoadingLocation)
            Container(
              color: AppColors.white.withValues(alpha: 0.54),
              child: const Center(child: CircularProgressIndicator()),
            ),
        ],
      ),
    );
  }
}

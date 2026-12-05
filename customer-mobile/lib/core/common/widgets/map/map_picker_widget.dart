import 'map_address_chip.dart';
import 'map_view_area.dart';
import '../../functions/location_helper.dart';
import '../../../extensions/extensions.dart';
import 'package:flutter/material.dart';
import 'package:google_maps_flutter/google_maps_flutter.dart';

/// A pure UI widget that displays a Google Map with a centre-pin.
/// The parent is responsible for hosting this widget in any layout;
/// it emits picked coordinates + a human-readable address via callbacks.
///
/// Usage:
/// ```dart
/// MapPickerWidget(
///   onLocationPicked: (lat, lng, address) { ... },
/// )
/// ```
class MapPickerWidget extends StatefulWidget {
  /// Emitted whenever the user stops moving the camera.
  final void Function(double lat, double lng, String address) onLocationPicked;

  /// Initial map centre. Defaults to [LocationHelper.defaultLocation].
  final LatLng initialPosition;

  /// Initial zoom level.
  final double initialZoom;

  /// Optional list of markers to show on the map.
  final Set<Marker>? markers;

  const MapPickerWidget({
    super.key,
    required this.onLocationPicked,
    this.initialPosition = LocationHelper.defaultLocation,
    this.initialZoom = 15,
    this.markers,
  });

  @override
  State<MapPickerWidget> createState() => _MapPickerWidgetState();
}

class _MapPickerWidgetState extends State<MapPickerWidget> {
  GoogleMapController? _controller;
  LatLng _current = LocationHelper.defaultLocation;
  String _address = '';
  bool _loadingAddress = false;
  bool _loadingLocation = false;

  @override
  void initState() {
    super.initState();
    _current = widget.initialPosition;
    _fetchCurrentLocation();
  }

  @override
  void dispose() {
    _controller?.dispose();
    super.dispose();
  }

  // ── Location Helpers ────────────────────────────────────────────────────────

  Future<void> _fetchCurrentLocation() async {
    if (!mounted) return;
    setState(() => _loadingLocation = true);
    final latLng = await LocationHelper.getCurrentLocation();
    if (!mounted) return;
    _current = latLng;
    _controller?.animateCamera(
      CameraUpdate.newLatLngZoom(latLng, widget.initialZoom),
    );
    setState(() => _loadingLocation = false);
    await _reverseGeocode(latLng);
  }

  Future<void> _reverseGeocode(LatLng latLng) async {
    if (!mounted) return;
    setState(() => _loadingAddress = true);
    final address = await LocationHelper.getAddressFromLatLng(latLng);
    if (!mounted) return;
    setState(() {
      _address = address;
      _loadingAddress = false;
    });
    if (address.isNotEmpty) {
      widget.onLocationPicked(latLng.latitude, latLng.longitude, address);
    }
  }

  // ── Map Callbacks ────────────────────────────────────────────────────────────

  void _onMapCreated(GoogleMapController controller) {
    _controller = controller;
    if (widget.markers != null && widget.markers!.isNotEmpty) {
      _centerCameraOnMarkers();
    }
  }

  void _centerCameraOnMarkers() {
    if (_controller == null ||
        widget.markers == null ||
        widget.markers!.isEmpty) {
      return;
    }

    double minLat = widget.markers!.first.position.latitude;
    double maxLat = widget.markers!.first.position.latitude;
    double minLng = widget.markers!.first.position.longitude;
    double maxLng = widget.markers!.first.position.longitude;

    for (var marker in widget.markers!) {
      if (marker.position.latitude < minLat) minLat = marker.position.latitude;
      if (marker.position.latitude > maxLat) maxLat = marker.position.latitude;
      if (marker.position.longitude < minLng) {
        minLng = marker.position.longitude;
      }
      if (marker.position.longitude > maxLng) {
        maxLng = marker.position.longitude;
      }
    }

    final bounds = LatLngBounds(
      southwest: LatLng(minLat, minLng),
      northeast: LatLng(maxLat, maxLng),
    );

    _controller?.animateCamera(CameraUpdate.newLatLngBounds(bounds, 50));
  }

  void _onCameraMove(CameraPosition position) {
    _current = position.target;
  }

  void _onCameraIdle() {
    _reverseGeocode(_current);
  }

  // ── Build ────────────────────────────────────────────────────────────────────

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        MapAddressChip(address: _address, isLoading: _loadingAddress),
        if (_address.isNotEmpty || _loadingAddress) 12.ph,
        Expanded(
          child: MapViewArea(
            current: _current,
            initialZoom: widget.initialZoom,
            markers: widget.markers,
            isLoadingLocation: _loadingLocation,
            onMapCreated: _onMapCreated,
            onCameraMove: _onCameraMove,
            onCameraIdle: _onCameraIdle,
          ),
        ),
      ],
    );
  }
}

import 'package:geocoding/geocoding.dart';
import 'package:geolocator/geolocator.dart';
import 'package:google_maps_flutter/google_maps_flutter.dart';

import '../../utils/log.dart';

/// The single source of geolocation + reverse-geocoding for the app.
/// Map widgets must use this instead of talking to Geolocator/Geocoding
/// directly, so permissions, timeouts, and fallbacks live in one place.
class LocationHelper {
  /// Fallback map centre when location is unavailable — adjust per project.
  static const LatLng defaultLocation = LatLng(24.7136, 46.6753); // Riyadh

  static final Geocoding _geocoding = Geocoding();

  static Future<LatLng> getCurrentLocation() async {
    try {
      bool serviceEnabled;
      LocationPermission permission;

      serviceEnabled = await Geolocator.isLocationServiceEnabled();
      if (!serviceEnabled) {
        Log.warning(
          '[LocationHelper] Location services disabled, using default',
        );
        return defaultLocation;
      }

      permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
        if (permission == LocationPermission.denied) {
          Log.warning('[LocationHelper] Permission denied, using default');
          return defaultLocation;
        }
      }

      if (permission == LocationPermission.deniedForever) {
        Log.warning(
          '[LocationHelper] Permission denied forever, using default',
        );
        return defaultLocation;
      }

      Log.info('[LocationHelper] Fetching location: Checking last known...');
      // 1. Try last known position first (fastest)
      final lastKnown = await Geolocator.getLastKnownPosition();
      if (lastKnown != null) {
        Log.info(
          '[LocationHelper] Last known position found: ${lastKnown.latitude}, ${lastKnown.longitude}',
        );
        return LatLng(lastKnown.latitude, lastKnown.longitude);
      }

      Log.info('[LocationHelper] No last known. Fetched current position...');

      // 2. High accuracy fresh position with a strict timeout
      final position =
          await Geolocator.getCurrentPosition(
            locationSettings: const LocationSettings(
              accuracy: LocationAccuracy.high,
            ),
          ).timeout(
            const Duration(seconds: 4), // Reduced from 5 to 4 for better UX
            onTimeout: () {
              Log.warning('[LocationHelper] Timeout: No position fix');
              throw Exception('Location timeout');
            },
          );

      Log.info(
        '[LocationHelper] Fresh position: ${position.latitude}, ${position.longitude}',
      );
      return LatLng(position.latitude, position.longitude);
    } catch (e) {
      Log.error('[LocationHelper] Error/Timeout: Using fallback', e);
      return defaultLocation;
    }
  }

  static Future<String> getAddressFromLatLng(LatLng position) async {
    try {
      Log.info(
        '[LocationHelper] Fetching address for: ${position.latitude}, ${position.longitude}',
      );
      List<Placemark> placemarks = await _geocoding
          .placemarkFromCoordinates(position.latitude, position.longitude)
          .timeout(const Duration(seconds: 3));

      if (placemarks.isNotEmpty) {
        Placemark place = placemarks[0];
        // Construct a readable address: "Street, Locality" or "Locality, Country"
        String street = place.street ?? '';
        String subLocality = place.subLocality ?? '';
        String locality = place.locality ?? '';

        if (subLocality.isNotEmpty && locality.isNotEmpty) {
          return "$subLocality, $locality";
        } else if (street.isNotEmpty && locality.isNotEmpty) {
          return "$street, $locality";
        } else {
          return locality.isNotEmpty ? locality : (place.name ?? '');
        }
      }
    } catch (e) {
      // Fallback
    }
    return "";
  }
}

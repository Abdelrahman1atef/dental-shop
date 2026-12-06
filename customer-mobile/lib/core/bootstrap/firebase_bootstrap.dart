import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_auth/firebase_auth.dart';
import 'package:flutter/foundation.dart';
import 'package:firebase_messaging/firebase_messaging.dart';

import '../../firebase_options.dart';
import '../config/remote_config_service.dart';
import '../services/notifications/fcm_service.dart';
import '../utils/log.dart';

/// One-step Firebase activation.
///
/// The base ships with a placeholder `firebase_options.dart` that throws
/// [UnsupportedError]; in that state [init] logs and returns, and the app
/// runs without Firebase. After a project runs `flutterfire configure`
/// (which overwrites `firebase_options.dart`), Firebase core, Remote
/// Config, and FCM all activate here with no further code changes.
class FirebaseBootstrap {
  FirebaseBootstrap._();

  /// True once [Firebase.initializeApp] succeeded this run.
  static bool isConfigured = false;

  static Future<void> init() async {
    const emulator = String.fromEnvironment('FIREBASE_AUTH_EMULATOR_HOST');
    if (emulator.isNotEmpty &&
        (!kDebugMode ||
            !RegExp(
              r'\A(?:127\.0\.0\.1|10\.0\.2\.2|localhost):[0-9]{1,5}\z',
            ).hasMatch(emulator))) {
      throw StateError(
        'Firebase Auth Emulator is restricted to local debug builds.',
      );
    }
    try {
      await Firebase.initializeApp(
        options: DefaultFirebaseOptions.currentPlatform,
      );
      isConfigured = true;
    } on UnsupportedError {
      Log.info(
        'Firebase not configured (placeholder firebase_options.dart) — '
        'running without Firebase.',
      );
      return;
    } catch (e) {
      Log.error('Firebase initialization failed', e);
      return;
    }

    if (emulator.isNotEmpty) {
      final parts = emulator.split(':');
      await FirebaseAuth.instance.useAuthEmulator(
        parts.first,
        int.parse(parts.last),
      );
      return; // Emulator integration never contacts Remote Config, FCM, or production Firebase services.
    }

    // Must run before the first API call: NetworkConfig captures
    // RemoteConfigService.baseUrl on its first resolution.
    await RemoteConfigService.init();

    FirebaseMessaging.onBackgroundMessage(
      FBMessaging.firebaseMessagingBackgroundHandler,
    );
    await FBMessaging.initialize();
  }
}

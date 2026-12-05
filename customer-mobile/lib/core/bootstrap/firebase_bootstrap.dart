import 'package:firebase_core/firebase_core.dart';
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

    // Must run before the first API call: NetworkConfig captures
    // RemoteConfigService.baseUrl on its first resolution.
    await RemoteConfigService.init();

    FirebaseMessaging.onBackgroundMessage(
      FBMessaging.firebaseMessagingBackgroundHandler,
    );
    await FBMessaging.initialize();
  }
}

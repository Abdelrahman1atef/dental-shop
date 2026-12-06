// PLACEHOLDER: Replace this file by running `flutterfire configure`
// once the Firebase project for the app is created.
import 'package:firebase_core/firebase_core.dart';
import 'package:flutter/foundation.dart';

class DefaultFirebaseOptions {
  DefaultFirebaseOptions._();

  static FirebaseOptions get currentPlatform {
    const emulator = String.fromEnvironment('FIREBASE_AUTH_EMULATOR_HOST');
    if (emulator.isNotEmpty) {
      const project = String.fromEnvironment(
        'FIREBASE_AUTH_EMULATOR_PROJECT',
        defaultValue: 'demo-dental-shop',
      );
      return FirebaseOptions(
        apiKey: 'demo-api-key',
        appId: defaultTargetPlatform == TargetPlatform.android
            ? '1:000000000000:android:synthetic'
            : '1:000000000000:ios:synthetic',
        messagingSenderId: '000000000000',
        projectId: project,
      );
    }
    throw UnsupportedError(
      'Firebase project options are not configured. Use a local Auth Emulator for synthetic development.',
    );
  }
}

import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import '../../session/user_session.dart';
import '../../utils/log.dart';

class FCMTokenManager {
  const FCMTokenManager._();

  static Future<void> getToken(FirebaseMessaging messaging) async {
    try {
      if (defaultTargetPlatform == TargetPlatform.iOS) {
        await _ensureApnsToken(messaging);
      }

      final token = await messaging.getToken();
      Log.debug('FCM Token: $token');
      UserSession.fcmToken = token ?? '';
    } catch (e) {
      Log.debug('Error getting FCM token: $e');
    }
  }

  static Future<void> revokeToken(FirebaseMessaging messaging) async {
    try {
      await messaging.deleteToken();
      UserSession.fcmToken = "";
      Log.debug('FCM token revoked');
    } catch (e) {
      Log.debug('Error revoking FCM token: $e');
    }
  }

  static Future<void> subscribeToClient(FirebaseMessaging messaging) async {
    try {
      await messaging.subscribeToTopic("all");
      await messaging.subscribeToTopic("client");
      Log.debug("Subscribed to client topics");
    } catch (e) {
      Log.debug('Error subscribing to client topics: $e');
    }
  }

  static Future<void> subscribeToProvider(FirebaseMessaging messaging) async {
    try {
      await messaging.subscribeToTopic("all");
      await messaging.subscribeToTopic("provider");
      Log.debug("Subscribed to provider topics");
    } catch (e) {
      Log.debug('Error subscribing to provider topics: $e');
    }
  }

  static Future<void> subscribeToAll(FirebaseMessaging messaging) async {
    try {
      await messaging.subscribeToTopic("all");
    } catch (e) {
      Log.debug('Error subscribing to topic "all": $e');
    }
  }

  static Future<void> _ensureApnsToken(FirebaseMessaging messaging) async {
    var apnsToken = await messaging.getAPNSToken();
    if (apnsToken == null) {
      Log.debug('APNS token is null, waiting 3 seconds...');
      await Future<void>.delayed(const Duration(seconds: 3));
      apnsToken = await messaging.getAPNSToken();
    }

    if (apnsToken == null) {
      Log.debug(
        'WARNING: APNS token is still null. If you are on an iOS Simulator, push notifications will NOT work and FCM token fetching will fail.',
      );
      return;
    }

    Log.debug('APNS Token: $apnsToken');
  }
}

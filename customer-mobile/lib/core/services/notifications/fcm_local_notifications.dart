import 'dart:convert';

import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

import '../../utils/log.dart';

class FCMLocalNotifications {
  const FCMLocalNotifications._();

  static FlutterLocalNotificationsPlugin? _notificationsPlugin;

  static const _androidChannel = AndroidNotificationChannel(
    'default_channel',
    'General Notifications',
    description: 'App notifications',
    importance: Importance.high,
    playSound: true,
  );

  static Future<void> initialize({
    required void Function(NotificationResponse response) onResponse,
  }) async {
    _notificationsPlugin = FlutterLocalNotificationsPlugin();

    await _notificationsPlugin
        ?.resolvePlatformSpecificImplementation<
          AndroidFlutterLocalNotificationsPlugin
        >()
        ?.createNotificationChannel(_androidChannel);

    const androidSettings = AndroidInitializationSettings(
      '@mipmap/ic_launcher',
    );
    const iosSettings = DarwinInitializationSettings(
      requestAlertPermission: true,
      requestBadgePermission: true,
      requestSoundPermission: true,
      defaultPresentSound: true,
    );

    await _notificationsPlugin?.initialize(
      settings: const InitializationSettings(
        android: androidSettings,
        iOS: iosSettings,
      ),
      onDidReceiveNotificationResponse: onResponse,
    );
  }

  static Future<void> show(RemoteMessage message) async {
    final notification = message.notification;
    final data = message.data;
    final title = notification?.title ?? data['title']?.toString();
    final body = notification?.body ?? data['message']?.toString();

    if (title == null && body == null) return;

    try {
      await _notificationsPlugin?.show(
        id: message.hashCode,
        title: title,
        body: body,
        notificationDetails: const NotificationDetails(
          android: AndroidNotificationDetails(
            'default_channel',
            'General Notifications',
            channelDescription: 'App notifications',
            importance: Importance.max,
            priority: Priority.high,
          ),
          iOS: DarwinNotificationDetails(),
        ),
        payload: jsonEncode(data),
      );
    } catch (e) {
      Log.error('Error showing notification: $e');
    }
  }
}

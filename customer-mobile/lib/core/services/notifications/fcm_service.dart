import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

import '../../../firebase_options.dart';
import '../../utils/log.dart';
import 'notification_badge.dart';
import 'fcm_local_notifications.dart';
import 'fcm_notification.dart';
import 'fcm_notification_navigation.dart';
import 'fcm_token_manager.dart';

/// نظام إدارة إشعارات Firebase
/// Firebase Messaging Management System
class FBMessaging {
  FBMessaging._();

  static final FirebaseMessaging _messaging = FirebaseMessaging.instance;
  static bool _isInitialized = false;

  // ==================== BACKGROUND HANDLERS ====================

  /// معالج الإشعارات في الخلفية
  @pragma('vm:entry-point')
  static Future<void> firebaseMessagingBackgroundHandler(
    RemoteMessage message,
  ) async {
    // Background handlers run in a separate isolate, so Firebase
    // must be re-initialized here using explicit options.
    if (Firebase.apps.isEmpty) {
      await Firebase.initializeApp(
        options: DefaultFirebaseOptions.currentPlatform,
      );
    }
    await _setNotificationPresentationOptions();
    Log.debug('Background message received: ${message.messageId}');
  }

  /// معالج النقر على الإشعارات
  @pragma('vm:entry-point')
  static Future<void> onBackgroundNotificationHandler(
    NotificationResponse response,
  ) async {
    if (response.payload != null) {
      try {
        final notification = FCMNotification.fromPayload(response.payload!);
        _handleNotificationOnClick(notification);
      } catch (e) {
        Log.debug('Error parsing notification payload: $e');
      }
    }
  }

  // ==================== INITIALIZATION ====================

  /// تهيئة نظام الإشعارات (Firebase.initializeApp يتعمل في الـ main قبلها)
  static Future<void> initialize() async {
    if (_isInitialized) return;

    try {
      // Guard: FirebaseBootstrap normally initializes the app first; a second
      // initializeApp would throw duplicate-app and silently abort FCM setup.
      if (Firebase.apps.isEmpty) {
        await Firebase.initializeApp(
          options: DefaultFirebaseOptions.currentPlatform,
        );
      }
      await _setupNotificationChannels();
      await _requestPermissions();
      await _configureMessagingHandlers();
      await FCMTokenManager.getToken(_messaging);
      await FCMTokenManager.subscribeToAll(_messaging);

      _isInitialized = true;
      Log.info('Firebase Messaging initialized successfully');
    } catch (e) {
      Log.error('Error initializing Firebase Messaging: $e');
    }
  }

  // ==================== NOTIFICATION SETUP ====================

  /// إعداد قنوات الإشعارات
  static Future<void> _setupNotificationChannels() async {
    await FCMLocalNotifications.initialize(
      onResponse: _handleNotificationResponse,
    );
  }

  static void _handleNotificationResponse(NotificationResponse response) {
    if (response.payload == null) return;

    try {
      final notification = FCMNotification.fromPayload(response.payload!);
      _handleNotificationOnClick(notification);
    } catch (e) {
      Log.error('Error handling notification response: $e');
    }
  }

  /// طلب أذونات الإشعارات
  static Future<void> _requestPermissions() async {
    await _messaging.requestPermission(
      alert: true,
      announcement: false,
      badge: true,
      carPlay: false,
      criticalAlert: false,
      provisional: false,
      sound: true,
    );
    await _setNotificationPresentationOptions();
  }

  /// إعداد خيارات عرض الإشعارات
  static Future<void> _setNotificationPresentationOptions() async {
    await _messaging.setForegroundNotificationPresentationOptions(
      alert: true,
      badge: true,
      sound: true,
    );
  }

  // ==================== MESSAGE HANDLERS ====================

  /// تكوين معالجات الرسائل
  static Future<void> _configureMessagingHandlers() async {
    // معالجة الرسالة الأولية عند تشغيل التطبيق
    final initialMessage = await _messaging.getInitialMessage();
    if (initialMessage != null) {
      try {
        FCMNotification notification = FCMNotification.fromMap(
          initialMessage.data,
        );
        _handleNotificationOnClick(notification);
      } catch (e) {
        Log.error('Error handling initial message: $e');
      }
    }

    // معالجة الرسائل في المقدمة
    FirebaseMessaging.onMessage.listen(_processMessageInForeground);

    // معالجة الرسائل عند فتح التطبيق من الإشعار
    FirebaseMessaging.onMessageOpenedApp.listen((message) {
      try {
        FCMNotification notification = FCMNotification.fromMap(message.data);
        _handleNotificationOnClick(notification);
      } catch (e) {
        Log.error('Error handling message opened app: $e');
      }
    });
  }

  /// معالجة الرسائل في المقدمة
  static Future<void> _processMessageInForeground(
    RemoteMessage message, {
    bool showNotification = true,
  }) async {
    Log.info('Message received in foreground: ${message.messageId}');
    Log.info('Message data: ${message.data}');

    // عرض الإشعار
    if (showNotification) {
      await FCMLocalNotifications.show(message);
    }

    NotificationBadge.increment();
  }

  /// إلغاء رمز FCM
  static Future<void> revokeToken() async {
    await FCMTokenManager.revokeToken(_messaging);
  }

  // ==================== TOPIC MANAGEMENT ====================

  /// الاشتراك في مواضيع العميل
  static Future<void> subscribeToClient() async {
    await FCMTokenManager.subscribeToClient(_messaging);
  }

  /// الاشتراك في مواضيع المزود
  static Future<void> subscribeToProvider() async {
    await FCMTokenManager.subscribeToProvider(_messaging);
  }

  // ==================== NOTIFICATION HANDLING ====================

  /// معالجة النقر على الإشعار
  static void _handleNotificationOnClick(FCMNotification notification) {
    FCMNotificationNavigation.open(notification);
  }
}

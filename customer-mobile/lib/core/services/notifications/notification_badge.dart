import 'package:flutter/foundation.dart';

/// App-wide unread notifications counter.
///
/// Incremented by [FBMessaging] when a push arrives in the foreground; the
/// notifications feature resets it when the list is opened.
class NotificationBadge {
  NotificationBadge._();

  static final ValueNotifier<int> unreadCount = ValueNotifier(0);

  static void increment() => unreadCount.value++;

  static void reset() => unreadCount.value = 0;
}

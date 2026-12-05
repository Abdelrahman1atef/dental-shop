import '../../router/app_router.dart';

import '../../utils/log.dart';
import 'fcm_notification.dart';

class FCMNotificationNavigation {
  const FCMNotificationNavigation._();

  static void open(FCMNotification notification) {
    Log.info('Notification clicked: ${notification.type}');
    Log.info('Notification related data: ${notification.relatedData}');

    final context = AppRouter.navigatorKey.currentContext;
    if (context == null) return;

    // switch (notification.type) {
    //   case "chat":
    //     _pushWithId(AppRoutes.chat, notification.relatedData);
    //     break;
    //   case "cart":
    //   case "order":
    //     if (notification.relatedData != null) {
    //       _pushWithId(AppRoutes.orderDetails, notification.relatedData);
    //     } else {
    //       AppRouter.router.push(AppRoutes.myOrders);
    //     }
    //     break;
    //   case "global":
    //   case "notification":
    //     AppRouter.router.push(AppRoutes.notifications);
    //     break;
    //   case "wallet":
    //   case "bank_transfer":
    //     AppRouter.router.push(AppRoutes.wallet);
    //     break;
    //   case "ad":
    //   case "offer":
    //     AppRouter.router.push(AppRoutes.eventsOffers);
    //     break;
    //   default:
    //     AppRouter.router.push(AppRoutes.notifications);
    // }
  }

  // Used by the routing template above once a project fills in its cases.
  // ignore: unused_element
  static void _pushWithId(String route, String? rawId) {
    if (rawId == null) return;
    final id = int.tryParse(rawId) ?? 0;
    AppRouter.router.push(route, extra: id);
  }
}

import 'package:bot_toast/bot_toast.dart';
import 'package:flutter/material.dart';
import 'package:flutter_smart_dialog/flutter_smart_dialog.dart';

import 'package:go_router/go_router.dart';
import '../../src/features/auth/routes/auth_router.dart';
import '../../src/features/intro/router/intro_router.dart';
import '../../src/features/intro/router/intro_routes.dart';
import '../../src/shared/views/home_placeholder_view.dart';
import '../common/widgets/feedback/navigation_error_page.dart';

class AppRouter {
  static final GlobalKey<NavigatorState> navigatorKey =
      GlobalKey<NavigatorState>();

  static final GoRouter router = GoRouter(
    navigatorKey: navigatorKey,
    initialLocation: IntroRoutes.splash,
    debugLogDiagnostics: true,
    observers: [BotToastNavigatorObserver(), FlutterSmartDialog.observer],
    routes: [
      ...AuthRouter.routes,
      ...IntroRouter.routes,
      // Placeholder home — replaced by the real layout/home feature in each
      // project built on this base.
      GoRoute(
        path: HomePlaceholderView.route,
        builder: (context, state) => const HomePlaceholderView(),
      ),
    ],
    errorPageBuilder: (context, state) {
      return MaterialPage(
        key: state.pageKey,
        child: NavigationErrorPage(uri: state.uri.toString()),
      );
    },
  );
}

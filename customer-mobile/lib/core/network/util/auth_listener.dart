import '../../router/route_names.dart';
import '../../session/user_session.dart';
import '../../router/app_router.dart';
import '../../locator/service_locator.dart';
import '../interceptors/auth_interceptor.dart';

/// Sets up a listener for unauthorized (401) events from the AuthInterceptor.
/// This should be called in the `main` function or the root widget's `initState`.
void setupAuthListener() {
  sl<AuthInterceptor>().onUnauthorized.listen((_) async {
    // Clear user session
    await UserSession.logout();

    // Navigate to login screen
    AppRouter.router.go(RouteNames.login, extra: false);
  });
}

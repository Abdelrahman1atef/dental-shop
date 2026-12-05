/// Shared destination paths that core services need to navigate to
/// (401 handling, auth gates, splash). Features register their routes
/// against these constants so core never imports a feature.
class RouteNames {
  RouteNames._();

  static const String splash = '/splash';
  static const String login = '/login';
  static const String home = '/home';
}

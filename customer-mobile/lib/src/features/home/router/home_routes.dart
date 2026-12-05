import '../../../../core/router/route_names.dart';

/// Home paths — aliases the shared [RouteNames] constants so core services
/// (401 handling, splash decisions) and this feature stay in sync.
abstract class HomeRoutes {
  HomeRoutes._();

  static const String home = RouteNames.home;
}

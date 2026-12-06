import '../../../../core/router/route_names.dart';

class AuthRoutes {
  AuthRoutes._();

  /// Shared with core (401 handling, auth gates) via [RouteNames].
  static const String login = RouteNames.login;
  static const String register = '/register';
  static const String identitySettings = '/account/identity';
  @Deprecated(
    'Retired from the effective Firebase customer authentication router.',
  )
  static const String otp = '/otp';
}

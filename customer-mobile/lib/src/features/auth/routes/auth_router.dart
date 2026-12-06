import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/locator/service_locator.dart';
import '../../../../core/session/user_session.dart';
import '../cubit/firebase_customer_auth_cubit.dart';
import '../presentation/views/firebase_customer_auth_view.dart';
import '../presentation/views/firebase_customer_identity_settings_view.dart';
import 'auth_routes.dart';

class AuthRouter {
  AuthRouter._();

  static final List<RouteBase> routes = [
    GoRoute(
      path: AuthRoutes.login,
      builder: (context, state) => BlocProvider(
        create: (_) => sl<FirebaseCustomerAuthCubit>()..restore(),
        child: const FirebaseCustomerAuthView(),
      ),
    ),
    GoRoute(
      path: AuthRoutes.register,
      builder: (context, state) => BlocProvider(
        create: (_) => sl<FirebaseCustomerAuthCubit>()..restore(),
        child: const FirebaseCustomerAuthView(registerMode: true),
      ),
    ),
    GoRoute(
      path: AuthRoutes.identitySettings,
      builder: (context, state) => BlocProvider(
        create: (_) => sl<FirebaseCustomerAuthCubit>()..restore(),
        child: UserSession.isAuthenticated
            ? const FirebaseCustomerIdentitySettingsView()
            : const FirebaseCustomerAuthView(),
      ),
    ),
  ];
}

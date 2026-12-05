import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/locator/service_locator.dart';
import '../cubit/auth_cubit.dart';
import '../presentation/views/login_view.dart';
import '../presentation/views/otp_view.dart';
import '../presentation/views/register_view.dart';
import 'auth_routes.dart';

class AuthRouter {
  AuthRouter._();

  static final List<RouteBase> routes = [
    GoRoute(
      path: AuthRoutes.login,
      builder: (context, state) => BlocProvider(
        create: (_) => sl<AuthCubit>(),
        child: const LoginView(),
      ),
    ),
    GoRoute(
      path: AuthRoutes.register,
      builder: (context, state) => BlocProvider(
        create: (_) => sl<AuthCubit>(),
        child: const RegisterView(),
      ),
    ),
    GoRoute(
      path: AuthRoutes.otp,
      builder: (context, state) {
        final phone = state.extra is String ? state.extra as String : '';
        return BlocProvider(
          create: (_) => sl<AuthCubit>()
            ..phone = phone
            ..startCountdown(),
          child: OtpView(phone: phone),
        );
      },
    ),
  ];
}

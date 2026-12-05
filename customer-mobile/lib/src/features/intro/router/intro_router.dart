import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/locator/service_locator.dart';
import '../cubit/intro_cubit.dart';
import '../presentation/views/language_view.dart';
import '../presentation/views/onboarding_view.dart';
import '../presentation/views/splash_view.dart';
import 'intro_routes.dart';

class IntroRouter {
  IntroRouter._();

  static final List<RouteBase> routes = [
    GoRoute(
      path: IntroRoutes.splash,
      builder: (context, state) => BlocProvider(
        create: (_) => sl<IntroCubit>()..decideStartDestination(),
        child: const SplashView(),
      ),
    ),
    GoRoute(
      path: IntroRoutes.language,
      builder: (context, state) => BlocProvider(
        create: (_) => sl<IntroCubit>(),
        child: const LanguageView(),
      ),
    ),
    GoRoute(
      path: IntroRoutes.onboarding,
      builder: (context, state) => BlocProvider(
        create: (_) => sl<IntroCubit>(),
        child: const OnboardingView(),
      ),
    ),
  ];
}

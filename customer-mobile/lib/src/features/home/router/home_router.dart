import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../../core/locator/service_locator.dart';
import '../cubit/home_cubit.dart';
import '../presentation/views/home_view.dart';
import 'home_routes.dart';

class HomeRouter {
  HomeRouter._();

  static final List<GoRoute> routes = [
    GoRoute(
      path: HomeRoutes.home,
      builder: (context, state) => BlocProvider(
        create: (_) => sl<HomeCubit>()..getHomeData(),
        child: const HomeView(),
      ),
    ),
  ];
}

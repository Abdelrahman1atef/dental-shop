import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../cubit/intro_cubit.dart';
import '../../cubit/intro_states.dart';

/// Listens for the splash decision and navigates to the resolved route.
class SplashNavigationSection extends StatelessWidget {
  final Widget child;

  const SplashNavigationSection({super.key, required this.child});

  @override
  Widget build(BuildContext context) {
    return BlocListener<IntroCubit, IntroStates>(
      listenWhen: (previous, current) => current is SplashNavigate,
      listener: (context, state) {
        context.go((state as SplashNavigate).route);
      },
      child: child,
    );
  }
}

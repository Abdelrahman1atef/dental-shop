import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../cubit/intro_cubit.dart';
import '../../cubit/intro_states.dart';
import '../../router/intro_routes.dart';
import '../widgets/language_options_widget.dart';

/// Bridges language choice to [IntroCubit] and moves on to onboarding.
class LanguageSelectionSection extends StatelessWidget {
  const LanguageSelectionSection({super.key});

  Future<void> _selectLanguage(BuildContext context, String code) async {
    await context.read<IntroCubit>().selectLanguage(code);
    if (!context.mounted) return;
    await context.setLocale(Locale(code));
  }

  void _continue(BuildContext context) {
    context.go(IntroRoutes.onboarding);
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<IntroCubit, IntroStates>(
      buildWhen: (previous, current) =>
          previous.selectedLanguageCode != current.selectedLanguageCode,
      builder: (context, state) {
        return LanguageOptionsWidget(
          selectedLanguageCode: state.selectedLanguageCode,
          onLanguageTap: (code) => _selectLanguage(context, code),
          onContinue: () => _continue(context),
        );
      },
    );
  }
}

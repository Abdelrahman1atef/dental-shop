import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../cubit/intro_cubit.dart';
import '../../cubit/intro_states.dart';
import '../widgets/language_bottom_sheet.dart';

/// Connects the pure language sheet to the route-provided intro Cubit.
class LanguageBottomSheetSection extends StatelessWidget {
  const LanguageBottomSheetSection({super.key, this.onLanguageSelected});

  final VoidCallback? onLanguageSelected;

  static Future<void> show(
    BuildContext context, {
    VoidCallback? onLanguageSelected,
  }) {
    return showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useRootNavigator: false,
      builder: (_) => LanguageBottomSheetSection(
        onLanguageSelected: onLanguageSelected,
      ),
    );
  }

  Future<void> _select(BuildContext context, String code) async {
    await context.read<IntroCubit>().selectLanguage(code);
    if (!context.mounted) return;
    await context.setLocale(Locale(code));
    if (!context.mounted) return;
    Navigator.of(context).pop();
    onLanguageSelected?.call();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<IntroCubit, IntroStates>(
      buildWhen: (previous, current) =>
          previous.selectedLanguageCode != current.selectedLanguageCode,
      builder: (context, state) => LanguageBottomSheet(
        selectedLanguageCode: state.selectedLanguageCode,
        onLanguageSelected: (code) => _select(context, code),
      ),
    );
  }
}

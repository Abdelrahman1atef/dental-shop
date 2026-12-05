import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../../core/services/alerts.dart';
import '../../cubit/auth_cubit.dart';
import '../../cubit/auth_states.dart';
import '../widgets/otp_resend_widget.dart';

/// Bridges the resend countdown + resend action to its widget.
class OtpResendSection extends StatelessWidget {
  const OtpResendSection({super.key});

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<AuthCubit, AuthStates>(
      listenWhen: (previous, current) => current is ResendOtpError,
      listener: (context, state) {
        if (state is ResendOtpError) {
          Alerts.snack(text: state.message, state: SnackState.failed);
        }
      },
      buildWhen: (previous, current) =>
          current is OtpCountdownTick ||
          current is ResendOtpLoading ||
          current is ResendOtpSuccess ||
          current is ResendOtpError,
      builder: (context, state) {
        final secondsLeft = state is OtpCountdownTick ? state.secondsLeft : 0;
        return OtpResendWidget(
          secondsLeft: secondsLeft,
          isLoading: state is ResendOtpLoading,
          onResend: () => context.read<AuthCubit>().resendOtp(),
        );
      },
    );
  }
}

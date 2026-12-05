import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../../../core/router/route_names.dart';
import '../../../../../core/services/alerts.dart';
import '../../cubit/auth_cubit.dart';
import '../../cubit/auth_states.dart';
import '../widgets/otp_form_widget.dart';

/// Bridges [AuthCubit]'s verify-OTP flow to the OTP input UI.
class OtpFormSection extends StatefulWidget {
  const OtpFormSection({super.key});

  @override
  State<OtpFormSection> createState() => _OtpFormSectionState();
}

class _OtpFormSectionState extends State<OtpFormSection> {
  final TextEditingController _otpController = TextEditingController();

  @override
  void dispose() {
    _otpController.dispose();
    super.dispose();
  }

  void _submit() {
    final otp = _otpController.text.trim();
    if (otp.length < OtpFormWidget.otpLength) return;
    context.read<AuthCubit>().verifyOtp(otp);
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<AuthCubit, AuthStates>(
      listenWhen: (previous, current) =>
          current is VerifyOtpSuccess || current is VerifyOtpError,
      listener: (context, state) {
        if (state is VerifyOtpSuccess) {
          context.go(RouteNames.home);
        } else if (state is VerifyOtpError) {
          Alerts.snack(text: state.message, state: SnackState.failed);
        }
      },
      buildWhen: (previous, current) =>
          current is VerifyOtpLoading ||
          current is VerifyOtpSuccess ||
          current is VerifyOtpError,
      builder: (context, state) {
        return OtpFormWidget(
          otpController: _otpController,
          isLoading: state is VerifyOtpLoading,
          onCompleted: (_) => _submit(),
          onSubmit: _submit,
        );
      },
    );
  }
}

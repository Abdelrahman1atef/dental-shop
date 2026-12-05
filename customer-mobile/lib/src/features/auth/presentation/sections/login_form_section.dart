import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../../../core/services/alerts.dart';
import '../../cubit/auth_cubit.dart';
import '../../cubit/auth_states.dart';
import '../../routes/auth_routes.dart';
import '../widgets/login_form_widget.dart';

/// Bridges [AuthCubit]'s send-OTP flow to the login form UI.
class LoginFormSection extends StatefulWidget {
  const LoginFormSection({super.key});

  @override
  State<LoginFormSection> createState() => _LoginFormSectionState();
}

class _LoginFormSectionState extends State<LoginFormSection> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();
  final TextEditingController _phoneController = TextEditingController();

  @override
  void dispose() {
    _phoneController.dispose();
    super.dispose();
  }

  void _submit() {
    if (_formKey.currentState?.validate() != true) return;
    context.read<AuthCubit>().sendOtp(_phoneController.text.trim());
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<AuthCubit, AuthStates>(
      listenWhen: (previous, current) =>
          current is SendOtpSuccess || current is SendOtpError,
      listener: (context, state) {
        if (state is SendOtpSuccess) {
          context.push(AuthRoutes.otp, extra: state.phone);
        } else if (state is SendOtpError) {
          Alerts.snack(text: state.message, state: SnackState.failed);
        }
      },
      buildWhen: (previous, current) =>
          current is SendOtpLoading ||
          current is SendOtpSuccess ||
          current is SendOtpError,
      builder: (context, state) {
        return LoginFormWidget(
          formKey: _formKey,
          phoneController: _phoneController,
          isLoading: state is SendOtpLoading,
          onSubmit: _submit,
          onRegisterTap: () => context.push(AuthRoutes.register),
        );
      },
    );
  }
}

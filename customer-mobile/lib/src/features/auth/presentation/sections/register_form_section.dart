import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../../../core/services/alerts.dart';
import '../../cubit/auth_cubit.dart';
import '../../cubit/auth_states.dart';
import '../../routes/auth_routes.dart';
import '../widgets/register_form_widget.dart';

/// Bridges [AuthCubit]'s register flow to the register form UI.
class RegisterFormSection extends StatefulWidget {
  const RegisterFormSection({super.key});

  @override
  State<RegisterFormSection> createState() => _RegisterFormSectionState();
}

class _RegisterFormSectionState extends State<RegisterFormSection> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();
  final TextEditingController _nameController = TextEditingController();
  final TextEditingController _phoneController = TextEditingController();

  @override
  void dispose() {
    _nameController.dispose();
    _phoneController.dispose();
    super.dispose();
  }

  void _submit() {
    if (_formKey.currentState?.validate() != true) return;
    context.read<AuthCubit>().register(
      name: _nameController.text.trim(),
      phoneNumber: _phoneController.text.trim(),
    );
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<AuthCubit, AuthStates>(
      listenWhen: (previous, current) =>
          current is RegisterSuccess || current is RegisterError,
      listener: (context, state) {
        if (state is RegisterSuccess) {
          context.push(AuthRoutes.otp, extra: state.phone);
        } else if (state is RegisterError) {
          Alerts.snack(text: state.message, state: SnackState.failed);
        }
      },
      buildWhen: (previous, current) =>
          current is RegisterLoading ||
          current is RegisterSuccess ||
          current is RegisterError,
      builder: (context, state) {
        return RegisterFormWidget(
          formKey: _formKey,
          nameController: _nameController,
          phoneController: _phoneController,
          isLoading: state is RegisterLoading,
          onSubmit: _submit,
          onLoginTap: () => context.pop(),
        );
      },
    );
  }
}

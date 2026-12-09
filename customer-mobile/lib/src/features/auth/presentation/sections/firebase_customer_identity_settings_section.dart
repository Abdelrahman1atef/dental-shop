import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../../core/session/user_session.dart';
import '../../cubit/firebase_customer_auth_cubit.dart';

class FirebaseCustomerIdentitySettingsSection extends StatefulWidget {
  const FirebaseCustomerIdentitySettingsSection({super.key});

  @override
  State<FirebaseCustomerIdentitySettingsSection> createState() =>
      _FirebaseCustomerIdentitySettingsSectionState();
}

class _FirebaseCustomerIdentitySettingsSectionState
    extends State<FirebaseCustomerIdentitySettingsSection> {
  final _mobile = TextEditingController();
  final _email = TextEditingController();
  final _currentPassword = TextEditingController();
  final _newPassword = TextEditingController();

  bool get _arabic => context.locale.languageCode == 'ar';
  String tr(String en, String ar) => _arabic ? ar : en;

  @override
  void initState() {
    super.initState();
    _mobile.text = UserSession.userModel?.mobile ?? '';
    _email.text = UserSession.userModel?.email ?? '';
  }

  @override
  void dispose() {
    _mobile.dispose();
    _email.dispose();
    _currentPassword.dispose();
    _newPassword.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocListener<FirebaseCustomerAuthCubit, CustomerAuthState>(
      listener: (context, state) {
        if (state.status == CustomerAuthStatus.authenticated &&
            state.customer != null) {
          setState(() {
            _mobile.text = state.customer!.mobile ?? '';
            _email.text = state.customer!.email ?? '';
          });
        }
      },
      child: Scaffold(
        appBar: AppBar(title: Text(tr('Customer identity', 'هوية العميل'))),
        body: SafeArea(
          child: ListView(
            padding: const EdgeInsets.all(24),
            children: [
              Text(
                tr(
                  'Email: ${UserSession.userModel?.email ?? ''}',
                  'البريد الإلكتروني: ${UserSession.userModel?.email ?? ''}',
                ),
              ),
              const SizedBox(height: 16),
              TextField(
                controller: _currentPassword,
                obscureText: true,
                decoration: InputDecoration(
                  labelText: tr(
                    'Current password (if using email/password)',
                    'كلمة المرور الحالية (لحساب البريد وكلمة المرور)',
                  ),
                ),
              ),
              TextField(
                controller: _newPassword,
                obscureText: true,
                decoration: InputDecoration(
                  labelText: tr(
                    'New password (12 characters minimum)',
                    'كلمة مرور جديدة (12 حرفًا على الأقل)',
                  ),
                ),
              ),
              FilledButton.tonal(
                onPressed: _busy
                    ? null
                    : () => context
                          .read<FirebaseCustomerAuthCubit>()
                          .linkGoogleProvider(_currentPassword.text),
                child: Text(tr('Link Google provider', 'ربط حساب Google')),
              ),
              FilledButton.tonal(
                onPressed: _busy
                    ? null
                    : () => context
                          .read<FirebaseCustomerAuthCubit>()
                          .linkPasswordProvider(_newPassword.text),
                child: Text(
                  tr(
                    'Add email/password sign-in',
                    'إضافة تسجيل الدخول بالبريد وكلمة المرور',
                  ),
                ),
              ),
              const Divider(height: 32),
              TextField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                decoration: InputDecoration(
                  labelText: tr('New email', 'البريد الإلكتروني الجديد'),
                ),
              ),
              FilledButton.tonal(
                onPressed: _busy
                    ? null
                    : () => context
                          .read<FirebaseCustomerAuthCubit>()
                          .requestEmailChange(
                            _email.text,
                            _currentPassword.text,
                          ),
                child: Text(
                  tr(
                    'Send verified email-change link',
                    'إرسال رابط تغيير البريد',
                  ),
                ),
              ),
              OutlinedButton(
                onPressed: _busy
                    ? null
                    : () => context
                          .read<FirebaseCustomerAuthCubit>()
                          .syncVerifiedEmailChange(_currentPassword.text),
                child: Text(
                  tr('I verified the new email', 'تحققت من البريد الجديد'),
                ),
              ),
              const Divider(height: 32),
              TextField(
                controller: _mobile,
                keyboardType: TextInputType.phone,
                decoration: InputDecoration(
                  labelText: tr('Egyptian mobile', 'رقم الهاتف المصري'),
                ),
              ),
              FilledButton(
                onPressed: _busy
                    ? null
                    : () => context
                          .read<FirebaseCustomerAuthCubit>()
                          .updateMobile(_mobile.text, _currentPassword.text),
                child: Text(
                  tr(
                    'Update mobile after reauthentication',
                    'تحديث الهاتف بعد إعادة المصادقة',
                  ),
                ),
              ),
              BlocBuilder<FirebaseCustomerAuthCubit, CustomerAuthState>(
                builder: (context, state) => Column(
                  children: [
                    if (state.status == CustomerAuthStatus.busy)
                      const CircularProgressIndicator(),
                    if (state.message != null)
                      Padding(
                        padding: const EdgeInsets.only(top: 16),
                        child: Text(
                          state.status == CustomerAuthStatus.authenticated
                              ? tr('Identity updated.', 'تم تحديث الهوية.')
                              : tr(
                                  'The identity operation could not be completed.',
                                  'تعذر إكمال عملية الهوية.',
                                ),
                          textAlign: TextAlign.center,
                        ),
                      ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  bool get _busy => context.select<FirebaseCustomerAuthCubit, bool>(
    (cubit) => cubit.state.status == CustomerAuthStatus.busy,
  );
}

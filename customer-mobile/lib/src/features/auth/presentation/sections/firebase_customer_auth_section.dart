import 'package:easy_localization/easy_localization.dart';
import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../../../../../core/theme/app_spacing.dart';
import '../../cubit/firebase_customer_auth_cubit.dart';

class FirebaseCustomerAuthSection extends StatefulWidget {
  const FirebaseCustomerAuthSection({super.key, this.registerMode = false});
  final bool registerMode;

  @override
  State<FirebaseCustomerAuthSection> createState() =>
      _FirebaseCustomerAuthSectionState();
}

class _FirebaseCustomerAuthSectionState extends State<FirebaseCustomerAuthSection> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _mobile = TextEditingController();
  final _name = TextEditingController();
  late bool _register = widget.registerMode;
  bool _profileRequired = false;
  String get _locale => context.locale.languageCode == 'ar' ? 'ar' : 'en';
  String tr(String en, String ar) => _locale == 'ar' ? ar : en;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    _mobile.dispose();
    _name.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocListener<FirebaseCustomerAuthCubit, CustomerAuthState>(
      listener: (context, state) {
        if (state.status == CustomerAuthStatus.profileRequired) {
          setState(() => _profileRequired = true);
        }
        if (state.status == CustomerAuthStatus.authenticated) {
          context.go('/home');
        }
      },
      child: Scaffold(
        body: SafeArea(
          child: ListView(
            padding: const EdgeInsets.symmetric(
              horizontal: AppSizes.s24,
              vertical: AppSizes.s32,
            ),
            children: [
              Text(
                tr('Dental Shop Egypt', 'متجر مستلزمات الأسنان'),
                style: Theme.of(context).textTheme.headlineMedium,
              ),
              const SizedBox(height: AppSizes.s24),
              BlocBuilder<FirebaseCustomerAuthCubit, CustomerAuthState>(
                builder: (context, state) {
                  if (state.status == CustomerAuthStatus.initializing) {
                    return const Center(child: CircularProgressIndicator());
                  }
                  if (state.status == CustomerAuthStatus.verificationRequired) {
                    return Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          tr(
                            'Verify your email using the Firebase message, then return here.',
                            'تحقق من بريدك من خلال رسالة Firebase ثم عد إلى هنا.',
                          ),
                        ),
                        const SizedBox(height: AppSizes.s16),
                        FilledButton(
                          onPressed: () => context
                              .read<FirebaseCustomerAuthCubit>()
                              .refreshVerification(),
                          child: Text(
                            tr('I verified my email', 'تحققت من البريد'),
                          ),
                        ),
                        TextButton(
                          onPressed: () => context
                              .read<FirebaseCustomerAuthCubit>()
                              .resendVerification(),
                          child: Text(
                            tr(
                              'Resend verification link',
                              'إعادة إرسال رابط التحقق',
                            ),
                          ),
                        ),
                      ],
                    );
                  }
                  if (state.status == CustomerAuthStatus.identitySyncRequired) {
                    return Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          tr(
                            'Your verified Firebase email changed. Reauthenticate with the same account to synchronize your customer identity.',
                            'تم تغيير البريد الموثق في Firebase. أعد المصادقة بالحساب نفسه لمزامنة هوية العميل.',
                          ),
                        ),
                        const SizedBox(height: AppSizes.s16),
                        TextField(
                          controller: _password,
                          obscureText: true,
                          decoration: InputDecoration(
                            labelText: tr(
                              'Current password (Google users can leave this blank)',
                              'كلمة المرور الحالية (يمكن لمستخدمي Google تركها فارغة)',
                            ),
                          ),
                        ),
                        FilledButton(
                          onPressed: state.status == CustomerAuthStatus.busy
                              ? null
                              : () => context
                                    .read<FirebaseCustomerAuthCubit>()
                                    .syncVerifiedEmailChange(_password.text),
                          child: Text(
                            tr(
                              'Reauthenticate and synchronize',
                              'أعد المصادقة والمزامنة',
                            ),
                          ),
                        ),
                      ],
                    );
                  }
                  final profile =
                      _profileRequired ||
                      state.status == CustomerAuthStatus.profileRequired;
                  return Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      if (!profile) ...[
                        Row(
                          children: [
                            TextButton(
                              onPressed: () =>
                                  setState(() => _register = false),
                              child: Text(tr('Sign in', 'تسجيل الدخول')),
                            ),
                            TextButton(
                              onPressed: () => setState(() => _register = true),
                              child: Text(tr('Create account', 'إنشاء حساب')),
                            ),
                          ],
                        ),
                        TextField(
                          controller: _email,
                          keyboardType: TextInputType.emailAddress,
                          autofillHints: const [AutofillHints.email],
                          decoration: InputDecoration(
                            labelText: tr('Email', 'البريد الإلكتروني'),
                          ),
                        ),
                        TextField(
                          controller: _password,
                          obscureText: true,
                          autofillHints: [
                            _register
                                ? AutofillHints.newPassword
                                : AutofillHints.password,
                          ],
                          decoration: InputDecoration(
                            labelText: tr(
                              'Password (12 characters minimum)',
                              'كلمة المرور (12 حرفًا على الأقل)',
                            ),
                          ),
                        ),
                        const SizedBox(height: AppSizes.s16),
                        FilledButton(
                          onPressed: state.status == CustomerAuthStatus.busy
                              ? null
                              : () => _register
                                    ? context
                                          .read<FirebaseCustomerAuthCubit>()
                                          .register(_email.text, _password.text)
                                    : context
                                          .read<FirebaseCustomerAuthCubit>()
                                          .signIn(_email.text, _password.text),
                          child: Text(tr('Continue', 'متابعة')),
                        ),
                        OutlinedButton(
                          onPressed: state.status == CustomerAuthStatus.busy
                              ? null
                              : () => context
                                    .read<FirebaseCustomerAuthCubit>()
                                    .signInWithGoogle(),
                          child: Text(
                            tr(
                              'Continue with Google',
                              'المتابعة باستخدام Google',
                            ),
                          ),
                        ),
                        TextButton(
                          onPressed: _email.text.isEmpty
                              ? null
                              : () => context
                                    .read<FirebaseCustomerAuthCubit>()
                                    .resetPassword(_email.text),
                          child: Text(
                            tr(
                              'Send password reset link',
                              'إرسال رابط استعادة كلمة المرور',
                            ),
                          ),
                        ),
                      ] else ...[
                        Text(
                          tr(
                            'Complete your customer profile',
                            'أكمل ملف العميل',
                          ),
                        ),
                        TextField(
                          controller: _mobile,
                          keyboardType: TextInputType.phone,
                          decoration: InputDecoration(
                            labelText: tr(
                              'Egyptian mobile',
                              'رقم الهاتف المصري',
                            ),
                          ),
                        ),
                        TextField(
                          controller: _name,
                          decoration: InputDecoration(
                            labelText: tr('Name (optional)', 'الاسم (اختياري)'),
                          ),
                        ),
                        const SizedBox(height: AppSizes.s16),
                        FilledButton(
                          onPressed: state.status == CustomerAuthStatus.busy
                              ? null
                              : () => context
                                    .read<FirebaseCustomerAuthCubit>()
                                    .completeProfile(
                                      mobile: _mobile.text,
                                      displayName: _name.text,
                                      locale: _locale,
                                    ),
                          child: Text(
                            tr('Complete profile', 'إكمال الملف الشخصي'),
                          ),
                        ),
                      ],
                      if (state.status == CustomerAuthStatus.busy)
                        const Center(child: CircularProgressIndicator()),
                      if (state.message != null)
                        Padding(
                          padding: const EdgeInsets.only(top: AppSizes.s16),
                          child: Text(
                            state.message!,
                            textAlign: TextAlign.center,
                          ),
                        ),
                      if (state.status == CustomerAuthStatus.unavailable)
                        Text(
                          tr(
                            'Service temporarily unavailable. Try again later.',
                            'الخدمة غير متاحة مؤقتًا. حاول لاحقًا.',
                          ),
                        ),
                      if (state.status == CustomerAuthStatus.denied)
                        Text(
                          tr(
                            'This sign-in could not be accepted.',
                            'تعذر قبول تسجيل الدخول هذا.',
                          ),
                        ),
                    ],
                  );
                },
              ),
            ],
          ),
        ),
      ),
    );
  }
}

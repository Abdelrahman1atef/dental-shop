import 'dart:async';

import 'package:customer_mobile/core/error/failures.dart';
import 'package:customer_mobile/src/features/auth/cubit/firebase_customer_auth_cubit.dart';
import 'package:customer_mobile/src/features/auth/data/model/responses/user_model.dart';
import 'package:customer_mobile/src/features/auth/data/repo/customer_auth_operations.dart';
import 'package:customer_mobile/src/features/auth/data/repo/firebase_customer_auth_repository.dart';
import 'package:firebase_auth/firebase_auth.dart';
import 'package:flutter_test/flutter_test.dart';

const _customer = UserModel(
  id: '01J00000000000000000000000',
  email: 'synthetic@example.test',
  mobile: '+201012345678',
  locale: 'en',
  status: 'active',
  version: 1,
);

class _DeferredCustomerAuth implements CustomerAuthOperations {
  final profile = Completer<UserModel>();
  String? signInErrorCode;
  String? signInAuthErrorCode;

  @override
  Future<UserModel> completeProfile({
    required String mobile,
    String? displayName,
    required String locale,
  }) => profile.future;

  @override
  Future<UserModel> currentCustomer({
    int? expectedEpoch,
    String? expectedUid,
  }) async => _customer;
  @override
  Future<void> linkGoogleProvider({required String currentPassword}) async {}
  @override
  Future<void> linkPasswordProvider({required String password}) async {}
  @override
  Future<void> logout() async {}
  @override
  Future<void> refreshCurrentCustomer() async {}
  @override
  Future<void> register(String email, String password) async {}
  @override
  Future<void> requestEmailChange({
    required String newEmail,
    String? currentPassword,
  }) async {}
  @override
  Future<void> resendVerification() async {}
  @override
  Future<void> sendPasswordReset(String email) async {}
  @override
  Future<void> signIn(String email, String password) async {
    final authCode = signInAuthErrorCode;
    if (authCode != null) throw FirebaseAuthException(code: authCode);
    final code = signInErrorCode;
    if (code != null) {
      throw FirebaseCustomerApiException(
        ServerFailure(message: 'Synthetic failure', code: code),
      );
    }
  }

  @override
  Future<void> signInWithGoogle() async {}
  @override
  Future<UserModel> syncVerifiedEmailChange({String? currentPassword}) async =>
      _customer;
  @override
  Future<UserModel> updateMobile({
    required String mobile,
    String? currentPassword,
  }) async => _customer;
}

void main() {
  test(
    'late profile success after logout cannot restore authenticated Cubit state',
    () async {
      final repository = _DeferredCustomerAuth();
      final cubit = FirebaseCustomerAuthCubit(repository);
      final oldProfile = cubit.completeProfile(
        mobile: '+201012345678',
        locale: 'en',
      );
      expect(cubit.state.status, CustomerAuthStatus.busy);

      await cubit.logout();
      expect(cubit.state.status, CustomerAuthStatus.signedOut);
      repository.profile.complete(_customer);
      await oldProfile;

      expect(cubit.state.status, CustomerAuthStatus.signedOut);
      await cubit.close();
    },
  );

  test('late profile failure cannot overwrite a newer sign-in state', () async {
    final repository = _DeferredCustomerAuth();
    final cubit = FirebaseCustomerAuthCubit(repository);
    final oldProfile = cubit.completeProfile(
      mobile: '+201012345678',
      locale: 'en',
    );
    await cubit.signIn('synthetic@example.test', 'not-a-real-secret');
    expect(cubit.state.status, CustomerAuthStatus.authenticated);

    repository.profile.completeError(
      FirebaseCustomerApiException(
        ServerFailure(message: 'Synthetic stale response', code: 'FORBIDDEN'),
      ),
    );
    await oldProfile;

    expect(cubit.state.status, CustomerAuthStatus.authenticated);
    await cubit.close();
  });

  test(
    'identity sync requirement is a recoverable explicit auth state',
    () async {
      final repository = _DeferredCustomerAuth()
        ..signInErrorCode = 'IDENTITY_SYNC_REQUIRED';
      final cubit = FirebaseCustomerAuthCubit(repository);
      await cubit.signIn('synthetic@example.test', 'not-a-real-secret');

      expect(cubit.state.status, CustomerAuthStatus.identitySyncRequired);
      await cubit.close();
    },
  );

  test('transient Firebase network errors remain unavailable', () async {
    final repository = _DeferredCustomerAuth()
      ..signInAuthErrorCode = 'network-request-failed';
    final cubit = FirebaseCustomerAuthCubit(repository);
    await cubit.signIn('synthetic@example.test', 'not-a-real-secret');

    expect(cubit.state.status, CustomerAuthStatus.unavailable);
    await cubit.close();
  });
}

import 'package:firebase_auth/firebase_auth.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../../core/session/user_session.dart';
import '../data/repo/firebase_customer_auth_repository.dart';
import '../data/model/responses/user_model.dart';

enum CustomerAuthStatus {
  signedOut,
  busy,
  verificationRequired,
  profileRequired,
  authenticated,
  unavailable,
  denied,
}

class CustomerAuthState {
  const CustomerAuthState(this.status, {this.customer, this.message});
  final CustomerAuthStatus status;
  final UserModel? customer;
  final String? message;
}

class FirebaseCustomerAuthCubit extends Cubit<CustomerAuthState> {
  FirebaseCustomerAuthCubit(this._repository)
    : super(const CustomerAuthState(CustomerAuthStatus.signedOut));
  final FirebaseCustomerAuthRepository _repository;

  Future<void> restore() async {
    try {
      if (FirebaseAuth.instance.currentUser == null) return;
      await _run(_repository.refreshCurrentCustomer);
    } catch (_) {
      emit(
        const CustomerAuthState(
          CustomerAuthStatus.unavailable,
          message: 'Service is temporarily unavailable.',
        ),
      );
    }
  }

  Future<void> signIn(String email, String password) async =>
      _run(() => _repository.signIn(email, password));
  Future<void> register(String email, String password) async =>
      _run(() => _repository.register(email, password), verification: true);
  Future<void> signInWithGoogle() async => _run(_repository.signInWithGoogle);

  Future<void> linkGoogleProvider(String currentPassword) => _runProfileAction(
    () => _repository.linkGoogleProvider(currentPassword: currentPassword),
    successMessage: 'Google sign-in is linked to this customer account.',
  );

  Future<void> linkPasswordProvider(String newPassword) => _runProfileAction(
    () => _repository.linkPasswordProvider(password: newPassword),
    successMessage: 'Email/password sign-in is linked to this account.',
  );

  Future<void> requestEmailChange(
    String email,
    String currentPassword,
  ) => _runProfileAction(
    () => _repository.requestEmailChange(
      newEmail: email,
      currentPassword: currentPassword,
    ),
    successMessage:
        'Follow the Firebase verification link, then return to sync your email.',
  );

  Future<void> syncVerifiedEmailChange() => _runProfileAction(() async {
    await _repository.syncVerifiedEmailChange();
  }, successMessage: 'Verified email synchronized.');

  Future<void> updateMobile(String mobile, String currentPassword) =>
      _runProfileAction(() async {
        await _repository.updateMobile(
          mobile: mobile,
          currentPassword: currentPassword,
        );
      }, successMessage: 'Mobile number updated.');
  Future<void> completeProfile({
    required String mobile,
    String? displayName,
    required String locale,
  }) async {
    emit(const CustomerAuthState(CustomerAuthStatus.busy));
    try {
      final customer = await _repository.completeProfile(
        mobile: mobile,
        displayName: displayName,
        locale: locale,
      );
      emit(
        CustomerAuthState(CustomerAuthStatus.authenticated, customer: customer),
      );
    } on FirebaseCustomerApiException catch (error) {
      emit(CustomerAuthState(_classify(error), message: error.failure.message));
    } catch (_) {
      emit(
        const CustomerAuthState(
          CustomerAuthStatus.denied,
          message: 'Authentication could not be completed.',
        ),
      );
    }
  }

  Future<void> refreshVerification() async {
    final user = FirebaseAuth.instance.currentUser;
    if (user == null) return;
    await user.reload();
    final current = FirebaseAuth.instance.currentUser;
    if (current?.emailVerified != true) {
      emit(const CustomerAuthState(CustomerAuthStatus.verificationRequired));
      return;
    }
    await _run(_repository.refreshCurrentCustomer);
  }

  Future<void> resendVerification() async {
    try {
      await _repository.resendVerification();
    } catch (_) {
      /* Generic response. */
    }
    emit(
      const CustomerAuthState(
        CustomerAuthStatus.verificationRequired,
        message: 'If the identity can receive verification, a link was sent.',
      ),
    );
  }

  Future<void> resetPassword(String email) async {
    await _repository.sendPasswordReset(email);
    emit(
      const CustomerAuthState(
        CustomerAuthStatus.signedOut,
        message: 'If the account is eligible, a reset link was sent.',
      ),
    );
  }

  Future<void> logout() async {
    await _repository.logout();
    emit(const CustomerAuthState(CustomerAuthStatus.signedOut));
  }

  Future<void> _run(
    Future<void> Function() operation, {
    bool verification = false,
  }) async {
    emit(const CustomerAuthState(CustomerAuthStatus.busy));
    try {
      await operation();
      if (verification) {
        emit(const CustomerAuthState(CustomerAuthStatus.verificationRequired));
      } else {
        emit(
          CustomerAuthState(
            CustomerAuthStatus.authenticated,
            customer: _repositoryCustomer,
          ),
        );
      }
    } on FirebaseEmailVerificationRequired {
      emit(const CustomerAuthState(CustomerAuthStatus.verificationRequired));
    } on FirebaseCustomerApiException catch (error) {
      emit(CustomerAuthState(_classify(error), message: error.failure.message));
    } on FirebaseAuthException catch (error) {
      final conflictCodes = {
        'account-exists-with-different-credential',
        'credential-already-in-use',
        'email-already-in-use',
      };
      final message = conflictCodes.contains(error.code)
          ? 'If this account uses another sign-in method, sign in with that method and link providers from customer identity settings.'
          : 'Authentication could not be completed.';
      emit(CustomerAuthState(CustomerAuthStatus.denied, message: message));
    } catch (_) {
      emit(
        const CustomerAuthState(
          CustomerAuthStatus.unavailable,
          message: 'Service is temporarily unavailable.',
        ),
      );
    }
  }

  Future<void> _runProfileAction(
    Future<void> Function() operation, {
    required String successMessage,
  }) async {
    emit(const CustomerAuthState(CustomerAuthStatus.busy));
    try {
      await operation();
      emit(
        CustomerAuthState(
          CustomerAuthStatus.authenticated,
          customer: _repositoryCustomer,
          message: successMessage,
        ),
      );
    } on FirebaseCustomerApiException catch (error) {
      emit(CustomerAuthState(_classify(error), message: error.failure.message));
    } on FirebaseAuthException {
      emit(
        const CustomerAuthState(
          CustomerAuthStatus.denied,
          message: 'Authentication could not be completed.',
        ),
      );
    } catch (_) {
      emit(
        const CustomerAuthState(
          CustomerAuthStatus.denied,
          message: 'Authentication could not be completed.',
        ),
      );
    }
  }

  UserModel? get _repositoryCustomer => UserSession.userModel;

  CustomerAuthStatus _classify(FirebaseCustomerApiException error) {
    if (error.failure.code == 'PROFILE_REQUIRED') {
      return CustomerAuthStatus.profileRequired;
    }
    if (error.failure.code == 'SERVICE_UNAVAILABLE') {
      return CustomerAuthStatus.unavailable;
    }
    if (error.failure.code == 'IDENTITY_CONFLICT' ||
        error.failure.code == 'FORBIDDEN') {
      return CustomerAuthStatus.denied;
    }
    return CustomerAuthStatus.signedOut;
  }
}

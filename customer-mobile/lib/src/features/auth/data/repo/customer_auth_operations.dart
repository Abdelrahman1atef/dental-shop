import '../model/responses/user_model.dart';

/// The customer auth Cubit depends only on its existing repository boundary.
abstract interface class CustomerAuthOperations {
  Future<void> signIn(String email, String password);
  Future<void> register(String email, String password);
  Future<void> signInWithGoogle();
  Future<void> linkGoogleProvider({required String currentPassword});
  Future<void> linkPasswordProvider({required String password});
  Future<void> requestEmailChange({
    required String newEmail,
    String? currentPassword,
  });
  Future<UserModel> syncVerifiedEmailChange({String? currentPassword});
  Future<UserModel> updateMobile({
    required String mobile,
    String? currentPassword,
  });
  Future<UserModel> completeProfile({
    required String mobile,
    String? displayName,
    required String locale,
  });
  Future<UserModel> currentCustomer({int? expectedEpoch, String? expectedUid});
  Future<void> refreshCurrentCustomer();
  Future<void> resendVerification();
  Future<void> sendPasswordReset(String email);
  Future<void> logout();
}

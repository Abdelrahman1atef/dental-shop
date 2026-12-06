import 'package:firebase_auth/firebase_auth.dart';
import 'package:google_sign_in/google_sign_in.dart';
import 'dart:math';

import '../../../../../core/error/failures.dart';
import '../../../../../core/network/interfaces/api_consumer.dart';
import '../../../../../core/session/user_session.dart';
import '../model/responses/user_model.dart';

/// Customer identity operations backed by Firebase and the existing Laravel API.
class FirebaseCustomerAuthRepository {
  FirebaseCustomerAuthRepository({required ApiConsumer api}) : _api = api;
  final ApiConsumer _api;
  final GoogleSignIn _google = GoogleSignIn.instance;
  bool _googleInitialized = false;

  FirebaseAuth get _auth => FirebaseAuth.instance;

  Future<void> signIn(String email, String password) async {
    await _auth.signInWithEmailAndPassword(
      email: email.trim(),
      password: password,
    );
    await _continueIdentity();
  }

  Future<void> register(String email, String password) async {
    if (password.length < 12) {
      throw const FormatException('Password must have at least 12 characters.');
    }
    final credential = await _auth.createUserWithEmailAndPassword(
      email: email.trim(),
      password: password,
    );
    await credential.user!.sendEmailVerification();
  }

  Future<void> signInWithGoogle() async {
    if (!_googleInitialized) {
      await _google.initialize();
      _googleInitialized = true;
    }
    final credential = await _freshGoogleCredential();
    await _auth.signInWithCredential(credential);
    await _continueIdentity();
  }

  Future<void> linkGoogleProvider({required String currentPassword}) async {
    final user = _auth.currentUser;
    if (user == null) throw const FormatException('Sign in is required.');
    if (user.providerData.any((item) => item.providerId == 'google.com')) {
      return;
    }
    final email = user.email;
    if (email == null || currentPassword.isEmpty) {
      throw const FormatException('Fresh account authentication is required.');
    }
    final uid = user.uid;
    await user.reauthenticateWithCredential(
      EmailAuthProvider.credential(email: email, password: currentPassword),
    );
    final googleCredential = await _freshGoogleCredential();
    final linked = await user.linkWithCredential(googleCredential);
    if (linked.user?.uid != uid || _auth.currentUser?.uid != uid) {
      await logout();
      throw const FormatException('The provider identity could not be linked.');
    }
    await currentCustomer();
  }

  Future<void> linkPasswordProvider({required String password}) async {
    if (password.length < 12) {
      throw const FormatException('Password must have at least 12 characters.');
    }
    final user = _auth.currentUser;
    final email = user?.email;
    if (user == null || email == null) {
      throw const FormatException('A verified customer identity is required.');
    }
    if (!user.providerData.any((item) => item.providerId == 'google.com') ||
        user.providerData.any((item) => item.providerId == 'password')) {
      return;
    }
    final uid = user.uid;
    await user.reauthenticateWithCredential(await _freshGoogleCredential());
    final linked = await user.linkWithCredential(
      EmailAuthProvider.credential(email: email, password: password),
    );
    if (linked.user?.uid != uid || _auth.currentUser?.uid != uid) {
      await logout();
      throw const FormatException('The provider identity could not be linked.');
    }
    await currentCustomer();
  }

  Future<void> requestEmailChange({
    required String newEmail,
    String? currentPassword,
  }) async {
    final user = await _reauthenticateCurrentUser(password: currentPassword);
    await user.verifyBeforeUpdateEmail(newEmail.trim());
  }

  Future<UserModel> syncVerifiedEmailChange() async {
    final user = _auth.currentUser;
    if (user == null) throw const FormatException('Sign in is required.');
    await user.reload();
    final current = _auth.currentUser;
    if (current == null || !current.emailVerified) {
      throw const FormatException('Verified email is required.');
    }
    final token = await current.getIdToken(true);
    if (token == null || token.isEmpty) {
      throw const FormatException('Firebase identity token is unavailable.');
    }
    final result = await _api.post<Map<String, dynamic>>(
      path: '/auth/identity-sync',
      body: {},
      headers: {'Authorization': 'Bearer $token'},
      parser: (json) => Map<String, dynamic>.from(json['data'] as Map),
    );
    final customer = result.fold(
      onSuccess: UserModel.fromCustomerJson,
      onFailure: (failure) => throw FirebaseCustomerApiException(failure),
    );
    await UserSession.saveCustomer(
      customer,
      token: token,
      etag: result.headers['etag'] ?? '',
    );
    return customer;
  }

  Future<UserModel> updateMobile({
    required String mobile,
    String? currentPassword,
  }) async {
    if (!RegExp(r'^\+201[0125][0-9]{8}$').hasMatch(mobile)) {
      throw const FormatException('Enter a normalized Egyptian mobile number.');
    }
    if (UserSession.etag.isEmpty) await currentCustomer();
    final etag = UserSession.etag;
    if (etag.isEmpty) {
      throw const FormatException('Customer version is unavailable.');
    }
    final user = await _reauthenticateCurrentUser(password: currentPassword);
    final token = await user.getIdToken(true);
    if (token == null || token.isEmpty) {
      throw const FormatException('Firebase identity token is unavailable.');
    }
    final result = await _api.patch<Map<String, dynamic>>(
      path: '/me',
      body: {'mobile': mobile},
      headers: {'Authorization': 'Bearer $token', 'If-Match': etag},
      parser: (json) => Map<String, dynamic>.from(json['data'] as Map),
    );
    final customer = result.fold(
      onSuccess: UserModel.fromCustomerJson,
      onFailure: (failure) => throw FirebaseCustomerApiException(failure),
    );
    await UserSession.saveCustomer(
      customer,
      token: token,
      etag: result.headers['etag'] ?? '',
    );
    return customer;
  }

  Future<void> sendPasswordReset(String email) async {
    try {
      await _auth.sendPasswordResetEmail(email: email.trim());
    } catch (_) {
      /* Keep provider/account response generic. */
    }
  }

  Future<void> resendVerification() async {
    await _auth.currentUser?.sendEmailVerification();
  }

  Future<UserModel> completeProfile({
    required String mobile,
    String? displayName,
    required String locale,
  }) async {
    final user = _auth.currentUser;
    if (user == null) throw const FormatException('Sign in is required.');
    await user.reload();
    if (!(_auth.currentUser?.emailVerified ?? false)) {
      throw const FormatException('Email verification is required.');
    }
    final token = await _auth.currentUser!.getIdToken(true);
    if (token == null || token.isEmpty) {
      throw const FormatException('Firebase identity token is unavailable.');
    }
    final result = await _api.post<Map<String, dynamic>>(
      path: '/auth/register',
      body: {
        'mobile': mobile,
        if (displayName?.trim().isNotEmpty == true)
          'display_name': displayName!.trim(),
        'locale': locale,
      },
      headers: {
        'Authorization': 'Bearer $token',
        'Idempotency-Key': _newIdempotencyKey(),
      },
      parser: (json) => Map<String, dynamic>.from(json['data'] as Map),
    );
    final model = result.fold(
      onSuccess: UserModel.fromCustomerJson,
      onFailure: (failure) => throw FirebaseCustomerApiException(failure),
    );
    await UserSession.saveCustomer(
      model,
      token: token,
      etag: result.headers['etag'] ?? '',
    );
    return model;
  }

  Future<UserModel> currentCustomer() async {
    final user = _auth.currentUser;
    if (user == null) throw const FormatException('Sign in is required.');
    await user.reload();
    final current = _auth.currentUser!;
    if (!current.emailVerified) {
      throw const FormatException('Email verification is required.');
    }
    final token = await current.getIdToken();
    if (token == null || token.isEmpty) {
      throw const FormatException('Firebase identity token is unavailable.');
    }
    final result = await _api.get<Map<String, dynamic>>(
      path: '/me',
      headers: {'Authorization': 'Bearer $token'},
      parser: (json) => Map<String, dynamic>.from(json['data'] as Map),
    );
    final model = result.fold(
      onSuccess: UserModel.fromCustomerJson,
      onFailure: (failure) => throw FirebaseCustomerApiException(failure),
    );
    await UserSession.saveCustomer(
      model,
      token: token,
      etag: result.headers['etag'] ?? '',
    );
    return model;
  }

  Future<void> refreshCurrentCustomer() => currentCustomer().then((_) {});

  Future<void> logout() async {
    try {
      await _auth.signOut();
    } finally {
      await UserSession.clearLocalState();
    }
  }

  Future<void> _continueIdentity() async {
    final user = _auth.currentUser;
    if (user == null) throw const FormatException('Sign in is required.');
    await user.reload();
    final current = _auth.currentUser!;
    if (!current.emailVerified) {
      await current.sendEmailVerification();
      throw const FirebaseEmailVerificationRequired();
    }
    await currentCustomer();
  }

  Future<User> _reauthenticateCurrentUser({String? password}) async {
    final user = _auth.currentUser;
    if (user == null || user.email == null) {
      throw const FormatException('Sign in is required.');
    }
    final uid = user.uid;
    final providers = user.providerData.map((item) => item.providerId).toSet();
    if (providers.contains('google.com')) {
      await user.reauthenticateWithCredential(await _freshGoogleCredential());
    } else if (providers.contains('password') && password?.isNotEmpty == true) {
      await user.reauthenticateWithCredential(
        EmailAuthProvider.credential(email: user.email!, password: password!),
      );
    } else {
      throw const FormatException('Fresh account authentication is required.');
    }
    final current = _auth.currentUser;
    if (current == null || current.uid != uid) {
      await logout();
      throw const FormatException('The customer identity changed.');
    }
    return current;
  }

  Future<AuthCredential> _freshGoogleCredential() async {
    if (!_googleInitialized) {
      await _google.initialize();
      _googleInitialized = true;
    }
    final account = await _google.authenticate();
    return GoogleAuthProvider.credential(
      idToken: account.authentication.idToken,
    );
  }

  static String _newIdempotencyKey() {
    final random = Random.secure();
    final bytes = List<int>.generate(16, (_) => random.nextInt(256));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    final hex = bytes
        .map((value) => value.toRadixString(16).padLeft(2, '0'))
        .join();
    return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
  }
}

class FirebaseCustomerApiException implements Exception {
  const FirebaseCustomerApiException(this.failure);
  final Failure failure;
}

class FirebaseEmailVerificationRequired implements Exception {
  const FirebaseEmailVerificationRequired();
}

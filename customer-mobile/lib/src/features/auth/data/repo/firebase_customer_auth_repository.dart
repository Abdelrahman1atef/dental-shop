import 'dart:convert';
import 'dart:math';

import 'package:firebase_auth/firebase_auth.dart';
import 'package:google_sign_in/google_sign_in.dart';

import '../../../../../core/error/failures.dart';
import '../../../../../core/network/interfaces/api_consumer.dart';
import '../../../../../core/session/customer_identity_source.dart';
import '../../../../../core/session/customer_provider_transition_queue.dart';
import '../../../../../core/session/user_session.dart';
import '../model/responses/user_model.dart';
import 'customer_auth_operations.dart';

/// Customer identity operations backed by Firebase and the existing Laravel API.
class FirebaseCustomerAuthRepository implements CustomerAuthOperations {
  FirebaseCustomerAuthRepository({
    required ApiConsumer api,
    CustomerFirebaseIdentitySource? identitySource,
  }) : _api = api,
       _identitySource = identitySource ?? FirebaseCustomerIdentitySource();
  final ApiConsumer _api;
  final CustomerFirebaseIdentitySource _identitySource;
  final GoogleSignIn _google = GoogleSignIn.instance;
  bool _googleInitialized = false;
  String? _registrationIntent;
  String? _registrationKey;

  FirebaseAuth get _auth => FirebaseAuth.instance;

  @override
  Future<void> signIn(String email, String password) async {
    final epoch = UserSession.beginIdentityTransition();
    final credential = await _withProviderTransition(
      epoch,
      () => _auth.signInWithEmailAndPassword(
        email: email.trim(),
        password: password,
      ),
    );
    final uid = credential.user?.uid;
    if (uid == null || !UserSession.isCurrent(epoch, uid)) return;
    await _continueIdentity(epoch: epoch, uid: uid);
  }

  @override
  Future<void> register(String email, String password) async {
    final epoch = UserSession.beginIdentityTransition();
    if (password.length < 12) {
      throw const FormatException('Password must have at least 12 characters.');
    }
    final credential = await _withProviderTransition(
      epoch,
      () => _auth.createUserWithEmailAndPassword(
        email: email.trim(),
        password: password,
      ),
    );
    final uid = credential.user?.uid;
    if (uid == null || !UserSession.isCurrent(epoch, uid)) return;
    await credential.user!.sendEmailVerification();
  }

  @override
  Future<void> signInWithGoogle() async {
    final epoch = UserSession.beginIdentityTransition();
    if (!_googleInitialized) {
      await _google.initialize();
      _googleInitialized = true;
    }
    final credential = await _freshGoogleCredential();
    if (epoch != UserSession.sessionEpoch) return;
    final result = await _withProviderTransition(
      epoch,
      () => _auth.signInWithCredential(credential),
    );
    final uid = result.user?.uid;
    if (uid == null || !UserSession.isCurrent(epoch, uid)) return;
    await _continueIdentity(epoch: epoch, uid: uid);
  }

  @override
  Future<void> linkGoogleProvider({required String currentPassword}) async {
    final user = _auth.currentUser;
    if (user == null) throw const FormatException('Sign in is required.');
    final epoch = UserSession.sessionEpoch;
    final uid = user.uid;
    if (user.providerData.any((item) => item.providerId == 'google.com')) {
      return;
    }
    final email = user.email;
    if (email == null || currentPassword.isEmpty) {
      throw const FormatException('Fresh account authentication is required.');
    }
    await _withProviderTransition(
      epoch,
      () => user.reauthenticateWithCredential(
        EmailAuthProvider.credential(email: email, password: currentPassword),
      ),
      expectedUid: uid,
    );
    final googleCredential = await _freshGoogleCredential();
    _requireCurrent(epoch, uid);
    final linked = await _withProviderTransition(
      epoch,
      () => user.linkWithCredential(googleCredential),
      expectedUid: uid,
    );
    if (linked.user?.uid != uid || _auth.currentUser?.uid != uid) {
      await logout();
      throw const FormatException('The provider identity could not be linked.');
    }
    await currentCustomer(expectedEpoch: epoch, expectedUid: uid);
  }

  @override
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
    final epoch = UserSession.sessionEpoch;
    final credential = await _freshGoogleCredential();
    _requireCurrent(epoch, uid);
    await _withProviderTransition(
      epoch,
      () => user.reauthenticateWithCredential(credential),
      expectedUid: uid,
    );
    _requireCurrent(epoch, uid);
    final linked = await _withProviderTransition(
      epoch,
      () => user.linkWithCredential(
        EmailAuthProvider.credential(email: email, password: password),
      ),
      expectedUid: uid,
    );
    if (linked.user?.uid != uid || _auth.currentUser?.uid != uid) {
      await logout();
      throw const FormatException('The provider identity could not be linked.');
    }
    await currentCustomer(expectedEpoch: epoch, expectedUid: uid);
  }

  @override
  Future<void> requestEmailChange({
    required String newEmail,
    String? currentPassword,
  }) async {
    final current = _auth.currentUser;
    if (current == null) throw const FormatException('Sign in is required.');
    final epoch = UserSession.sessionEpoch;
    final uid = current.uid;
    final user = await _reauthenticateCurrentUser(
      password: currentPassword,
      expectedEpoch: epoch,
      expectedUid: uid,
    );
    _requireCurrent(epoch, uid);
    await _withProviderTransition(
      epoch,
      () => user.verifyBeforeUpdateEmail(newEmail.trim()),
      expectedUid: uid,
    );
  }

  @override
  Future<UserModel> syncVerifiedEmailChange({String? currentPassword}) async {
    final user = _auth.currentUser;
    if (user == null) throw const FormatException('Sign in is required.');
    final epoch = UserSession.sessionEpoch;
    final uid = user.uid;
    await user.reload();
    _requireCurrent(epoch, uid);
    final current = await _reauthenticateCurrentUser(
      password: currentPassword,
      expectedEpoch: epoch,
      expectedUid: uid,
    );
    if (current.uid != uid || !UserSession.isCurrent(epoch, uid)) {
      throw const FormatException('The customer identity changed.');
    }
    if (!current.emailVerified) {
      throw const FormatException('Verified email is required.');
    }
    final token = await current.getIdToken(true);
    _requireCurrent(epoch, uid);
    if (token == null || token.isEmpty) {
      throw const FormatException('Firebase identity token is unavailable.');
    }
    final result = await _api.post<Map<String, dynamic>>(
      path: '/auth/identity-sync',
      body: {},
      headers: {'Authorization': 'Bearer $token'},
      customerIdentity: CustomerRequestIdentity(epoch: epoch, uid: uid),
      parser: (json) => Map<String, dynamic>.from(json['data'] as Map),
    );
    final customer = result.fold(
      onSuccess: UserModel.fromCustomerJson,
      onFailure: (failure) => throw FirebaseCustomerApiException(failure),
    );
    if (!UserSession.isCurrent(epoch, uid)) {
      throw const FormatException('The customer identity changed.');
    }
    final saved = await UserSession.saveCustomer(
      customer,
      token: token,
      etag: result.headers['etag'] ?? '',
      expectedEpoch: epoch,
      expectedUid: uid,
    );
    if (!saved) throw const FormatException('The customer identity changed.');
    return customer;
  }

  @override
  Future<UserModel> updateMobile({
    required String mobile,
    String? currentPassword,
  }) async {
    if (!RegExp(r'^\+201[0125][0-9]{8}$').hasMatch(mobile)) {
      throw const FormatException('Enter a normalized Egyptian mobile number.');
    }
    final epoch = UserSession.sessionEpoch;
    final initialUid = _auth.currentUser?.uid;
    if (initialUid == null) throw const FormatException('Sign in is required.');
    if (UserSession.etag.isEmpty) {
      await currentCustomer(expectedEpoch: epoch, expectedUid: initialUid);
    }
    _requireCurrent(epoch, initialUid);
    final etag = UserSession.etag;
    if (etag.isEmpty) {
      throw const FormatException('Customer version is unavailable.');
    }
    final user = await _reauthenticateCurrentUser(
      password: currentPassword,
      expectedEpoch: epoch,
      expectedUid: initialUid,
    );
    final token = await user.getIdToken(true);
    _requireCurrent(epoch, initialUid);
    if (token == null || token.isEmpty) {
      throw const FormatException('Firebase identity token is unavailable.');
    }
    final result = await _api.patch<Map<String, dynamic>>(
      path: '/me',
      body: {'mobile': mobile},
      headers: {'Authorization': 'Bearer $token', 'If-Match': etag},
      customerIdentity: CustomerRequestIdentity(epoch: epoch, uid: initialUid),
      parser: (json) => Map<String, dynamic>.from(json['data'] as Map),
    );
    final customer = result.fold(
      onSuccess: UserModel.fromCustomerJson,
      onFailure: (failure) => throw FirebaseCustomerApiException(failure),
    );
    if (!UserSession.isCurrent(epoch, initialUid)) {
      throw const FormatException('The customer identity changed.');
    }
    final saved = await UserSession.saveCustomer(
      customer,
      token: token,
      etag: result.headers['etag'] ?? '',
      expectedEpoch: epoch,
      expectedUid: initialUid,
    );
    if (!saved) throw const FormatException('The customer identity changed.');
    return customer;
  }

  @override
  Future<void> sendPasswordReset(String email) async {
    try {
      await _auth.sendPasswordResetEmail(email: email.trim());
    } catch (_) {
      /* Keep provider/account response generic. */
    }
  }

  @override
  Future<void> resendVerification() async {
    await _auth.currentUser?.sendEmailVerification();
  }

  @override
  Future<UserModel> completeProfile({
    required String mobile,
    String? displayName,
    required String locale,
  }) async {
    final user = _identitySource.currentUser;
    if (user == null) throw const FormatException('Sign in is required.');
    final epoch = UserSession.sessionEpoch;
    final uid = user.uid;
    await user.reload();
    _requireCurrent(epoch, uid);
    final current = _identitySource.currentUser;
    if (current == null || !current.emailVerified) {
      throw const FormatException('Email verification is required.');
    }
    final token = await current.getIdToken(forceRefresh: true);
    _requireCurrent(epoch, uid);
    if (token == null || token.isEmpty) {
      throw const FormatException('Firebase identity token is unavailable.');
    }
    final payload = <String, dynamic>{
      'mobile': mobile,
      if (displayName?.trim().isNotEmpty == true)
        'display_name': displayName!.trim(),
      'locale': locale,
    };
    final intent = '$uid:${jsonEncode(payload)}';
    if (_registrationIntent != intent) {
      _registrationIntent = intent;
      _registrationKey = _newIdempotencyKey();
    }
    final result = await _api.post<Map<String, dynamic>>(
      path: '/auth/register',
      body: payload,
      headers: {
        'Authorization': 'Bearer $token',
        'Idempotency-Key': _registrationKey!,
      },
      customerIdentity: CustomerRequestIdentity(epoch: epoch, uid: uid),
      parser: (json) => Map<String, dynamic>.from(json['data'] as Map),
    );
    final model = result.fold(
      onSuccess: UserModel.fromCustomerJson,
      onFailure: (failure) => throw FirebaseCustomerApiException(failure),
    );
    if (!UserSession.isCurrent(epoch, uid)) {
      throw const FormatException('The customer identity changed.');
    }
    _registrationIntent = null;
    _registrationKey = null;
    final saved = await UserSession.saveCustomer(
      model,
      token: token,
      etag: result.headers['etag'] ?? '',
      expectedEpoch: epoch,
      expectedUid: uid,
    );
    if (!saved) throw const FormatException('The customer identity changed.');
    return model;
  }

  @override
  Future<UserModel> currentCustomer({
    int? expectedEpoch,
    String? expectedUid,
  }) async {
    final user = _identitySource.currentUser;
    if (user == null) throw const FormatException('Sign in is required.');
    final epoch = expectedEpoch ?? UserSession.sessionEpoch;
    final uid = expectedUid ?? user.uid;
    if (uid != user.uid || !UserSession.isCurrent(epoch, uid)) {
      throw const FormatException('The customer identity changed.');
    }
    await user.reload();
    final current = _identitySource.currentUser;
    if (current == null) throw const FormatException('Sign in is required.');
    _requireCurrent(epoch, uid);
    if (current.uid != uid || !UserSession.isCurrent(epoch, uid)) {
      throw const FormatException('The customer identity changed.');
    }
    if (!current.emailVerified) {
      throw const FormatException('Email verification is required.');
    }
    final token = await current.getIdToken();
    _requireCurrent(epoch, uid);
    if (token == null || token.isEmpty) {
      throw const FormatException('Firebase identity token is unavailable.');
    }
    final result = await _api.get<Map<String, dynamic>>(
      path: '/me',
      headers: {'Authorization': 'Bearer $token'},
      customerIdentity: CustomerRequestIdentity(epoch: epoch, uid: uid),
      parser: (json) => Map<String, dynamic>.from(json['data'] as Map),
    );
    final model = result.fold(
      onSuccess: UserModel.fromCustomerJson,
      onFailure: (failure) => throw FirebaseCustomerApiException(failure),
    );
    if (!UserSession.isCurrent(epoch, uid)) {
      throw const FormatException('The customer identity changed.');
    }
    final saved = await UserSession.saveCustomer(
      model,
      token: token,
      etag: result.headers['etag'] ?? '',
      expectedEpoch: epoch,
      expectedUid: uid,
    );
    if (!saved) throw const FormatException('The customer identity changed.');
    return model;
  }

  @override
  Future<void> refreshCurrentCustomer() => currentCustomer().then((_) {});

  @override
  Future<void> logout() async {
    final epoch = UserSession.beginIdentityTransition();
    try {
      await _withProviderTransition(epoch, () => _auth.signOut());
    } finally {
      await UserSession.waitForCacheMutations();
    }
  }

  Future<void> _continueIdentity({
    required int epoch,
    required String uid,
  }) async {
    final user = _auth.currentUser;
    if (user == null || user.uid != uid || !UserSession.isCurrent(epoch, uid)) {
      throw const FormatException('Sign in is required.');
    }
    await user.reload();
    final current = _auth.currentUser;
    if (current == null ||
        current.uid != uid ||
        !UserSession.isCurrent(epoch, uid)) {
      return;
    }
    if (!current.emailVerified) {
      await current.sendEmailVerification();
      throw const FirebaseEmailVerificationRequired();
    }
    await currentCustomer(expectedEpoch: epoch, expectedUid: uid);
  }

  Future<User> _reauthenticateCurrentUser({
    String? password,
    required int expectedEpoch,
    required String expectedUid,
  }) async {
    final user = _auth.currentUser;
    if (user == null || user.uid != expectedUid || user.email == null) {
      throw const FormatException('Sign in is required.');
    }
    _requireCurrent(expectedEpoch, expectedUid);
    final providers = user.providerData.map((item) => item.providerId).toSet();
    if (providers.contains('google.com')) {
      final credential = await _freshGoogleCredential();
      _requireCurrent(expectedEpoch, expectedUid);
      await _withProviderTransition(
        expectedEpoch,
        () => user.reauthenticateWithCredential(credential),
        expectedUid: expectedUid,
      );
    } else if (providers.contains('password') && password?.isNotEmpty == true) {
      await _withProviderTransition(
        expectedEpoch,
        () => user.reauthenticateWithCredential(
          EmailAuthProvider.credential(email: user.email!, password: password!),
        ),
        expectedUid: expectedUid,
      );
    } else {
      throw const FormatException('Fresh account authentication is required.');
    }
    final current = _auth.currentUser;
    if (current == null ||
        current.uid != expectedUid ||
        !UserSession.isCurrent(expectedEpoch, expectedUid)) {
      throw const FormatException('The customer identity changed.');
    }
    return current;
  }

  void _requireCurrent(int epoch, String uid) {
    if (!UserSession.isCurrent(epoch, uid)) {
      throw const FormatException('The customer identity changed.');
    }
  }

  Future<T> _withProviderTransition<T>(
    int epoch,
    Future<T> Function() action, {
    String? expectedUid,
  }) {
    return CustomerProviderTransitionQueue.shared.run(
      isCurrent: () =>
          epoch == UserSession.sessionEpoch &&
          (expectedUid == null || _auth.currentUser?.uid == expectedUid),
      operation: action,
    );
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

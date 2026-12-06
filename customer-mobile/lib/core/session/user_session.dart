import 'package:firebase_auth/firebase_auth.dart';
import 'package:flutter/material.dart';

import '../../src/features/auth/data/model/responses/user_model.dart';
import '../cache/interfaces/cache_consumer.dart';
import '../cache/interfaces/cache_keys.dart';
import '../cache/storage/cache_helper.dart';
import '../locator/service_locator.dart';
import '../network/interfaces/api_consumer.dart';

/// Holds only the current in-memory Firebase ID token and verified local projection.
/// Firebase SDK persistence remains the sole credential persistence mechanism.
class UserSession {
  UserSession._();

  static String token = '';
  static String etag = '';
  static int sessionEpoch = 0;
  static String fcmToken = '';
  static UserModel? userModel;
  static final ValueNotifier<UserModel?> userNotifier = ValueNotifier(null);
  static final ValueNotifier<bool> authNotifier = ValueNotifier(false);
  static bool _isGuest = false;
  static String? _identityUid;
  static Future<void> _cacheMutations = Future<void>.value();
  static final ValueNotifier<bool> guestNotifier = ValueNotifier(false);

  static bool get isAuthenticated => token.isNotEmpty && userModel != null;
  static String? get userId => userModel?.id;
  static bool get isGuest => _isGuest;

  static void setGuest(bool value) {
    if (value && isAuthenticated) return;
    _isGuest = value;
    guestNotifier.value = value;
  }

  static Future<void> saveCustomer(
    UserModel customer, {
    required String token,
    String etag = '',
    required int expectedEpoch,
    required String expectedUid,
  }) async {
    if (!isCurrent(expectedEpoch, expectedUid)) return;
    if (_identityUid != null && _identityUid != expectedUid) {
      await clearLocalState();
      return;
    }
    _identityUid = expectedUid;
    userModel = customer;
    UserSession.token = token;
    UserSession.etag = etag;
    setGuest(false);
    authNotifier.value = true;
    userNotifier.value = customer;
    // Only the allow-listed non-credential customer projection may be cached.
    await _enqueueCacheMutation(() async {
      if (!isCurrent(expectedEpoch, expectedUid)) return;
      await sl<CacheConsumer>().put(
        key: CacheKeys.userData,
        value: customer.toJson(),
      );
      await sl<CacheConsumer>().delete(CacheKeys.authToken, secure: true);
    });
  }

  static bool isCurrent(int epoch, String uid) =>
      epoch == sessionEpoch && FirebaseAuth.instance.currentUser?.uid == uid;

  /// Invalidates in-flight requests before any asynchronous provider sign-out.
  static int beginIdentityTransition() {
    sessionEpoch++;
    token = '';
    etag = '';
    userModel = null;
    _identityUid = null;
    setGuest(false);
    authNotifier.value = false;
    userNotifier.value = null;
    _enqueueCacheMutation(() async {
      if (!sl.isRegistered<CacheConsumer>()) return;
      await sl<CacheConsumer>().delete(CacheKeys.userData);
      await sl<CacheConsumer>().delete(CacheKeys.authToken, secure: true);
      await CacheHelper.saveBool('isLoggedIn', false);
    });
    return sessionEpoch;
  }

  static Future<void> _enqueueCacheMutation(Future<void> Function() action) {
    _cacheMutations = _cacheMutations.then((_) => action());
    return _cacheMutations;
  }

  /// Legacy method kept for source compatibility; credential-bearing responses are discarded.
  @Deprecated('Use saveCustomer with a strict /me customer projection.')
  static Future<void> saveUser(Map<String, dynamic> response) async {
    // Legacy auth responses are intentionally never cached or promoted to a session.
  }

  static Future<void> clearLocalState() async {
    beginIdentityTransition();
    await _cacheMutations;
  }

  static Future<void> logout() async {
    final clear = clearLocalState();
    try {
      await FirebaseAuth.instance.signOut();
    } catch (_) {
      /* Local state is cleared even when Firebase is unavailable. */
    }
    await clear;
  }

  /// Restores native Firebase state, then requires current Laravel `/me` success.
  static Future<dynamic> getUser() async {
    final epoch =
        beginIdentityTransition(); // Remove credentials from the inherited cache format.
    try {
      final user = FirebaseAuth.instance.currentUser;
      if (user == null) return null;
      final uid = user.uid;
      await user.reload();
      final current = FirebaseAuth.instance.currentUser;
      if (current == null ||
          current.uid != uid ||
          !current.emailVerified ||
          !isCurrent(epoch, uid)) {
        return null;
      }
      final idToken = await current.getIdToken();
      if (idToken == null ||
          idToken.isEmpty ||
          !sl.isRegistered<ApiConsumer>() ||
          !isCurrent(epoch, uid)) {
        return null;
      }
      final response = await sl<ApiConsumer>().get<Map<String, dynamic>>(
        path: '/me',
        headers: {'Authorization': 'Bearer $idToken'},
        parser: (json) => Map<String, dynamic>.from(json['data'] as Map),
      );
      final projection = response.fold(
        onSuccess: UserModel.fromCustomerJson,
        onFailure: (_) => null,
      );
      if (projection == null) return null;
      if (!isCurrent(epoch, uid)) return null;
      await saveCustomer(
        projection,
        token: idToken,
        etag: response.headers['etag'] ?? '',
        expectedEpoch: epoch,
        expectedUid: uid,
      );
      return projection;
    } catch (_) {
      if (epoch == sessionEpoch) await clearLocalState();
      return null;
    }
  }
}

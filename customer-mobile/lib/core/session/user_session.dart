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
  }) async {
    sessionEpoch++;
    userModel = customer;
    UserSession.token = token;
    UserSession.etag = etag;
    setGuest(false);
    authNotifier.value = true;
    userNotifier.value = customer;
    // Only the allow-listed non-credential customer projection may be cached.
    await sl<CacheConsumer>().put(
      key: CacheKeys.userData,
      value: customer.toJson(),
    );
    await sl<CacheConsumer>().delete(CacheKeys.authToken, secure: true);
  }

  /// Legacy method kept for source compatibility; credential-bearing responses are discarded.
  @Deprecated('Use saveCustomer with a strict /me customer projection.')
  static Future<void> saveUser(Map<String, dynamic> response) async {
    final candidate = response['data'] is Map
        ? response['data']['user']
        : response['user'];
    if (candidate is Map<String, dynamic>) {
      final customer = UserModel.fromCustomerJson(candidate);
      await saveCustomer(customer, token: token);
    }
  }

  static Future<void> clearLocalState() async {
    sessionEpoch++;
    token = '';
    etag = '';
    userModel = null;
    setGuest(false);
    authNotifier.value = false;
    userNotifier.value = null;
    if (sl.isRegistered<CacheConsumer>()) {
      await sl<CacheConsumer>().delete(CacheKeys.userData);
      await sl<CacheConsumer>().delete(CacheKeys.authToken, secure: true);
    }
    await CacheHelper.saveBool('isLoggedIn', false);
  }

  static Future<void> logout() async {
    try {
      await FirebaseAuth.instance.signOut();
    } catch (_) {
      /* Local state is cleared even when Firebase is unavailable. */
    }
    await clearLocalState();
  }

  /// Restores native Firebase state, then requires current Laravel `/me` success.
  static Future<dynamic> getUser() async {
    await clearLocalState(); // Remove credentials from the inherited cache format.
    try {
      final user = FirebaseAuth.instance.currentUser;
      if (user == null) return null;
      await user.reload();
      final current = FirebaseAuth.instance.currentUser;
      if (current == null || !current.emailVerified) return null;
      final idToken = await current.getIdToken();
      if (idToken == null ||
          idToken.isEmpty ||
          !sl.isRegistered<ApiConsumer>()) {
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
      await saveCustomer(
        projection,
        token: idToken,
        etag: response.headers['etag'] ?? '',
      );
      return projection;
    } catch (_) {
      await clearLocalState();
      return null;
    }
  }
}

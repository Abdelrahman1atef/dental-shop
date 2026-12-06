import 'dart:async';

import 'package:firebase_auth/firebase_auth.dart';
import 'package:flutter/material.dart';

import '../../src/features/auth/data/model/responses/user_model.dart';
import '../cache/interfaces/cache_consumer.dart';
import '../cache/interfaces/cache_keys.dart';
import '../cache/storage/cache_helper.dart';
import '../locator/service_locator.dart';
import '../network/interfaces/api_consumer.dart';
import 'customer_identity_source.dart';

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
  static Future<void> _lastCacheMutation = Future<void>.value();
  static bool Function(int epoch, String uid)? _identityValidatorForTesting;
  static CustomerFirebaseIdentitySource? _identitySourceForTesting;
  static final ValueNotifier<bool> guestNotifier = ValueNotifier(false);

  static bool get isAuthenticated => token.isNotEmpty && userModel != null;
  static String? get userId => userModel?.id;
  static bool get isGuest => _isGuest;

  static void setGuest(bool value) {
    if (value && isAuthenticated) return;
    _isGuest = value;
    guestNotifier.value = value;
  }

  static Future<bool> saveCustomer(
    UserModel customer, {
    required String token,
    String etag = '',
    required int expectedEpoch,
    required String expectedUid,
  }) async {
    if (!isCurrent(expectedEpoch, expectedUid)) return false;
    if (_identityUid != null && _identityUid != expectedUid) {
      await clearLocalState();
      return false;
    }
    // Only the allow-listed non-credential customer projection may be cached.
    await _enqueueCacheMutation(() async {
      if (!isCurrent(expectedEpoch, expectedUid)) return;
      final written = await sl<CacheConsumer>().put(
        key: CacheKeys.userData,
        value: customer.toJson(),
      );
      written.fold((failure) => throw StateError(failure.message), (_) {});
      final purged = await sl<CacheConsumer>().delete(
        CacheKeys.authToken,
        secure: true,
      );
      purged.fold((failure) => throw StateError(failure.message), (_) {});
    });
    if (!isCurrent(expectedEpoch, expectedUid)) return false;
    _identityUid = expectedUid;
    userModel = customer;
    UserSession.token = token;
    UserSession.etag = etag;
    setGuest(false);
    authNotifier.value = true;
    userNotifier.value = customer;
    return true;
  }

  static bool isCurrent(int epoch, String uid) =>
      epoch == sessionEpoch &&
      (_identityValidatorForTesting?.call(epoch, uid) ??
          identitySource.currentUser?.uid == uid);

  static CustomerFirebaseIdentitySource get identitySource =>
      _identitySourceForTesting ?? FirebaseCustomerIdentitySource();

  @visibleForTesting
  static void setIdentityValidatorForTesting(
    bool Function(int epoch, String uid)? validator,
  ) {
    _identityValidatorForTesting = validator;
  }

  @visibleForTesting
  static void setIdentitySourceForTesting(
    CustomerFirebaseIdentitySource? source,
  ) {
    _identitySourceForTesting = source;
  }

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
    unawaited(
      _enqueueCacheMutation(() async {
        if (!sl.isRegistered<CacheConsumer>()) return;
        Object? failure;
        try {
          (await sl<CacheConsumer>().delete(
            CacheKeys.userData,
          )).fold((error) => failure ??= error, (_) {});
        } catch (error) {
          failure ??= error;
        }
        try {
          (await sl<CacheConsumer>().delete(
            CacheKeys.authToken,
            secure: true,
          )).fold((error) => failure ??= error, (_) {});
        } catch (error) {
          failure ??= error;
        }
        try {
          if (!await CacheHelper.saveBool('isLoggedIn', false)) {
            failure ??= StateError('Unable to clear legacy login state.');
          }
        } catch (error) {
          failure ??= error;
        }
        if (failure != null) throw StateError('Customer cache cleanup failed.');
      }).catchError((Object _) {}),
    );
    return sessionEpoch;
  }

  static Future<void> _enqueueCacheMutation(Future<void> Function() action) {
    final operation = _cacheMutations.then((_) => action());
    _lastCacheMutation = operation;
    // Keep the public operation's error observable while recovering the queue
    // tail so one storage failure cannot suppress later logout or account writes.
    _cacheMutations = operation.catchError((Object _) {});
    return operation;
  }

  /// Legacy method kept for source compatibility; credential-bearing responses are discarded.
  @Deprecated('Use saveCustomer with a strict /me customer projection.')
  static Future<void> saveUser(Map<String, dynamic> response) async {
    // Legacy auth responses are intentionally never cached or promoted to a session.
  }

  static Future<void> clearLocalState() async {
    beginIdentityTransition();
    await waitForCacheMutations();
  }

  static Future<void> waitForCacheMutations() => _lastCacheMutation;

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
      await waitForCacheMutations();
      final user = identitySource.currentUser;
      if (user == null) return null;
      final uid = user.uid;
      await user.reload();
      final current = identitySource.currentUser;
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
        customerIdentity: CustomerRequestIdentity(epoch: epoch, uid: uid),
        parser: (json) => Map<String, dynamic>.from(json['data'] as Map),
      );
      final projection = response.fold(
        onSuccess: UserModel.fromCustomerJson,
        onFailure: (_) => null,
      );
      if (projection == null) return null;
      if (!isCurrent(epoch, uid)) return null;
      final saved = await saveCustomer(
        projection,
        token: idToken,
        etag: response.headers['etag'] ?? '',
        expectedEpoch: epoch,
        expectedUid: uid,
      );
      if (!saved) return null;
      return projection;
    } catch (_) {
      if (epoch == sessionEpoch) {
        beginIdentityTransition();
        try {
          await waitForCacheMutations();
        } catch (_) {
          // Private state stays unavailable; a later explicit cleanup can retry.
        }
      }
      return null;
    }
  }
}

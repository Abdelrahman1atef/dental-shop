import 'package:firebase_auth/firebase_auth.dart';

abstract interface class CustomerFirebaseIdentityUser {
  String get uid;
  bool get emailVerified;
  Future<void> reload();
  Future<String?> getIdToken({bool forceRefresh = false});
}

abstract interface class CustomerFirebaseIdentitySource {
  CustomerFirebaseIdentityUser? get currentUser;
}

class FirebaseCustomerIdentitySource implements CustomerFirebaseIdentitySource {
  @override
  CustomerFirebaseIdentityUser? get currentUser {
    final user = FirebaseAuth.instance.currentUser;
    return user == null ? null : _FirebaseCustomerIdentityUser(user);
  }
}

class _FirebaseCustomerIdentityUser implements CustomerFirebaseIdentityUser {
  const _FirebaseCustomerIdentityUser(this._user);
  final User _user;

  @override
  String get uid => _user.uid;
  @override
  bool get emailVerified => _user.emailVerified;
  @override
  Future<void> reload() => _user.reload();
  @override
  Future<String?> getIdToken({bool forceRefresh = false}) =>
      _user.getIdToken(forceRefresh);
}

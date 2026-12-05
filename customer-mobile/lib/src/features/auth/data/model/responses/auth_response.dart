import 'user_model.dart';

/// Payload returned when an OTP is verified successfully.
///
/// [raw] keeps the untouched response map because `UserSession.saveUser`
/// consumes the raw shape (it handles several backend variants).
class AuthResponse {
  final String token;
  final UserModel user;
  final Map<String, dynamic> raw;

  const AuthResponse({
    required this.token,
    required this.user,
    required this.raw,
  });

  factory AuthResponse.fromJson(Map<String, dynamic> json) {
    final data = json['data'] is Map
        ? Map<String, dynamic>.from(json['data'] as Map)
        : json;
    final userJson = data['user'] is Map
        ? Map<String, dynamic>.from(data['user'] as Map)
        : data;

    return AuthResponse(
      token: (data['token'] ?? data['access_token'] ?? '').toString(),
      user: UserModel.fromJson(userJson),
      raw: json,
    );
  }
}

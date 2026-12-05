import '../../../../../core/error/result_extensions.dart';
import '../model/responses/auth_response.dart';

/// Business contract for auth operations, consumed by [AuthCubit].
abstract class AuthRepository {
  /// Requests an OTP for an existing account (login flow).
  Future<Result<String>> sendOtp(String phone);

  /// Creates an account then sends an OTP to verify it (register flow).
  Future<Result<String>> register({
    required String name,
    required String phone,
  });

  /// Verifies the OTP and persists the authenticated session.
  Future<Result<AuthResponse>> verifyOtp({
    required String phone,
    required String otp,
  });

  /// Re-sends the OTP for [phone].
  Future<Result<String>> resendOtp(String phone);

  /// Clears the session locally and (best effort) on the backend.
  Future<void> logout();
}

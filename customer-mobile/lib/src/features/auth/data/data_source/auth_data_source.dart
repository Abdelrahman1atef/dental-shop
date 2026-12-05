import '../../../../../core/error/result_extensions.dart';
import '../model/requests/register_request.dart';
import '../model/requests/send_otp_request.dart';
import '../model/requests/verify_otp_request.dart';
import '../model/responses/auth_response.dart';

/// Contract for the auth feature's data operations.
///
/// Implemented by [AuthRemoteDataSourceImpl] (real API) and
/// [MockAuthDataSource] (offline fake) — DI picks one via
/// `GeneralConstants.useFakeData`.
abstract class AuthDataSource {
  /// Requests an OTP for an existing account (login flow).
  Future<Result<String>> sendOtp(SendOtpRequest request);

  /// Creates an account then sends an OTP to verify it (register flow).
  Future<Result<String>> register(RegisterRequest request);

  /// Verifies the OTP and returns the authenticated session payload.
  Future<Result<AuthResponse>> verifyOtp(VerifyOtpRequest request);

  /// Re-sends the OTP for [phone].
  Future<Result<String>> resendOtp(String phone);

  /// Invalidates the session on the backend.
  Future<Result<String>> logout();
}

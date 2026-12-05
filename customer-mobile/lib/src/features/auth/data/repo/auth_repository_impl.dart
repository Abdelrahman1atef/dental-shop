import '../../../../../core/error/result_extensions.dart';
import '../../../../../core/session/user_session.dart';
import '../data_source/auth_data_source.dart';
import '../model/requests/register_request.dart';
import '../model/requests/send_otp_request.dart';
import '../model/requests/verify_otp_request.dart';
import '../model/responses/auth_response.dart';
import 'auth_repository.dart';

/// Single source of truth for auth operations. Delegates data calls to
/// [AuthDataSource] and persists the session through [UserSession].
class AuthRepositoryImpl implements AuthRepository {
  final AuthDataSource _dataSource;

  AuthRepositoryImpl({required AuthDataSource dataSource})
    : _dataSource = dataSource;

  @override
  Future<Result<String>> sendOtp(String phone) {
    return _dataSource.sendOtp(SendOtpRequest(phone: phone));
  }

  @override
  Future<Result<String>> register({
    required String name,
    required String phone,
  }) {
    return _dataSource.register(RegisterRequest(name: name, phone: phone));
  }

  @override
  Future<Result<AuthResponse>> verifyOtp({
    required String phone,
    required String otp,
  }) async {
    final result = await _dataSource.verifyOtp(
      VerifyOtpRequest(phone: phone, otp: otp),
    );

    final data = result.successValue;
    if (data != null) {
      await UserSession.saveUser(data.raw);
    }
    return result;
  }

  @override
  Future<Result<String>> resendOtp(String phone) {
    return _dataSource.resendOtp(phone);
  }

  @override
  Future<void> logout() async {
    // Best effort on the backend; the local session is always cleared.
    await _dataSource.logout();
    await UserSession.logout();
  }
}

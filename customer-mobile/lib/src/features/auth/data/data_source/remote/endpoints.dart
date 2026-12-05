/// Auth endpoints — adjust once per project to match the backend.
abstract class AuthEndpoints {
  AuthEndpoints._();

  static const String sendOtp = '/auth/send-otp';
  static const String register = '/auth/register';
  static const String verifyOtp = '/auth/verify-otp';
  static const String resendOtp = '/auth/resend-otp';
  static const String logout = '/auth/logout';
}

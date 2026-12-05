abstract class AuthStates {}

class AuthInitial extends AuthStates {}

// Send OTP (login flow)

class SendOtpLoading extends AuthStates {}

class SendOtpSuccess extends AuthStates {
  final String phone;

  SendOtpSuccess(this.phone);
}

class SendOtpError extends AuthStates {
  final String message;

  SendOtpError(this.message);
}

// Register

class RegisterLoading extends AuthStates {}

class RegisterSuccess extends AuthStates {
  final String phone;

  RegisterSuccess(this.phone);
}

class RegisterError extends AuthStates {
  final String message;

  RegisterError(this.message);
}

// Verify OTP

class VerifyOtpLoading extends AuthStates {}

class VerifyOtpSuccess extends AuthStates {}

class VerifyOtpError extends AuthStates {
  final String message;

  VerifyOtpError(this.message);
}

// Resend OTP

class ResendOtpLoading extends AuthStates {}

class ResendOtpSuccess extends AuthStates {}

class ResendOtpError extends AuthStates {
  final String message;

  ResendOtpError(this.message);
}

// Countdown

class OtpCountdownTick extends AuthStates {
  final int secondsLeft;

  OtpCountdownTick(this.secondsLeft);

  bool get canResend => secondsLeft == 0;
}

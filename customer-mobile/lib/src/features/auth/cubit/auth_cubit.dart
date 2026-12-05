import 'dart:async';

import 'package:flutter_bloc/flutter_bloc.dart';

import '../data/repo/auth_repository.dart';
import 'auth_states.dart';

class AuthCubit extends Cubit<AuthStates> {
  final AuthRepository _repo;

  AuthCubit({required AuthRepository repo})
    : _repo = repo,
      super(AuthInitial());

  static const int resendCooldownSeconds = 60;

  Timer? _countdownTimer;
  int _secondsLeft = 0;

  /// The phone number currently going through the OTP flow.
  String phone = '';

  // ── Login flow ─────────────────────────────────────────────────────────────

  Future<void> sendOtp(String phoneNumber) async {
    emit(SendOtpLoading());

    final result = await _repo.sendOtp(phoneNumber);

    result.fold((failure) => emit(SendOtpError(failure.message)), (_) {
      phone = phoneNumber;
      emit(SendOtpSuccess(phoneNumber));
    });
  }

  // ── Register flow ──────────────────────────────────────────────────────────

  Future<void> register({
    required String name,
    required String phoneNumber,
  }) async {
    emit(RegisterLoading());

    final result = await _repo.register(name: name, phone: phoneNumber);

    result.fold((failure) => emit(RegisterError(failure.message)), (_) {
      phone = phoneNumber;
      emit(RegisterSuccess(phoneNumber));
    });
  }

  // ── OTP verification ───────────────────────────────────────────────────────

  Future<void> verifyOtp(String otp) async {
    emit(VerifyOtpLoading());

    final result = await _repo.verifyOtp(phone: phone, otp: otp);

    result.fold((failure) => emit(VerifyOtpError(failure.message)), (_) {
      _stopCountdown();
      emit(VerifyOtpSuccess());
    });
  }

  Future<void> resendOtp() async {
    emit(ResendOtpLoading());

    final result = await _repo.resendOtp(phone);

    result.fold((failure) => emit(ResendOtpError(failure.message)), (_) {
      emit(ResendOtpSuccess());
      startCountdown();
    });
  }

  // ── Resend countdown ───────────────────────────────────────────────────────

  void startCountdown() {
    _stopCountdown();
    _secondsLeft = resendCooldownSeconds;
    emit(OtpCountdownTick(_secondsLeft));
    _countdownTimer = Timer.periodic(const Duration(seconds: 1), (timer) {
      _secondsLeft--;
      emit(OtpCountdownTick(_secondsLeft));
      if (_secondsLeft <= 0) timer.cancel();
    });
  }

  void _stopCountdown() {
    _countdownTimer?.cancel();
    _countdownTimer = null;
  }

  @override
  Future<void> close() {
    _stopCountdown();
    return super.close();
  }
}

import 'package:dartz/dartz.dart';
import 'package:easy_localization/easy_localization.dart';

import '../../../../../core/error/failures.dart';
import '../../../../../core/error/result_extensions.dart';
import '../../../../../core/localization/locale_keys.g.dart';
import '../model/requests/register_request.dart';
import '../model/requests/send_otp_request.dart';
import '../model/requests/verify_otp_request.dart';
import '../model/responses/auth_response.dart';
import 'auth_data_source.dart';

/// Offline fake of the auth API so the base app is fully demoable.
///
/// Accepts any phone number and the fixed OTP [validOtp]. Registered by
/// `AuthDI` while `GeneralConstants.useFakeData` is true.
class MockAuthDataSource implements AuthDataSource {
  static const String validOtp = '1234';
  static const Duration _latency = Duration(milliseconds: 900);

  /// The last phone/name the mock saw, echoed back in the fake user.
  String _phone = '';
  String _name = 'Almasader User';

  @override
  Future<Result<String>> sendOtp(SendOtpRequest request) async {
    await Future.delayed(_latency);
    _phone = request.phone;
    return const Right('OTP sent');
  }

  @override
  Future<Result<String>> register(RegisterRequest request) async {
    await Future.delayed(_latency);
    _phone = request.phone;
    _name = request.name;
    return const Right('OTP sent');
  }

  @override
  Future<Result<AuthResponse>> verifyOtp(VerifyOtpRequest request) async {
    await Future.delayed(_latency);
    if (request.otp != validOtp) {
      return Left(ValidationFailure(message: LocaleKeys.auth_otp_invalid.tr()));
    }
    return Right(AuthResponse.fromJson(_fakeAuthPayload()));
  }

  @override
  Future<Result<String>> resendOtp(String phone) async {
    await Future.delayed(_latency);
    _phone = phone;
    return const Right('OTP re-sent');
  }

  @override
  Future<Result<String>> logout() async {
    await Future.delayed(_latency);
    return const Right('Logged out');
  }

  Map<String, dynamic> _fakeAuthPayload() {
    return {
      'message': 'Authenticated',
      'data': {
        'token': 'fake-token-${_phone.hashCode}',
        'user': {
          'id': 1,
          'name': _name,
          'mobile': _phone,
          'email': 'user@almasader.com',
          'image': null,
        },
      },
    };
  }
}

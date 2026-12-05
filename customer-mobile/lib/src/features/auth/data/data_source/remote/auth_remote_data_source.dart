import 'package:dartz/dartz.dart';

import '../../../../../../core/error/result_extensions.dart';
import '../../../../../../core/network/interfaces/api_consumer.dart';
import '../../model/requests/register_request.dart';
import '../../model/requests/send_otp_request.dart';
import '../../model/requests/verify_otp_request.dart';
import '../../model/responses/auth_response.dart';
import '../auth_data_source.dart';
import 'endpoints.dart';

/// Real API implementation of [AuthDataSource].
///
/// Converts the [ApiConsumer]'s [ApiResult] into the feature-layer
/// [Result] at this boundary.
class AuthRemoteDataSourceImpl implements AuthDataSource {
  final ApiConsumer _apiConsumer;

  AuthRemoteDataSourceImpl({required ApiConsumer apiConsumer})
    : _apiConsumer = apiConsumer;

  @override
  Future<Result<String>> sendOtp(SendOtpRequest request) async {
    final result = await _apiConsumer.post<String>(
      path: AuthEndpoints.sendOtp,
      body: request.toJson(),
      parser: _messageParser,
    );

    return result.fold(
      onSuccess: (data) => Right(data),
      onFailure: (failure) => Left(failure),
    );
  }

  @override
  Future<Result<String>> register(RegisterRequest request) async {
    final result = await _apiConsumer.post<String>(
      path: AuthEndpoints.register,
      body: request.toJson(),
      parser: _messageParser,
    );

    return result.fold(
      onSuccess: (data) => Right(data),
      onFailure: (failure) => Left(failure),
    );
  }

  @override
  Future<Result<AuthResponse>> verifyOtp(VerifyOtpRequest request) async {
    final result = await _apiConsumer.post<AuthResponse>(
      path: AuthEndpoints.verifyOtp,
      body: request.toJson(),
      parser: (json) => AuthResponse.fromJson(json),
    );

    return result.fold(
      onSuccess: (data) => Right(data),
      onFailure: (failure) => Left(failure),
    );
  }

  @override
  Future<Result<String>> resendOtp(String phone) async {
    final result = await _apiConsumer.post<String>(
      path: AuthEndpoints.resendOtp,
      body: SendOtpRequest(phone: phone).toJson(),
      parser: _messageParser,
    );

    return result.fold(
      onSuccess: (data) => Right(data),
      onFailure: (failure) => Left(failure),
    );
  }

  @override
  Future<Result<String>> logout() async {
    final result = await _apiConsumer.post<String>(
      path: AuthEndpoints.logout,
      parser: _messageParser,
    );

    return result.fold(
      onSuccess: (data) => Right(data),
      onFailure: (failure) => Left(failure),
    );
  }

  static String _messageParser(Map<String, dynamic> json) {
    return (json['message'] ?? json['msg'] ?? '').toString();
  }
}

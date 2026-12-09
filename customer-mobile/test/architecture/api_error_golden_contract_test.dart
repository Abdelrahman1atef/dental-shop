import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:customer_mobile/core/error/failures.dart';
import 'package:customer_mobile/core/error/handlers/dio_failure_mapper.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('ARCH-CONTRACT shared API failure golden maps through the actual Dio consumer', () {
    final golden = jsonDecode(File('../docs/architecture/golden/api-error-envelope-v1.json').readAsStringSync()) as Map<String, dynamic>;
    final request = RequestOptions(path: '/api/v1/architecture-golden-failure');
    final mapped = DioFailureMapper.map(DioException(
      requestOptions: request,
      response: Response(requestOptions: request, statusCode: 403, data: golden),
      type: DioExceptionType.badResponse,
    ));
    expect(mapped, isA<PermissionFailure>());
    expect((mapped as PermissionFailure).code, golden['code']);
  });

  test('ARCH-CONTRACT malformed failure does not trust a non-string code', () {
    final request = RequestOptions(path: '/fixture');
    final mapped = DioFailureMapper.map(DioException(
      requestOptions: request,
      response: Response(requestOptions: request, statusCode: 403, data: {'code': 22, 'message': 'Synthetic denial'}),
      type: DioExceptionType.badResponse,
    ));
    expect((mapped as PermissionFailure).code, 'FORBIDDEN');
  });
}

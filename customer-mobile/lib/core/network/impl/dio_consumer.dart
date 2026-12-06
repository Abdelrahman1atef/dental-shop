import 'dart:convert';
import 'dart:async';
import 'package:easy_localization/easy_localization.dart';
import '../../common/widgets/feedback/custom_loading.dart';
import 'package:dio/dio.dart';
import '../../router/app_router.dart';
import '../interfaces/api_consumer.dart';
import '../interfaces/network_info.dart';
import '../config/network_config.dart';
import '../interceptors/auth_interceptor.dart';
import '../interceptors/retry_interceptor.dart';
import '../../error/error_handler.dart';
import '../../error/failures.dart';

part 'dio_consumer_request_methods.dart';

/// Comprehensive Dio implementation of ApiConsumer
class DioConsumer with DioConsumerRequestMethods implements ApiConsumer {
  @override
  late final Dio _dio;
  final NetworkConfig config;
  final AuthInterceptor authInterceptor;
  final NetworkInfo networkInfo;

  DioConsumer({
    required this.config,
    required this.authInterceptor,
    required this.networkInfo,
  }) {
    _dio = Dio();
    authInterceptor.bind(_dio);
    _initializeDio();
  }

  void _initializeDio() {
    _dio.options = BaseOptions(
      baseUrl: config.baseUrl,
      connectTimeout: config.connectTimeout,
      receiveTimeout: config.receiveTimeout,
      sendTimeout: config.sendTimeout,
      headers: _getDefaultHeaders(),
      validateStatus: (status) =>
          status != null && (status < 400 || status == 302),
      receiveDataWhenStatusError: true,
      followRedirects: false,
    );

    // Add 401 handler interceptor first
    _dio.interceptors.add(authInterceptor);

    // Add Retry interceptor
    if (config.enableRetry) {
      _dio.interceptors.add(
        RetryInterceptor(
          dio: _dio,
          maxRetries: config.maxRetries,
          retryDelay: config.retryDelay,
        ),
      );
    }

    // Request bodies and headers can contain identity and customer data.
    // Network logging is intentionally disabled for every build mode.
  }

  Map<String, dynamic> _getDefaultHeaders() {
    return {
      "Accept": "application/json",
      "Accept-Language":
          AppRouter.navigatorKey.currentContext?.locale.languageCode ?? 'en',
      "Content-Type": "application/json",
      ...config.defaultHeaders,
    };
  }

  @override
  void _updateHeaders({required String method, bool isFile = false}) {
    final defaultHeaders = _getDefaultHeaders();
    _dio.options.headers = {...defaultHeaders};

    // Avoid adding Content-Type for GET requests
    if (method.toUpperCase() != 'GET') {
      if (isFile) {
        // FormData handles Content-Type automatically with boundary
        _dio.options.headers.remove("Content-Type");
      } else {
        _dio.options.headers["Content-Type"] = "application/json";
      }
    } else {
      _dio.options.headers.remove("Content-Type");
    }
  }

  @override
  Future<ApiResult<T>> _handleRequest<T>({
    required Future<Response<dynamic>> Function() request,
    T Function(Map<String, dynamic>)? parser,
    bool showLoading = false,
  }) async {
    if (showLoading) CustomLoading.show();
    if (!await networkInfo.isConnected) {
      if (showLoading) CustomLoading.dismiss();
      return ApiResult.failure(NoInternetFailure());
    }

    try {
      final response = await request();
      if (showLoading) CustomLoading.dismiss();

      if (parser != null) {
        var data = response.data;
        if (data is String && data.isNotEmpty) {
          try {
            data = jsonDecode(data);
          } catch (e) {
            // Parser failure is returned through the existing failure path.
          }
        }
        return ApiResult.success(
          parser(data as Map<String, dynamic>),
          headers: _responseHeaders(response),
        );
      }
      return ApiResult.success(
        response.data as T,
        headers: _responseHeaders(response),
      );
    } catch (e) {
      if (showLoading) CustomLoading.dismiss();
      if (e is DioException) {
        return ApiResult.failure(ErrorHandler.handleDioException(e));
      }
      return ApiResult.failure(
        UnknownFailure(
          message: e.toString(),
          originalError: e,
          stackTrace: StackTrace.current,
        ),
      );
    }
  }

  Map<String, String> _responseHeaders(Response<dynamic> response) => {
    for (final entry in response.headers.map.entries)
      entry.key.toLowerCase(): entry.value.join(','),
  };
}

part of 'dio_consumer.dart';

mixin DioConsumerRequestMethods implements ApiConsumer {
  Dio get _dio;

  void _updateHeaders({required String method, bool isFile = false});

  Future<ApiResult<T>> _handleRequest<T>({
    required Future<Response<dynamic>> Function() request,
    T Function(Map<String, dynamic>)? parser,
    bool showLoading = false,
  });

  @override
  Future<ApiResult<T>> get<T>({
    required String path,
    Map<String, dynamic>? queryParameters,
    Map<String, dynamic>? headers,
    T Function(Map<String, dynamic>)? parser,
    bool showLoading = false,
    CustomerRequestIdentity? customerIdentity,
  }) {
    _updateHeaders(method: 'GET');
    final mergedHeaders = <String, dynamic>{
      ..._dio.options.headers,
      if (headers != null) ...headers,
    };
    return _handleRequest<T>(
      request: () => _dio.get(
        path,
        queryParameters: queryParameters,
        options: Options(
          headers: mergedHeaders,
          extra: _identityExtra(customerIdentity),
        ),
      ),
      parser: parser,
      showLoading: showLoading,
    );
  }

  @override
  Future<ApiResult<T>> post<T>({
    required String path,
    Map<String, dynamic>? body,
    Map<String, dynamic>? queryParameters,
    Map<String, dynamic>? headers,
    T Function(Map<String, dynamic>)? parser,
    bool isFormData = false,
    bool showLoading = false,
    CustomerRequestIdentity? customerIdentity,
  }) {
    _updateHeaders(method: 'POST', isFile: isFormData);
    return _handleRequest<T>(
      request: () => _dio.post(
        path,
        data: isFormData ? FormData.fromMap(body ?? {}) : body,
        queryParameters: queryParameters,
        options: Options(
          headers: headers,
          extra: _identityExtra(customerIdentity),
        ),
      ),
      parser: parser,
      showLoading: showLoading,
    );
  }

  @override
  Future<ApiResult<T>> put<T>({
    required String path,
    Map<String, dynamic>? body,
    Map<String, dynamic>? queryParameters,
    Map<String, dynamic>? headers,
    T Function(Map<String, dynamic>)? parser,
    bool isFormData = false,
    bool showLoading = false,
    CustomerRequestIdentity? customerIdentity,
  }) {
    _updateHeaders(method: 'PUT', isFile: isFormData);
    return _handleRequest<T>(
      request: () => _dio.put(
        path,
        data: isFormData ? FormData.fromMap(body ?? {}) : body,
        queryParameters: queryParameters,
        options: Options(
          headers: headers,
          extra: _identityExtra(customerIdentity),
        ),
      ),
      parser: parser,
      showLoading: showLoading,
    );
  }

  @override
  Future<ApiResult<T>> patch<T>({
    required String path,
    Map<String, dynamic>? body,
    Map<String, dynamic>? queryParameters,
    Map<String, dynamic>? headers,
    T Function(Map<String, dynamic>)? parser,
    bool isFormData = false,
    bool showLoading = false,
    CustomerRequestIdentity? customerIdentity,
  }) {
    _updateHeaders(method: 'PATCH', isFile: isFormData);
    return _handleRequest<T>(
      request: () => _dio.patch(
        path,
        data: isFormData ? FormData.fromMap(body ?? {}) : body,
        queryParameters: queryParameters,
        options: Options(
          headers: headers,
          extra: _identityExtra(customerIdentity),
        ),
      ),
      parser: parser,
      showLoading: showLoading,
    );
  }

  @override
  Future<ApiResult<T>> delete<T>({
    required String path,
    Map<String, dynamic>? queryParameters,
    Map<String, dynamic>? headers,
    T Function(Map<String, dynamic>)? parser,
    bool showLoading = false,
    CustomerRequestIdentity? customerIdentity,
  }) {
    _updateHeaders(method: 'DELETE');
    return _handleRequest<T>(
      request: () => _dio.delete(
        path,
        queryParameters: queryParameters,
        options: Options(
          headers: headers,
          extra: _identityExtra(customerIdentity),
        ),
      ),
      parser: parser,
      showLoading: showLoading,
    );
  }

  @override
  Future<ApiResult<T>> uploadFile<T>({
    required String path,
    required Map<String, dynamic> data,
    Map<String, dynamic>? queryParameters,
    Map<String, dynamic>? headers,
    T Function(Map<String, dynamic>)? parser,
    void Function(int sent, int total)? onProgress,
    bool showLoading = false,
    CustomerRequestIdentity? customerIdentity,
  }) {
    _updateHeaders(method: 'POST', isFile: true);
    return _handleRequest<T>(
      request: () => _dio.post(
        path,
        data: FormData.fromMap(data),
        queryParameters: queryParameters,
        options: Options(
          headers: headers,
          extra: _identityExtra(customerIdentity),
        ),
        onSendProgress: onProgress,
      ),
      parser: parser,
      showLoading: showLoading,
    );
  }

  @override
  Future<ApiResult<String>> downloadFile({
    required String path,
    required String savePath,
    Map<String, dynamic>? queryParameters,
    Map<String, dynamic>? headers,
    void Function(int received, int total)? onProgress,
    bool showLoading = false,
    CustomerRequestIdentity? customerIdentity,
  }) async {
    if (showLoading) CustomLoading.show();
    try {
      _updateHeaders(method: 'GET');
      await _dio.download(
        path,
        savePath,
        queryParameters: queryParameters,
        options: Options(
          headers: headers,
          extra: _identityExtra(customerIdentity),
        ),
        onReceiveProgress: onProgress,
      );
      if (showLoading) CustomLoading.dismiss();
      return ApiResult.success(savePath);
    } on DioException catch (e) {
      if (showLoading) CustomLoading.dismiss();
      return ApiResult.failure(ErrorHandler.handleDioException(e));
    } catch (e, stackTrace) {
      if (showLoading) CustomLoading.dismiss();
      return ApiResult.failure(
        UnknownFailure(
          message: e.toString(),
          originalError: e,
          stackTrace: stackTrace,
        ),
      );
    }
  }

  Map<String, dynamic> _identityExtra(CustomerRequestIdentity? identity) =>
      identity == null ? const {} : {'customerRequestIdentity': identity};
}

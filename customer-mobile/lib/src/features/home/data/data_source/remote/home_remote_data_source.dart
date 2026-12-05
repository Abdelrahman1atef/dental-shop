import 'package:dartz/dartz.dart';

import '../../../../../../core/error/result_extensions.dart';
import '../../../../../../core/network/interfaces/api_consumer.dart';
import '../../model/responses/home_response.dart';
import '../home_data_source.dart';
import 'endpoints.dart';

class HomeRemoteDataSourceImpl implements HomeDataSource {
  final ApiConsumer _apiConsumer;

  HomeRemoteDataSourceImpl({required ApiConsumer apiConsumer})
    : _apiConsumer = apiConsumer;

  @override
  Future<Result<HomeResponse>> getHomeData() async {
    final result = await _apiConsumer.get<HomeResponse>(
      path: HomeEndpoints.home,
      parser: (json) => HomeResponse.fromJson(json),
    );

    return result.fold(
      onSuccess: (data) => Right(data),
      onFailure: (failure) => Left(failure),
    );
  }
}

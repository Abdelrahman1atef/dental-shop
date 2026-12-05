import '../../../../../core/cache/interfaces/cache_policy.dart';
import '../../../../../core/error/result_extensions.dart';
import '../data_source/home_data_source.dart';
import '../data_source/local/home_local_data_source.dart';
import '../model/responses/home_response.dart';
import 'home_repository.dart';

class HomeRepositoryImpl implements HomeRepository {
  final HomeDataSource _remoteDataSource;
  final HomeLocalDataSource _localDataSource;

  HomeRepositoryImpl({
    required HomeDataSource remoteDataSource,
    required HomeLocalDataSource localDataSource,
  }) : _remoteDataSource = remoteDataSource,
       _localDataSource = localDataSource;

  @override
  Stream<Result<HomeResponse>> watchHomeData() {
    return CachePolicy.cacheThenNetwork(
      cache: _localDataSource.getHomeData,
      network: _remoteDataSource.getHomeData,
      save: _localDataSource.saveHomeData,
    );
  }

  @override
  Future<Result<HomeResponse>> refreshHomeData() {
    return CachePolicy.networkOnly(
      network: _remoteDataSource.getHomeData,
      save: _localDataSource.saveHomeData,
    );
  }
}

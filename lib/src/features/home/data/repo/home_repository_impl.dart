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
  Future<Result<HomeResponse>> getHomeData() {
    return CachePolicy.networkFirst(
      network: _remoteDataSource.getHomeData,
      cache: _localDataSource.getHomeData,
      save: _localDataSource.saveHomeData,
    );
  }
}

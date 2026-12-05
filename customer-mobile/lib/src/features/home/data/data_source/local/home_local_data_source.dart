import '../../../../../../core/cache/interfaces/cache_consumer.dart';
import '../../../../../../core/cache/interfaces/cache_keys.dart';
import '../../../../../../core/error/result_extensions.dart';
import '../../model/responses/home_response.dart';

/// Local cache for the home payload — always through [CacheConsumer],
/// never raw Hive/SharedPreferences inside a feature.
abstract class HomeLocalDataSource {
  Future<Result<HomeResponse>> getHomeData();

  Future<void> saveHomeData(HomeResponse response);
}

class HomeLocalDataSourceImpl implements HomeLocalDataSource {
  final CacheConsumer _cacheConsumer;

  HomeLocalDataSourceImpl(this._cacheConsumer);

  static const Duration _maxAge = Duration(hours: 1);

  @override
  Future<Result<HomeResponse>> getHomeData() {
    return _cacheConsumer.get<HomeResponse>(
      key: CacheKeys.homeData,
      parser: (json) => HomeResponse.fromJson(json),
    );
  }

  @override
  Future<void> saveHomeData(HomeResponse response) async {
    await _cacheConsumer.put(
      key: CacheKeys.homeData,
      value: response.toJson(),
      maxAge: _maxAge,
    );
  }
}

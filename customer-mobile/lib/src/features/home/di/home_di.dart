import '../../../../core/cache/interfaces/cache_consumer.dart';
import '../../../../core/locator/service_locator.dart';
import '../../../../core/network/interfaces/api_consumer.dart';
import '../../../../core/utils/general_constants.dart';
import '../cubit/home_cubit.dart';
import '../data/data_source/home_data_source.dart';
import '../data/data_source/local/home_local_data_source.dart';
import '../data/data_source/mock_home_data_source.dart';
import '../data/data_source/remote/home_remote_data_source.dart';
import '../data/repo/home_repository.dart';
import '../data/repo/home_repository_impl.dart';

class HomeDI {
  HomeDI._();

  static void setup() {
    sl.registerLazySingleton<HomeDataSource>(
      () => GeneralConstants.useFakeData
          ? MockHomeDataSource()
          : HomeRemoteDataSourceImpl(apiConsumer: sl<ApiConsumer>()),
    );

    sl.registerLazySingleton<HomeLocalDataSource>(
      () => HomeLocalDataSourceImpl(sl<CacheConsumer>()),
    );

    sl.registerLazySingleton<HomeRepository>(
      () => HomeRepositoryImpl(
        remoteDataSource: sl<HomeDataSource>(),
        localDataSource: sl<HomeLocalDataSource>(),
      ),
    );

    sl.registerFactory<HomeCubit>(
      () => HomeCubit(repository: sl<HomeRepository>()),
    );
  }
}

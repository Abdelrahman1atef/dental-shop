import '../../../../core/locator/service_locator.dart';
import '../../../../core/network/interfaces/api_consumer.dart';
import '../../../../core/utils/general_constants.dart';
import '../cubit/auth_cubit.dart';
import '../data/data_source/auth_data_source.dart';
import '../data/data_source/mock_auth_data_source.dart';
import '../data/data_source/remote/auth_remote_data_source.dart';
import '../data/repo/auth_repository.dart';
import '../data/repo/auth_repository_impl.dart';

class AuthDI {
  AuthDI._();

  static void setup() {
    sl.registerLazySingleton<AuthDataSource>(
      () => GeneralConstants.useFakeData
          ? MockAuthDataSource()
          : AuthRemoteDataSourceImpl(apiConsumer: sl<ApiConsumer>()),
    );

    sl.registerLazySingleton<AuthRepository>(
      () => AuthRepositoryImpl(dataSource: sl<AuthDataSource>()),
    );

    sl.registerFactory<AuthCubit>(() => AuthCubit(repo: sl<AuthRepository>()));
  }
}

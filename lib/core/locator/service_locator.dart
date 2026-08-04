import 'package:get_it/get_it.dart';
import 'package:internet_connection_checker_plus/internet_connection_checker_plus.dart';

import '../network/impl/dio_consumer.dart';
import '../network/config/network_config.dart';
import '../network/interceptors/auth_interceptor.dart';
import '../network/interfaces/api_consumer.dart';
import '../network/interfaces/network_info.dart';
import '../cache/hive_service.dart';
import '../cache/cache_helper.dart';
import '../session/user_session.dart';
import '../services/pusher/pusher_service.dart';
import '../../src/features/auth/di/auth_di.dart';

import '../../src/features/intro/di/intro_di.dart';

final GetIt sl = GetIt.instance;

/// Service locator setup class
class ServiceLocator {
  /// Initialize all core services
  static Future<void> init() async {
    // Initialize Hive and Cache first
    await HiveService.init();
    await CacheHelper.init();
    await UserSession.getUser();

    // Register core services
    sl.registerLazySingleton<HiveService>(() => HiveService());

    // Register network services
    sl.registerLazySingleton<NetworkConfig>(() => NetworkConfig.development);

    sl.registerLazySingleton<AuthInterceptor>(() => AuthInterceptor());

    // Register NetworkInfo
    sl.registerLazySingleton<InternetConnection>(() => InternetConnection());
    sl.registerLazySingleton<NetworkInfo>(
      () => NetworkInfoImpl(sl<InternetConnection>()),
    );

    sl.registerLazySingleton<DioConsumer>(
      () => DioConsumer(
        config: sl<NetworkConfig>(),
        authInterceptor: sl<AuthInterceptor>(),
        networkInfo: sl<NetworkInfo>(),
      ),
    );

    sl.registerLazySingleton<ApiConsumer>(() => sl<DioConsumer>());

    // Register shared services
    sl.registerLazySingleton<PusherService>(() => PusherService());

    // Register feature services
    IntroDI.setup();
    AuthDI.setup();
  }
}

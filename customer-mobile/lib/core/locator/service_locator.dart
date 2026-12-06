import 'package:get_it/get_it.dart';
import 'package:internet_connection_checker_plus/internet_connection_checker_plus.dart';

import '../network/impl/dio_consumer.dart';
import '../network/config/network_config.dart';
import '../network/interceptors/auth_interceptor.dart';
import '../network/interfaces/api_consumer.dart';
import '../network/interfaces/network_info.dart';
import '../cache/interfaces/cache_consumer.dart';
import '../cache/storage/cache_helper.dart';
import '../cache/storage/hive_service.dart';
import '../cache/impl/app_cache_consumer.dart';
import '../session/user_session.dart';
import '../services/pusher/pusher_service.dart';
import '../../src/features/auth/di/auth_di.dart';
import '../../src/features/home/di/home_di.dart';
import '../../src/features/intro/di/intro_di.dart';

final GetIt sl = GetIt.instance;

/// Service locator setup class
class ServiceLocator {
  /// Initialize all core services
  static Future<void> init() async {
    // Initialize Hive and Cache first
    await HiveService.init();
    await CacheHelper.init();

    // Register cache services BEFORE restoring the session —
    // UserSession.getUser() reads through sl<CacheConsumer>().
    sl.registerLazySingleton<HiveService>(() => HiveService());
    sl.registerLazySingleton<CacheConsumer>(
      () => AppCacheConsumer(sl<HiveService>()),
    );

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
    HomeDI.setup();

    // Restore native Firebase state and gate private state on canonical /me.
    await UserSession.getUser();
  }
}

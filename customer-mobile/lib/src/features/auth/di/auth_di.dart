import '../../../../core/locator/service_locator.dart';
import '../../../../core/network/interfaces/api_consumer.dart';
import '../cubit/firebase_customer_auth_cubit.dart';
import '../data/repo/firebase_customer_auth_repository.dart';

class AuthDI {
  AuthDI._();

  static void setup() {
    sl.registerLazySingleton<FirebaseCustomerAuthRepository>(
      () => FirebaseCustomerAuthRepository(api: sl<ApiConsumer>()),
    );
    sl.registerFactory<FirebaseCustomerAuthCubit>(
      () => FirebaseCustomerAuthCubit(sl<FirebaseCustomerAuthRepository>()),
    );
  }
}

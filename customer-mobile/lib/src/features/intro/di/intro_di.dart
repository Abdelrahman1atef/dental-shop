import '../../../../core/locator/service_locator.dart';
import '../cubit/intro_cubit.dart';

class IntroDI {
  IntroDI._();

  static void setup() {
    sl.registerFactory<IntroCubit>(() => IntroCubit());
  }
}

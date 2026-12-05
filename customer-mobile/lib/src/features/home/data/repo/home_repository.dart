import '../../../../../core/error/result_extensions.dart';
import '../model/responses/home_response.dart';

abstract class HomeRepository {
  /// Stale-while-revalidate: emits the cached payload instantly (if any),
  /// then the fresh network payload once it arrives.
  Stream<Result<HomeResponse>> watchHomeData();

  /// Force refresh (pull-to-refresh): network only, cache updated on success.
  Future<Result<HomeResponse>> refreshHomeData();
}

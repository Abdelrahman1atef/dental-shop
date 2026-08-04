import '../../../../../core/error/result_extensions.dart';
import '../model/responses/home_response.dart';

abstract class HomeRepository {
  Future<Result<HomeResponse>> getHomeData();
}

import '../../../../../core/error/result_extensions.dart';
import '../model/responses/home_response.dart';

/// Contract for the home feature's remote data operations.
///
/// Implemented by [HomeRemoteDataSourceImpl] (real API) and
/// [MockHomeDataSource] (offline fake) — DI picks one via
/// `GeneralConstants.useFakeData`.
abstract class HomeDataSource {
  Future<Result<HomeResponse>> getHomeData();
}

import 'package:dartz/dartz.dart';

import '../../../../../core/error/result_extensions.dart';
import '../model/responses/home_response.dart';
import 'home_data_source.dart';

/// Offline fake used while `GeneralConstants.useFakeData` is true, so the
/// home screen is demoable before the backend exists.
class MockHomeDataSource implements HomeDataSource {
  static const Duration _latency = Duration(milliseconds: 700);

  @override
  Future<Result<HomeResponse>> getHomeData() async {
    await Future.delayed(_latency);

    return Right(
      HomeResponse(
        items: List.generate(
          6,
          (i) => HomeItemModel(
            id: i + 1,
            title: 'Sample service ${i + 1}',
            subtitle: 'Replace with real API data',
          ),
        ),
      ),
    );
  }
}

import 'package:flutter_bloc/flutter_bloc.dart';

import '../data/repo/home_repository.dart';
import 'home_states.dart';

class HomeCubit extends Cubit<HomeStates> {
  final HomeRepository repository;

  HomeCubit({required this.repository}) : super(HomeInitial());

  Future<void> getHomeData() async {
    emit(HomeLoading()); // visible only when no cache exists

    await for (final result in repository.watchHomeData()) {
      if (isClosed) return;
      result.fold(
        (failure) => emit(HomeError(failure.message)),
        (homeResponse) => emit(HomeSuccess(homeResponse)),
      );
    }
  }

  /// Pull-to-refresh: no loading state — the list stays visible while the
  /// fresh payload is fetched.
  Future<void> refreshHomeData() async {
    final result = await repository.refreshHomeData();
    if (isClosed) return;

    result.fold(
      (failure) => emit(HomeError(failure.message)),
      (homeResponse) => emit(HomeSuccess(homeResponse)),
    );
  }
}

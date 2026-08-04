import 'package:flutter_bloc/flutter_bloc.dart';

import '../data/repo/home_repository.dart';
import 'home_states.dart';

class HomeCubit extends Cubit<HomeStates> {
  final HomeRepository repository;

  HomeCubit({required this.repository}) : super(HomeInitial());

  Future<void> getHomeData() async {
    emit(HomeLoading());

    final result = await repository.getHomeData();

    result.fold(
      (failure) => emit(HomeError(failure.message)),
      (homeResponse) => emit(HomeSuccess(homeResponse)),
    );
  }
}

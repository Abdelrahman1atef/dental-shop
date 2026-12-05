import '../data/model/responses/home_response.dart';

abstract class HomeStates {}

class HomeInitial extends HomeStates {}

// Home data
class HomeLoading extends HomeStates {}

class HomeSuccess extends HomeStates {
  final HomeResponse homeResponse;

  HomeSuccess(this.homeResponse);
}

class HomeError extends HomeStates {
  final String message;

  HomeError(this.message);
}

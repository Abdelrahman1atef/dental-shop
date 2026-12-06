import 'package:flutter_bloc/flutter_bloc.dart';

import '../utils/log.dart';

class MyBlocObserver extends BlocObserver {
  @override
  void onCreate(BlocBase bloc) {
    super.onCreate(bloc);
    Log.debug('onCreate -- ${bloc.runtimeType}');
  }

  @override
  void onEvent(Bloc bloc, Object? event) {
    super.onEvent(bloc, event);
    Log.debug('onEvent -- ${bloc.runtimeType} -- ${event.runtimeType}');
  }

  @override
  void onChange(BlocBase bloc, Change change) {
    super.onChange(bloc, change);
    Log.debug(
      'onChange -- ${bloc.runtimeType} -- ${change.currentState.runtimeType} -> ${change.nextState.runtimeType}',
    );
  }

  @override
  void onTransition(Bloc bloc, Transition transition) {
    super.onTransition(bloc, transition);
    Log.debug(
      'onTransition -- ${bloc.runtimeType} -- ${transition.event.runtimeType}',
    );
  }

  @override
  void onError(BlocBase bloc, Object error, StackTrace stackTrace) {
    Log.error('onError -- ${bloc.runtimeType} -- ${error.runtimeType}');
    super.onError(bloc, error, stackTrace);
  }

  @override
  void onClose(BlocBase bloc) {
    Log.debug('onClose -- ${bloc.runtimeType}');
    super.onClose(bloc);
  }
}

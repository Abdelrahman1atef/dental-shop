import 'dart:async';

/// Serializes native Firebase identity mutations shared by all auth Cubits.
class CustomerProviderTransitionQueue {
  CustomerProviderTransitionQueue._();

  static final shared = CustomerProviderTransitionQueue._();

  Future<void> _tail = Future<void>.value();

  Future<T> run<T>({
    required bool Function() isCurrent,
    required Future<T> Function() operation,
  }) async {
    final previous = _tail;
    final release = Completer<void>();
    _tail = release.future;
    await previous.catchError((Object _) {});
    try {
      if (!isCurrent()) {
        throw const FormatException('The customer identity changed.');
      }
      final result = await operation();
      if (!isCurrent()) {
        throw const FormatException('The customer identity changed.');
      }
      return result;
    } finally {
      release.complete();
    }
  }
}

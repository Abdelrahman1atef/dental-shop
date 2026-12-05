import 'package:dartz/dartz.dart';

import 'failures.dart';

/// Feature-layer result type: data sources, repositories, and cubits all
/// speak [Result]; [ApiResult] exists only at the ApiConsumer boundary.
typedef Result<T> = Either<Failure, T>;

/// Convenience helpers on top of dartz's [Either].
extension ResultExtensions<T> on Result<T> {
  bool get isSuccess => isRight();

  bool get isFailure => isLeft();

  /// The success value, or null when this is a failure.
  T? get successValue => fold((_) => null, (data) => data);

  /// The failure, or null when this is a success.
  Failure? get failureValue => fold((failure) => failure, (_) => null);

  /// The success value, or [fallback] when this is a failure.
  T getOrElse(T fallback) => fold((_) => fallback, (data) => data);
}

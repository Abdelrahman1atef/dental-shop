import 'package:dartz/dartz.dart';

import '../../error/failures.dart';
import '../../error/result_extensions.dart';

/// Static strategies for merging remote and cached data inside repositories.
///
/// Canonical repository usage:
///
/// ```dart
/// @override
/// Future<Result<EmployeesResponse>> getEmployees() {
///   return CachePolicy.networkFirst(
///     network: _remoteDataSource.getEmployees,
///     cache: _localDataSource.getEmployees,
///     save: _localDataSource.saveEmployees,
///   );
/// }
/// ```
abstract class CachePolicy {
  CachePolicy._();

  /// Try the network first; on success persist via [save] and return it.
  /// On network failure fall back to [cache]; if the cache also misses,
  /// return the ORIGINAL network failure.
  static Future<Result<T>> networkFirst<T>({
    required Future<Result<T>> Function() network,
    required Future<Result<T>> Function() cache,
    Future<void> Function(T data)? save,
  }) async {
    final networkResult = await network();

    return networkResult.fold(
      (networkFailure) async {
        final cachedResult = await cache();
        return cachedResult.isRight()
            ? cachedResult
            : Left<Failure, T>(networkFailure);
      },
      (data) async {
        await save?.call(data);
        return Right<Failure, T>(data);
      },
    );
  }

  /// Try the cache first; on a cache miss fall back to [network], persisting
  /// a network success via [save]. A network failure is returned as-is.
  static Future<Result<T>> cacheFirst<T>({
    required Future<Result<T>> Function() cache,
    required Future<Result<T>> Function() network,
    Future<void> Function(T data)? save,
  }) async {
    final cachedResult = await cache();
    if (cachedResult.isRight()) return cachedResult;

    final networkResult = await network();

    return networkResult.fold((failure) async => Left<Failure, T>(failure), (
      data,
    ) async {
      await save?.call(data);
      return Right<Failure, T>(data);
    });
  }
}

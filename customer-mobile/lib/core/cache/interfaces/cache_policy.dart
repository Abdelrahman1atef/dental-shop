import 'package:dartz/dartz.dart';

import '../../error/failures.dart';
import '../../error/result_extensions.dart';

/// Static strategies for merging remote and cached data inside repositories.
///
/// Scenario → policy:
///
/// | Scenario | Policy | Returns |
/// |---|---|---|
/// | Fresh data required, cache as offline fallback | [networkFirst] | Future |
/// | Valid cache skips the network entirely | [cacheFirst] | Future |
/// | Instant cache, silent background refresh (SWR) | [cacheThenNetwork] | Stream |
/// | Force refresh (pull-to-refresh), always persist | [networkOnly] | Future |
/// | Offline mode / read stored value only | [cacheOnly] | Future |
///
/// Expiry (TTL via `maxAge`) and invalidation (`delete`/`clear`) are the
/// `CacheConsumer`'s job, not a policy.
///
/// Canonical Future-policy usage:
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
///
/// Canonical Stream-policy (SWR) usage — repository exposes `watchX()` and
/// the cubit consumes it with `await for` + an `isClosed` guard:
///
/// ```dart
/// Future<void> getEmployees() async {
///   emit(EmployeesLoading()); // visible only when no cache exists
///
///   await for (final result in repository.watchEmployees()) {
///     if (isClosed) return;
///     result.fold(
///       (failure) => emit(EmployeesError(failure.message)),
///       (employees) => emit(EmployeesSuccess(employees)),
///     );
///   }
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

    return networkOnly(network: network, save: save);
  }

  /// Stale-while-revalidate: emit the cached value immediately (if any),
  /// then fetch from the network, persist via [save], and emit the fresh
  /// value — the UI updates silently, no loading state in between.
  ///
  /// Emissions: cache hit + network ok → 2 (cached, fresh); cache hit +
  /// network fail → 1 (cached only — the refresh failure is silent); cache
  /// miss + network ok → 1 (fresh); cache miss + network fail → 1 (failure).
  static Stream<Result<T>> cacheThenNetwork<T>({
    required Future<Result<T>> Function() cache,
    required Future<Result<T>> Function() network,
    Future<void> Function(T data)? save,
  }) async* {
    final cachedResult = await cache();
    final bool hasCache = cachedResult.isRight();
    if (hasCache) yield cachedResult;

    final networkResult = await network();
    if (networkResult.isRight()) {
      await save?.call(networkResult.successValue as T);
      yield networkResult;
    } else if (!hasCache) {
      yield networkResult;
    }
    // Cache was shown and the refresh failed: stay silent — the user keeps
    // seeing the cached data.
  }

  /// Always hit the network (pull-to-refresh / force refresh), persisting a
  /// success via [save]. The cache is never read.
  static Future<Result<T>> networkOnly<T>({
    required Future<Result<T>> Function() network,
    Future<void> Function(T data)? save,
  }) async {
    final networkResult = await network();

    return networkResult.fold((failure) async => Left<Failure, T>(failure), (
      data,
    ) async {
      await save?.call(data);
      return Right<Failure, T>(data);
    });
  }

  /// Read the stored value only — offline mode. Thin passthrough kept for
  /// symmetry so repository call sites read as a policy choice.
  static Future<Result<T>> cacheOnly<T>({
    required Future<Result<T>> Function() cache,
  }) {
    return cache();
  }
}

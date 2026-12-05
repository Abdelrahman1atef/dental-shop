import '../../error/result_extensions.dart';

/// Abstract cache consumer interface — the ONLY entry point for asynchronous
/// local storage. All cache implementations should implement this interface.
///
/// Feature local data sources depend on this contract (never on Hive,
/// SharedPreferences, or SecureStorage directly), mirroring how remote data
/// sources depend on `ApiConsumer`.
///
/// [CacheHelper] remains ONLY for synchronous startup flags that must be read
/// before `runApp` (language, onboarding, isLoggedIn). Everything else goes
/// through this contract.
abstract class CacheConsumer {
  /// Read a single value.
  ///
  /// Pass a [parser] to map a stored `Map` back into a model; without it the
  /// stored primitive is cast to [T]. Set [secure] to read from secure
  /// storage instead of the regular cache.
  Future<Result<T>> get<T>({
    required String key,
    T Function(Map<String, dynamic> json)? parser,
    bool secure = false,
  });

  /// Read a list of models, mapping every stored map through [parser].
  Future<Result<List<T>>> getList<T>({
    required String key,
    required T Function(Map<String, dynamic> json) parser,
  });

  /// Write a value.
  ///
  /// [value] may be a primitive, a `Map` (`model.toJson()`), or a `List` of
  /// maps. [maxAge] sets an optional TTL after which the entry expires.
  /// Set [secure] to route the value to secure storage (no TTL support).
  Future<Result<void>> put({
    required String key,
    required Object? value,
    Duration? maxAge,
    bool secure = false,
  });

  /// Delete a single entry.
  Future<Result<void>> delete(String key, {bool secure = false});

  /// Clear the whole cache; [includeSecure] also wipes secure storage.
  Future<Result<void>> clear({bool includeSecure = false});

  /// Whether a non-expired entry exists for [key].
  Future<bool> containsKey(String key, {bool secure = false});
}

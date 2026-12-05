/// Central registry of cache keys — mirrors the endpoints-file pattern:
/// call sites never hardcode key strings, they reference these constants.
abstract class CacheKeys {
  CacheKeys._();

  /// Persisted user payload (auth response map).
  static const String userData = 'user_data';

  /// Access token — always stored with `secure: true`.
  static const String authToken = 'auth_token';

  /// Cached home payload (example feature).
  static const String homeData = 'home_data';
}

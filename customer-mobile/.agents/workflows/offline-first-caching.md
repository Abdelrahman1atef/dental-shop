# Offline-First Caching with ConnectivityCubit + Hive

> **Pattern**: Connectivity-Aware Repository — the Repository checks real network status via a shared `ConnectivityCubit` **before** calling the API, and falls back to a Hive-backed local cache on both the offline path and the API-failure path. The Cubit stays thin; the only cache-aware layer is the Repository + LocalDataSource.

This is the pattern actually implemented and validated across all 23 feature repos in the Gawda app (branch `app_caching`). It differs from a generic TTL/in-memory cache: it is driven by **real connectivity state**, persists to disk via **Hive**, and is tuned so the offline experience is instant (no waiting on a timeout) and the online experience always prefers fresh data.

---

## 1. Overview & Goals

| Concern | Solution |
|:---|:---|
| **No hanging on dead network** | Repo checks `ConnectivityCubit.isOnline` *before* calling the API — offline means an instant cache lookup, never a 10s timeout wait. |
| **Instant offline UX** | If offline and cache exists → return cached data immediately, no spinner. |
| **Always prefer fresh data when online** | If online, always call the API first; only fall back to cache if the API call itself fails (5xx, timeout, etc.). |
| **Persist across restarts** | Cache lives in Hive (`LocalConsumer`), not memory — survives app kill/relaunch, which matters because connectivity loss usually means the user reopens the app later. |
| **Correct error messaging** | Cache-miss-while-offline on a **read** returns `CacheFailure` (generic "something's missing" message), not `NoInternetFailure` (reserved for **write/action** operations where "you need internet for this" is the correct message). |
| **Auto-heal on reconnect** | Cubits for actively-viewed screens subscribe to `ConnectivityCubit.stream` and silently refetch the moment connectivity returns. |
| **Skip login screen offline** | The last authenticated role is persisted so a returning user with no internet and no cached profile still lands on their home screen instead of being logged out. |
| **Debuggable** | Every cache decision point (`isOnline`, `HIT`, `MISS`, `API success → caching`, `API failed → fallback`) is logged with a consistent `[CACHE] [RepoName] [methodName]` tag so the whole flow is visible in `flutter logs`. |

---

## 2. Architecture — Where Each Piece Lives

```
lib/core/
├── general/
│   ├── connectivity_cubit.dart      ← Global singleton: real connectivity check + live stream
│   └── connectivity_state.dart      ← ConnectivityOnline / ConnectivityOffline
├── cache/
│   ├── hive_service.dart            ← Raw Hive box open/get/put/delete
│   └── local_consumer.dart          ← Generic key→JSON cache on top of Hive, with HIT/MISS logging
├── error/failures/
│   └── failure_types.dart           ← NoInternetFailure, CacheFailure, ServerFailure, etc.
└── locator/
    └── service_locator.dart         ← Registers InternetConnection → ConnectivityCubit → awaits init()

lib/src/features/<feature_name>/
├── cubit/
│   └── feature_cubit.dart           ← Optionally subscribes to ConnectivityCubit.stream for auto-refresh
├── data/
│   ├── data_source/
│   │   ├── feature_remote_data_source.dart   ← Pure API calls (unchanged)
│   │   └── feature_local_data_source.dart    ← Thin wrapper over LocalConsumer, keyed by userId
│   └── repo/
│       └── feature_repo.dart        ← Connectivity-aware orchestrator (the core of this pattern)
├── di/
│   └── feature_di.dart              ← Injects ConnectivityCubit into the repo (and cubit, if auto-refresh)
└── presentation/sections/
    └── feature_section.dart         ← Must handle the Error state BEFORE any dummy/skeleton fallback
```

### Dependency Flow

```
Cubit → Repository → ConnectivityCubit.isOnline (read-only check)
                   → RemoteDataSource (API)
                   → LocalDataSource   (Hive cache, via LocalConsumer)
```

> **Key principle**: the Repository is the only place that knows about connectivity and caching. The Cubit just calls `repo.getX()` and reacts to `ApiResult.success`/`failure` exactly as it always did — except it may *optionally* also listen to `ConnectivityCubit` to know when to proactively refetch.

---

## 3. Layer Responsibilities

| Layer | Knows About Cache/Connectivity? | Responsibility |
|:---|:---|:---|
| **Cubit** | Only if it wants auto-refresh-on-reconnect | Calls `repo.getX()`, emits states. Optionally subscribes to `ConnectivityCubit.stream` for `Offline → Online` transitions. |
| **Repository** | ✅ Yes (orchestrator) | Checks `connectivityCubit.isOnline`; decides cache-first (offline) vs API-first-with-cache-fallback (online). |
| **RemoteDataSource** | ❌ No | Pure API calls via `ApiConsumer`. Unchanged from a non-offline-first feature. |
| **LocalDataSource** | ✅ Yes (storage) | Thin, feature-specific wrapper: builds cache keys, serializes/deserializes via `local.put`/`local.get`. |
| **ConnectivityCubit** | N/A — it *is* the source of truth | Global singleton. Real check on boot (`init()`), live updates via `internet_connection_checker_plus`. |

---

## 4. Step-by-Step Implementation

### Step 1 — LocalDataSource: thin wrapper over `LocalConsumer`

`LocalConsumer` (already exists at `lib/core/cache/local_consumer.dart`) is a generic Hive-backed `Map<String, dynamic>` store with `put`/`get`/`remove`/`removeByPrefix`. Each feature's `LocalDataSource` just picks a key scheme and (de)serializes its model:

```dart
// data/data_source/feature_local_data_source.dart
import 'package:gawda/core/cache/local_consumer.dart';
import '../model/feature_model.dart';

class FeatureLocalDataSource {
  final LocalConsumer local;

  FeatureLocalDataSource({required this.local});

  String _key(String userId) => '$userId:feature_name';

  Future<void> cacheData(String userId, FeatureModel data) =>
      local.put(_key(userId), data.toJson());

  Future<FeatureModel?> getCachedData(String userId) async {
    final json = await local.get(_key(userId));
    if (json == null) return null;
    return FeatureModel.fromJson(json);
  }

  Future<void> invalidate(String userId) =>
      local.removeByPrefix(_key(userId));
}
```

Rules:
- **Always scope the key by `userId`** (`UserSession.userId?.toString() ?? 'guest'`) so cached data never leaks across accounts on a shared device.
- For sub-resources (e.g. one order's detail, one elevator's checklist), extend the key: `'$userId:client_orders:$orderId'`.
- `LocalConsumer.put()` stores a `{'data': ..., 'cached_at': ...}` envelope automatically — you don't need to track freshness yourself unless the feature needs a TTL (most don't; the connectivity check is the freshness signal, not a timer).

---

### Step 2 — Repository: the connectivity-aware orchestrator

This is the core of the pattern. Every one of the 23 repos in this app follows this exact shape:

```dart
// data/repo/feature_repo.dart
import 'package:flutter/foundation.dart';
import 'package:gawda/core/error/failures.dart';
import 'package:gawda/core/general/connectivity_cubit.dart';
import 'package:gawda/core/network/interfaces/api_result.dart';
import 'package:gawda/core/session/user_session.dart';
import '../data_source/feature_local_data_source.dart';
import '../data_source/feature_remote_data_source.dart';
import '../model/feature_model.dart';

abstract class FeatureRepo {
  Future<ApiResult<FeatureModel>> getData();
}

class FeatureRepoImpl implements FeatureRepo {
  final FeatureRemoteDataSource remoteDataSource;
  final FeatureLocalDataSource localDataSource;
  final ConnectivityCubit connectivityCubit;

  FeatureRepoImpl({
    required this.remoteDataSource,
    required this.localDataSource,
    required this.connectivityCubit,
  });

  @override
  Future<ApiResult<FeatureModel>> getData() async {
    final userId = UserSession.userId?.toString() ?? 'guest';
    debugPrint('[CACHE] [FeatureRepo] [getData] isOnline=${connectivityCubit.isOnline} → cache lookup (key=$userId:feature_name)');

    // ─── OFFLINE: cache-only, no API call, no timeout wait ───
    if (!connectivityCubit.isOnline) {
      final cached = await localDataSource.getCachedData(userId);
      if (cached != null) {
        debugPrint('[CACHE] [FeatureRepo] [getData] ✔ HIT → returning cached data');
        return ApiResult.success(cached);
      }
      debugPrint('[CACHE] [FeatureRepo] [getData] ✖ MISS → returning CacheFailure');
      return ApiResult.failure(CacheFailure());
    }

    // ─── ONLINE: API-first, cache is only a fallback ───
    final result = await remoteDataSource.getData();
    return result.fold(
      onSuccess: (data) async {
        debugPrint('[CACHE] [FeatureRepo] [getData] ✔ API success → caching...');
        await localDataSource.cacheData(userId, data);
        return ApiResult.success(data);
      },
      onFailure: (failure) async {
        debugPrint('[CACHE] [FeatureRepo] [getData] ✖ API failed (${failure.runtimeType}) → fallback...');
        final cached = await localDataSource.getCachedData(userId);
        if (cached != null) {
          debugPrint('[CACHE] [FeatureRepo] [getData] ✔ fallback HIT → returning cached data');
          return ApiResult.success(cached);
        }
        debugPrint('[CACHE] [FeatureRepo] [getData] ✖ fallback MISS → returning failure');
        return ApiResult.failure(failure);
      },
    );
  }
}
```

### The Two Branches (Repository Logic)

| Branch | Condition | Behavior |
|:---|:---|:---|
| **Offline** | `!connectivityCubit.isOnline` | Skip the API entirely. Cache hit → instant success. Cache miss → `CacheFailure()` (never `NoInternetFailure` for a read). |
| **Online** | `connectivityCubit.isOnline` | Call the API. Success → cache + return. Failure (5xx, timeout, parse error) → try cache as a fallback; if that also misses, return the original `failure` untouched so the UI shows the real error. |

### `NoInternetFailure` vs `CacheFailure` — pick correctly

This distinction was a real bug we fixed: originally every offline path returned `NoInternetFailure`, which produces a "no internet connection" / wifi-off message even for read screens that simply had nothing cached yet (confusing — the user *does* have internet in some other case, or doesn't care that they're offline, they just see an odd empty state).

| Operation type | Offline, no cache → | Reasoning |
|:---|:---|:---|
| **Read** (`getX`, `fetchX`, list/detail screens) | `CacheFailure()` | Generic "couldn't load" message — same UX as any other failure, shown via the normal error widget. |
| **Write/action** (`login`, `submit`, `createX`, `deleteX`, `sendMessage`) | `NoInternetFailure()` | The user is trying to *do* something that genuinely requires a live connection — "no internet" is the correct, actionable message here. |

Don't blanket-change every `NoInternetFailure` in a repo — only the ones on **read/cache-miss** paths.

---

### Step 3 — RemoteDataSource: unchanged

The remote data source is untouched by this pattern — it's pure API calls via `ApiConsumer`, exactly as in a non-offline-first feature. The Repository is the only thing that decides whether to call it.

---

### Step 4 — DI: inject `ConnectivityCubit` into the repo

```dart
// di/feature_di.dart
sl.registerLazySingleton<FeatureLocalDataSource>(
  () => FeatureLocalDataSource(local: sl<LocalConsumer>()),
);

sl.registerLazySingleton<FeatureRepo>(
  () => FeatureRepoImpl(
    remoteDataSource: sl<FeatureRemoteDataSource>(),
    localDataSource: sl<FeatureLocalDataSource>(),
    connectivityCubit: sl<ConnectivityCubit>(),
  ),
);
```

`ConnectivityCubit` is already a global `lazySingleton` registered once in `service_locator.dart` — every repo shares the same instance and the same live connectivity state.

---

### Step 5 — Cubit: usually unchanged, optionally auto-refreshes on reconnect

For most screens, **the Cubit needs zero changes** — it already does `emit(Loading()); final result = await repo.getX(); result.fold(...)`, and the Repository transparently handles online/offline/cache underneath.

For screens the user is likely to be *staring at* when connectivity returns (home dashboards, lists, notifications), add auto-refresh:

```dart
import 'dart:async';
import 'package:gawda/core/general/connectivity_cubit.dart';
import 'package:gawda/core/general/connectivity_state.dart';

class FeatureCubit extends Cubit<FeatureState> {
  final FeatureRepo repo;
  final ConnectivityCubit connectivityCubit;
  StreamSubscription? _connectivitySub;

  FeatureCubit(this.repo, this.connectivityCubit) : super(const FeatureInitial()) {
    _connectivitySub = connectivityCubit.stream
        .where((s) => s is ConnectivityOnline)
        .listen((_) => loadData());
  }

  Future<void> loadData() async {
    if (isClosed) return;
    emit(const FeatureLoading());
    final result = await repo.getData();
    if (isClosed) return;
    result.fold(
      onSuccess: (data) => emit(FeatureSuccess(data)),
      onFailure: (failure) => emit(FeatureError(failure.message)),
    );
  }

  @override
  Future<void> close() {
    _connectivitySub?.cancel();
    return super.close();
  }
}
```

**Do NOT add this to:**
- Multi-step forms / wizards (e.g. an examination checklist, a new-request flow) — refetching on reconnect would silently wipe in-progress user input.
- Search cubits with no stored last-query — there's nothing meaningful to refetch.
- Sequential flows (auth/OTP) — could interrupt a step mid-flow.

**For paginated lists**, call the existing `refresh()`/`pagingController.refresh()` method instead of the raw load method, so page state resets cleanly instead of double-appending.

**For cubits with a static in-memory cache of their own** (e.g. a profile cubit caching the last-fetched model to avoid redundant calls), the reconnect refetch must pass a `forceRefresh: true`-style flag — otherwise it just returns its own stale in-memory copy and never reaches the Repository at all.

---

## 5. Bootstrap: `ConnectivityCubit` must be real and ready before anything else runs

Two bugs we hit and fixed, both about *when* connectivity is known:

### 5.1 — Real check on startup, not just the default state

```dart
// lib/core/general/connectivity_cubit.dart
class ConnectivityCubit extends Cubit<ConnectivityState> {
  final InternetConnection _connectionChecker;
  StreamSubscription? _subscription;

  ConnectivityCubit(this._connectionChecker) : super(const ConnectivityOnline()) {
    _monitor();
  }

  /// Must be awaited before any feature code reads `isOnline` — the Cubit's
  /// initial state defaults to Online, so without this the very first repo
  /// call after a cold start on a genuinely offline device would try (and
  /// wait out the timeout on) an API call it should have skipped.
  Future<void> init() async {
    final isConnected = await _connectionChecker.hasInternetAccess;
    debugPrint('[NET] [ConnectivityCubit] [init] Real connectivity check: $isConnected');
    if (!isClosed && !isConnected) emit(const ConnectivityOffline());
  }

  void _monitor() {
    _subscription = _connectionChecker.onStatusChange.listen((status) {
      debugPrint('[NET] [ConnectivityCubit] [_monitor] Status: ${status == InternetStatus.connected ? "CONNECTED" : "DISCONNECTED"}');
      emit(status == InternetStatus.connected
          ? const ConnectivityOnline()
          : const ConnectivityOffline());
    });
  }

  bool get isOnline => state is ConnectivityOnline;
}
```

### 5.2 — Registration order + await in `service_locator.dart`

```dart
// InternetConnection must be registered before ConnectivityCubit
sl.registerLazySingleton<InternetConnection>(() => InternetConnection());
sl.registerLazySingleton<ConnectivityCubit>(
  () => ConnectivityCubit(sl<InternetConnection>()),
);
await sl<ConnectivityCubit>().init();   // ← awaited BEFORE any feature DI runs

// ... only after this line: ProfileDI.setup(), ClientHomeDI.setup(), etc.
```

If any feature DI (or worse, a repo call) runs before this `await`, the very first screen after a cold, offline start will try the API and hang for the full network timeout instead of hitting the cache path instantly.

### 5.3 — Network timeouts tuned for fast offline detection

```dart
// lib/core/network/config/network_config.dart
connectTimeout: Duration(seconds: 10),   // was 30s
receiveTimeout: Duration(seconds: 10),
sendTimeout: Duration(seconds: 10),
```

```dart
// lib/core/network/interceptors/retry_interceptor.dart
// Only retry real server errors (5xx). Retrying connectionTimeout/
// connectionError/receiveTimeout just makes an offline screen wait
// even longer before falling back to cache.
```

---

## 6. Offline login continuity (auth-adjacent, but part of the same feature)

Without this, a returning user who opens the app offline gets logged out the moment their token-verification API call fails — even though they were logged in five minutes ago.

```dart
// intro_cubit.dart
Future<void> tryAutoLogin() async {
  emit(const AutoLoginChecking());
  final result = await profileRepo.getProfile();
  result.fold(
    onSuccess: (profile) {
      final role = /* derive from profile.data.type */;
      _saveLastRole(role);              // persist on every successful check
      emit(AutoLoginSuccess(role));
    },
    onFailure: (failure) {
      if (failure.isAuthError) {        // real 401/403 → must log out
        UserSession.logout();
        _clearLastRole();
        emit(const AutoLoginFailed());
        return;
      }
      // Network/cache failure while offline → trust the last known role
      final savedRole = _getLastRole();
      if (savedRole != null) {
        emit(AutoLoginSuccess(savedRole));   // skip login screen
      } else {
        UserSession.logout();
        emit(const AutoLoginFailed());
      }
    },
  );
}
```

Key rule: **only `isAuthError` (401/403) triggers logout.** Any other failure type (network, cache-miss, 5xx) falls back to the saved role instead of forcing re-authentication.

---

## 7. Presentation Layer: don't let placeholder data hide real errors

A section-level bug we found and fixed: several "content" screens (privacy policy, terms) fell back to a `.dummy` skeleton model whenever the state wasn't the exact `Loaded` type — which meant an `Error` state silently rendered fake placeholder text instead of an error message.

**Wrong** (masks the error):
```dart
builder: (context, state) {
  final policy = state is PrivacyPolicyLoaded ? state.policy : PolicyModel.dummy;
  return PrivacyPolicyContent(policy: policy, isLoading: state is Loading);
}
```

**Right** (error state handled explicitly, before any dummy fallback):
```dart
builder: (context, state) {
  if (state is MoreError) {
    return AppErrorWidget(
      message: state.message,
      onRetry: () => context.read<MoreCubit>().loadPrivacyPolicy(),
    );
  }
  final policy = state is PrivacyPolicyLoaded ? state.policy : PolicyModel.dummy;
  return PrivacyPolicyContent(policy: policy, isLoading: state is Loading);
}
```

The `.dummy` model should **only** ever be used as a `Skeletonizer` shimmer placeholder during `Loading`/`Initial`, never as an `Error` fallback.

---

## 8. Debug Logging Convention

Every cache/connectivity decision point uses a consistent tag so `flutter logs` reads as a narrative:

| Tag | Where | Example |
|:---|:---|:---|
| `[NET]` | `ConnectivityCubit` | `[NET] [ConnectivityCubit] [init] Real connectivity check: false` |
| `[LOCAL]` | `LocalConsumer` | `[LOCAL] get(key=0:client_home:dashboard) ✔ HIT` |
| `[CACHE]` | Every repo | `[CACHE] [ClientHomeRepo] [getDashboard] isOnline=false → cache lookup (key=0:client_dashboard)` |
| `[AUTH]` | `IntroCubit.tryAutoLogin` | `[AUTH] [IntroCubit] [tryAutoLogin] ✔ Saved role found: AccountRole.client → AutoLoginSuccess` |
| `[SPLASH]` | `SplashSection` | `[SPLASH] [SplashSection] [_checkAndNavigate] → home (AccountRole.client)` |

Format: `[LAYER] [ClassName] [methodName] message`. This makes it possible to `adb logcat | grep '\[CACHE\]'` and watch exactly which repos hit cache vs API in real time — this is how the whole offline flow in this app was verified end-to-end against real device logs.

---

## 9. Full File Structure Checklist

```
lib/core/
├── general/
│   ├── connectivity_cubit.dart        ← Global singleton, init() awaited at boot
│   └── connectivity_state.dart
├── cache/
│   ├── hive_service.dart
│   └── local_consumer.dart            ← Generic get/put/remove(+prefix), HIT/MISS logs
├── error/failures/failure_types.dart  ← NoInternetFailure, CacheFailure, ServerFailure...
└── locator/service_locator.dart       ← InternetConnection → ConnectivityCubit → await init()

lib/src/features/<feature_name>/
├── cubit/feature_cubit.dart           ← Unchanged, or + ConnectivityCubit auto-refresh
├── data/
│   ├── data_source/
│   │   ├── feature_remote_data_source.dart   ← Unchanged, API only
│   │   └── feature_local_data_source.dart    ← NEW: thin wrapper over LocalConsumer
│   └── repo/
│       └── feature_repo.dart          ← Connectivity-aware orchestrator (core of pattern)
├── di/feature_di.dart                 ← Injects ConnectivityCubit into the repo
└── presentation/sections/
    └── feature_section.dart           ← Error state handled before any dummy fallback
```

---

## 10. Validation Checklist

### LocalDataSource
- [ ] Wraps `LocalConsumer`, not a raw `Map` — survives app restart
- [ ] Cache key always scoped by `userId` (falls back to `'guest'`)
- [ ] Sub-resources extend the key (`$userId:feature:$resourceId`)
- [ ] Registered as `lazySingleton` in DI

### Repository
- [ ] Constructor takes `remoteDataSource`, `localDataSource`, `connectivityCubit`
- [ ] Checks `connectivityCubit.isOnline` **before** any remote call
- [ ] Offline + cache HIT → `ApiResult.success(cached)`, no API call
- [ ] Offline + cache MISS → `CacheFailure()` for reads, `NoInternetFailure()` only for writes/actions
- [ ] Online + API success → cache the result, then return success
- [ ] Online + API failure → try cache fallback; if miss, return the **original** failure (don't swallow it into a generic one)
- [ ] `debugPrint` at every branch with the `[CACHE] [RepoName] [method]` tag
- [ ] Registered as `lazySingleton` in DI, with `ConnectivityCubit` injected

### Cubit (only if adding auto-refresh)
- [ ] `ConnectivityCubit` + `StreamSubscription?` fields
- [ ] Subscribes in constructor: `.where((s) => s is ConnectivityOnline).listen((_) => reload())`
- [ ] Cancels subscription in `close()`
- [ ] For paginated screens, calls the existing `refresh()` method, not the raw page-1 loader
- [ ] For cubits with their own in-memory cache, passes `forceRefresh: true` (or equivalent) on reconnect
- [ ] **Not** added to form/wizard/sequential-flow cubits

### Presentation
- [ ] Error state (`*Error`) is checked and rendered **before** any `.dummy`/skeleton fallback
- [ ] Uses `AppErrorWidget(message: ..., onRetry: ...)` for the error state, not silent placeholder content

### Bootstrap (only needed once per app, not per feature)
- [ ] `InternetConnection` registered before `ConnectivityCubit`
- [ ] `await connectivityCubit.init()` runs before any feature DI setup
- [ ] Network timeouts are short enough (~10s) that a dead connection is detected quickly
- [ ] `RetryInterceptor` does not retry connection/timeout errors, only 5xx

---

## 11. Common Pitfalls

| Pitfall | Fix |
|:---|:---|
| Checking `connectivityCubit.isOnline` *after* already calling the API | Check must come first — otherwise offline users wait out the full network timeout for nothing. |
| Using `NoInternetFailure` for every offline path | Reserve it for writes/actions; use `CacheFailure` for read/cache-miss so the message isn't confusingly internet-specific. |
| Returning a generic failure instead of the original one when the online-path cache fallback also misses | Return the real `failure` from the API — don't mask a 500 as a cache error. |
| Adding auto-refresh-on-reconnect to a multi-step form cubit | It will silently discard the user's in-progress input the moment connectivity returns. Never do this for wizards. |
| Sections falling back to `.dummy` placeholder data on an `Error` state | Always check for the error state explicitly and show `AppErrorWidget` before considering the dummy fallback. |
| Not awaiting `ConnectivityCubit.init()` before feature DI/first repo call | First offline cold-start screen hits the full API timeout instead of the cache path. |
| Registering `ConnectivityCubit` before `InternetConnection` in the locator | `ConnectivityCubit`'s constructor needs `InternetConnection` already resolvable. |
| Forgetting to scope cache keys by `userId` | Cached data leaks between accounts on a shared/multi-login device. |
| Editing many near-identical repo files with broad find/replace and not re-reading the result | Easy to accidentally duplicate a method (happened twice in this app) — always re-read the file or run `flutter analyze` after a batch of similar edits. |
| Skipping `flutter analyze` after touching 20+ files in one pass | Duplicate definitions and unused imports only show up there — always run it as the last step. |

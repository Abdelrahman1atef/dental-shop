# Add Cached Data with Offline-First Repository

> **Pattern**: Offline-First Repository — cache logic lives in the **Data Layer** (LocalDataSource + Repository). The Cubit stays **100% cache-unaware**.

---

## 1. Overview & Goals

| Concern | Solution |
|:---|:---|
| **Avoid redundant API calls** | `LocalDataSource` returns cached data instantly when fresh (TTL: 1 minute). |
| **Keep data fresh** | After TTL expires, the Repository shows stale data and silently re-fetches (stale-while-revalidate). |
| **Preserve mutations in cache** | When the user mutates data (e.g., add to cart), the Repository updates the `LocalDataSource` cache entry. |
| **Clean Cubit** | The Cubit only calls `Repository.getData()` → emits states. It has **zero** knowledge of caching, timers, or TTLs. |
| **Full reset** | Pull-to-refresh or re-entering the screen calls `Repository.forceRefresh()` → clears cache → fresh fetch. |
| **Separation of concerns** | `RemoteDataSource` = API only. `LocalDataSource` = in-memory cache only. `Repository` = orchestrator deciding which source to use. |

---

## 2. Architecture — Where Each Piece Lives

```
lib/features/<feature_name>/
├── cubit/
│   ├── feature_cubit.dart         ← Calls repository methods, emits states (NO cache logic)
│   └── feature_states.dart        ← Single state class with copyWith + multiple StateStatus fields
├── data/
│   ├── data_source/
│   │   ├── feature_endpoints.dart
│   │   ├── feature_remote_data_source.dart   ← Pure API calls (unchanged)
│   │   └── feature_local_data_source.dart    ← In-memory cache: get/save/clear/update
│   ├── model/
│   │   └── responses/
│   │       └── feature_response.dart         ← DTO holding the data together
│   └── repo/
│       └── feature_repo.dart      ← Offline-First orchestrator: local → remote → sync
├── di/
│   └── feature_di.dart            ← GetIt registrations (includes LocalDataSource)
└── presentation/
    ├── sections/                  ← BlocConsumer, Skeletonizer, UI composition
    ├── views/                     ← BlocProvider + RefreshOnPopFromCart
    └── widgets/                   ← Pure UI
```

### Dependency Flow

```
Cubit → Repository → RemoteDataSource (API)
                   → LocalDataSource  (Cache)
```

> **Key Principle**: The Cubit calls the Repository. The Repository decides whether to use local or remote data. Neither the Cubit nor the Presentation layer knows anything about caching.

---

## 3. Layer Responsibilities

| Layer | Knows About Cache? | Responsibility |
|:---|:---|:---|
| **Cubit** | ❌ No | Calls `repo.getData()`, emits `StateStatus`. |
| **Repository** | ✅ Yes (orchestrator) | Decides: local-first? stale-while-revalidate? force-remote? |
| **RemoteDataSource** | ❌ No | Pure API calls via `ApiConsumer`. Returns parsed models. |
| **LocalDataSource** | ✅ Yes (storage) | Stores/retrieves/clears cache entries. Knows TTL. |

---

## 4. Step-by-Step Implementation

### Step 1 — Create the Cache Entry Model

Create a generic, reusable cache entry class inside `core/cache/` or keep it private within the local data source file.

**Option A — Reusable in `core/cache/cached_entry.dart`:**

```dart
class CachedEntry<T> {
  final T data;
  final DateTime fetchedAt;
  final Duration ttl;

  const CachedEntry({
    required this.data,
    required this.fetchedAt,
    this.ttl = const Duration(minutes: 1),
  });

  bool get isFresh => DateTime.now().difference(fetchedAt) < ttl;

  bool get isStale => !isFresh;
}
```

**Option B — Private inside the local data source file (simpler, feature-specific).**

---

### Step 2 — Create the Local Data Source

File: `data/data_source/feature_local_data_source.dart`

```dart
import 'package:batresia/core/cache/cached_entry.dart';
import '../model/responses/feature_response.dart';

abstract class FeatureLocalDataSource {
  /// Returns the cached entry for the given key, or null if not cached.
  CachedEntry<FeatureResponse>? get(String key);

  /// Saves a response to the cache under the given key.
  void save(String key, FeatureResponse response);

  /// Updates a specific item inside a cached entry (e.g., after add-to-cart).
  /// Returns true if the cache entry existed and was updated.
  bool updateItem(String key, int itemId, FeatureResponse Function(FeatureResponse) updater);

  /// Clears a single cache entry by key.
  void remove(String key);

  /// Clears ALL cached entries for this feature.
  void clearAll();
}

class FeatureLocalDataSourceImpl implements FeatureLocalDataSource {
  final Map<String, CachedEntry<FeatureResponse>> _cache = {};

  @override
  CachedEntry<FeatureResponse>? get(String key) => _cache[key];

  @override
  void save(String key, FeatureResponse response) {
    _cache[key] = CachedEntry(
      data: response,
      fetchedAt: DateTime.now(),
    );
  }

  @override
  bool updateItem(
    String key,
    int itemId,
    FeatureResponse Function(FeatureResponse) updater,
  ) {
    final existing = _cache[key];
    if (existing == null) return false;

    _cache[key] = CachedEntry(
      data: updater(existing.data),
      fetchedAt: existing.fetchedAt, // ← Preserve original TTL
    );
    return true;
  }

  @override
  void remove(String key) => _cache.remove(key);

  @override
  void clearAll() => _cache.clear();
}
```

### Key Design Decisions
- **In-memory `Map`** — fast, no serialization overhead. Data is ephemeral (lost on app restart), which is correct for a 1-minute TTL cache.
- **`updateItem()` preserves `fetchedAt`** — mutations do NOT extend the TTL.
- **`clearAll()`** — used on init/refresh to guarantee fresh data.
- **Interface + Impl in the same file** — follows project convention.
- **`lazySingleton` in DI** — one cache instance shared across all Cubit instances of this feature.

---

### Step 3 — Keep the Remote Data Source Unchanged

File: `data/data_source/feature_remote_data_source.dart`

The remote data source remains **exactly as-is** — pure API calls, no caching awareness:

```dart
abstract class FeatureRemoteDataSource {
  Future<List<CategoryModel>> getCategories();
  Future<FeatureResponse> getProductsAndBanners({
    int? categoryId,
    String? search,
  });
}

class FeatureRemoteDataSourceImpl implements FeatureRemoteDataSource {
  final ApiConsumer _apiConsumer;

  FeatureRemoteDataSourceImpl(this._apiConsumer);

  @override
  Future<FeatureResponse> getProductsAndBanners({
    int? categoryId,
    String? search,
  }) async {
    final result = await _apiConsumer.get<FeatureResponse>(
      path: FeatureEndpoints.products,
      queryParameters: { /* ... */ },
      parser: (json) => FeatureResponse.fromJson(ParseUtils.ensureMap(json['data'])),
    );

    return result.fold(
      onSuccess: (response) => response,
      onFailure: (failure) => throw failure,
    );
  }
}
```

> **No changes needed** — the Remote Data Source only talks to the API.

---

### Step 4 — Implement the Offline-First Repository

File: `data/repo/feature_repo.dart`

This is the **core of the pattern**. The Repository orchestrates between Local and Remote:

```dart
import 'dart:async';
import 'package:batresia/core/error/error_handler.dart';
import 'package:batresia/core/error/failures.dart';
import 'package:batresia/core/network/interfaces/api_result.dart';
import '../data_source/feature_remote_data_source.dart';
import '../data_source/feature_local_data_source.dart';
import '../model/responses/feature_response.dart';

abstract class FeatureRepository {
  /// Gets data using cache-first strategy.
  /// - Fresh cache → returns cached data (no API call).
  /// - Stale cache → returns cached data + triggers background re-fetch.
  /// - No cache → fetches from API.
  Future<ApiResult<FeatureResponse>> getProductsAndBanners({
    int? categoryId,
    String? search,
  });

  /// Forces a fresh fetch from API, ignoring cache.
  Future<ApiResult<FeatureResponse>> forceRefreshProductsAndBanners({
    int? categoryId,
    String? search,
  });

  /// Updates a cached product after a mutation (e.g., add to cart).
  void updateCachedProduct({
    required int categoryId,
    required String search,
    required int productId,
    required FeatureResponse Function(FeatureResponse) updater,
  });

  /// Clears all cached data for this feature.
  void clearCache();

  /// Gets categories (no caching needed — lightweight).
  Future<ApiResult<List<CategoryModel>>> getCategories();
}

class FeatureRepositoryImpl implements FeatureRepository {
  final FeatureRemoteDataSource _remoteDataSource;
  final FeatureLocalDataSource _localDataSource;

  FeatureRepositoryImpl(this._remoteDataSource, this._localDataSource);

  /// Builds a composite cache key from filter parameters.
  String _cacheKey(int? categoryId, String? search) =>
      '${categoryId ?? 0}_${search ?? ''}';

  @override
  Future<ApiResult<FeatureResponse>> getProductsAndBanners({
    int? categoryId,
    String? search,
  }) async {
    final key = _cacheKey(categoryId, search);
    final cached = _localDataSource.get(key);

    // Branch 1: Fresh cache → return immediately (no API call)
    if (cached != null && cached.isFresh) {
      return ApiResult.success(cached.data);
    }

    // Branch 2: Stale cache → return stale, then background re-fetch
    if (cached != null && cached.isStale) {
      // Fire background re-fetch (non-blocking)
      _backgroundRefresh(key, categoryId: categoryId, search: search);
      // Return stale data immediately
      return ApiResult.success(cached.data);
    }

    // Branch 3: No cache → fetch from remote
    return _fetchAndCache(key, categoryId: categoryId, search: search);
  }

  @override
  Future<ApiResult<FeatureResponse>> forceRefreshProductsAndBanners({
    int? categoryId,
    String? search,
  }) async {
    final key = _cacheKey(categoryId, search);
    _localDataSource.remove(key);
    return _fetchAndCache(key, categoryId: categoryId, search: search);
  }

  @override
  void updateCachedProduct({
    required int categoryId,
    required String search,
    required int productId,
    required FeatureResponse Function(FeatureResponse) updater,
  }) {
    final key = _cacheKey(categoryId, search);
    _localDataSource.updateItem(key, productId, updater);
  }

  @override
  void clearCache() => _localDataSource.clearAll();

  @override
  Future<ApiResult<List<CategoryModel>>> getCategories() async {
    try {
      final categories = await _remoteDataSource.getCategories();
      return ApiResult.success(categories);
    } catch (e, stackTrace) {
      if (e is Failure) return ApiResult.failure(e);
      return ApiResult.failure(
        ErrorHandler.handleException(e as Exception, stackTrace),
      );
    }
  }

  // ─── Private Helpers ───

  /// Fetches from remote, stores in local cache, and returns the result.
  Future<ApiResult<FeatureResponse>> _fetchAndCache(
    String key, {
    int? categoryId,
    String? search,
  }) async {
    try {
      final response = await _remoteDataSource.getProductsAndBanners(
        categoryId: categoryId,
        search: search,
      );
      _localDataSource.save(key, response);
      return ApiResult.success(response);
    } catch (e, stackTrace) {
      if (e is Failure) return ApiResult.failure(e);
      return ApiResult.failure(
        ErrorHandler.handleException(e as Exception, stackTrace),
      );
    }
  }

  /// Silently re-fetches data in the background and updates the cache.
  /// Failures are swallowed — the UI already has stale data.
  Future<void> _backgroundRefresh(
    String key, {
    int? categoryId,
    String? search,
  }) async {
    try {
      final response = await _remoteDataSource.getProductsAndBanners(
        categoryId: categoryId,
        search: search,
      );
      _localDataSource.save(key, response);
    } catch (_) {
      // Silent failure — stale data persists in UI
    }
  }
}
```

### The Three Branches (Repository Logic)

| Branch | Condition | Behavior |
|:---|:---|:---|
| **1. Fresh** | `cached != null && cached.isFresh` | Return cached data immediately. Zero API call. |
| **2. Stale** | `cached != null && cached.isStale` | Return stale data + fire background re-fetch. Silent failure if API fails. |
| **3. Miss** | `cached == null` | Fetch from API → save to cache → return. |

### Flowchart

```
Repository.getProductsAndBanners(categoryId, search)
│
├─ LocalDataSource.get(key)
│   │
│   ├── FRESH → return ApiResult.success(cached.data)
│   │
│   ├── STALE → return ApiResult.success(cached.data)
│   │           + _backgroundRefresh() (async, silent failure)
│   │
│   └── NULL  → RemoteDataSource.fetch()
│               → LocalDataSource.save()
│               → return ApiResult.success(response)
│                 OR ApiResult.failure(failure)
```

---

### Step 5 — Simplify the Cubit (Remove All Cache Logic)

File: `cubit/feature_cubit.dart`

The Cubit becomes **dramatically simpler** — no `_cache`, no `Timer`, no `_CachedEntry`, no three-branch logic:

```dart
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:batresia/core/base/state_status.dart';
import 'package:batresia/core/utils/cart_tracker.dart';
import 'package:batresia/features/cart/data/repo/cart_repository.dart';
import '../data/repo/feature_repo.dart';
import 'feature_states.dart';

class FeatureCubit extends Cubit<FeatureState> {
  final FeatureRepository _repository;
  final CartRepository _cartRepository;

  FeatureCubit(this._repository, this._cartRepository)
      : super(FeatureState.initial());

  Future<void> initFeature() async {
    CartTracker().clear();
    _repository.clearCache();

    emit(state.copyWith(
      categoriesStatus: const StateStatus.loading(),
      bannersStatus: const StateStatus.loading(),
      productsStatus: const StateStatus.loading(),
    ));

    final categoriesResult = await _repository.getCategories();

    await categoriesResult.fold(
      onSuccess: (categories) async {
        if (categories.isEmpty) {
          emit(state.copyWith(
            categoriesStatus: StateStatus.success(categories),
            bannersStatus: const StateStatus.success([]),
            productsStatus: const StateStatus.success([]),
            activeCategoryId: null,
          ));
          return;
        }

        final categoryExists = state.activeCategoryId != null &&
            categories.any((c) => c.id == state.activeCategoryId);
        final defaultCategoryId =
            categoryExists ? state.activeCategoryId! : categories.first.id;

        emit(state.copyWith(
          categoriesStatus: StateStatus.success(categories),
          activeCategoryId: defaultCategoryId,
        ));

        await getProductsAndBanners(
          categoryId: defaultCategoryId,
          search: state.searchQuery,
        );
      },
      onFailure: (failure) {
        emit(state.copyWith(
          categoriesStatus: StateStatus.error(failure.message),
          bannersStatus: StateStatus.error(failure.message),
          productsStatus: StateStatus.error(failure.message),
        ));
      },
    );
  }

  Future<void> getProductsAndBanners({
    int? categoryId,
    String? search,
  }) async {
    // Repository handles cache-first logic internally.
    // Cubit only sees: loading → success/error.
    emit(state.copyWith(
      bannersStatus: const StateStatus.loading(),
      productsStatus: const StateStatus.loading(),
    ));

    final result = await _repository.getProductsAndBanners(
      categoryId: categoryId,
      search: search,
    );

    result.fold(
      onSuccess: (response) {
        for (final p in response.products) {
          if (p.inMyCart) CartTracker().add(p.id);
        }
        emit(state.copyWith(
          bannersStatus: StateStatus.success(response.banners),
          productsStatus: StateStatus.success(response.products),
        ));
      },
      onFailure: (failure) {
        emit(state.copyWith(
          bannersStatus: StateStatus.error(failure.message),
          productsStatus: StateStatus.error(failure.message),
        ));
      },
    );
  }

  Future<void> changeCategory(int categoryId) async {
    emit(state.copyWith(activeCategoryId: categoryId));
    await getProductsAndBanners(
      categoryId: categoryId,
      search: state.searchQuery,
    );
  }

  void updatePromoSlide(int slideIndex) {
    emit(state.copyWith(activePromoSlide: slideIndex));
  }

  Future<void> searchProducts(String query) async {
    emit(state.copyWith(searchQuery: query));
    // Search always force-refreshes (bypasses cache)
    final result = await _repository.forceRefreshProductsAndBanners(
      categoryId: state.activeCategoryId,
      search: query,
    );

    result.fold(
      onSuccess: (response) {
        for (final p in response.products) {
          if (p.inMyCart) CartTracker().add(p.id);
        }
        emit(state.copyWith(
          bannersStatus: StateStatus.success(response.banners),
          productsStatus: StateStatus.success(response.products),
        ));
      },
      onFailure: (failure) {
        emit(state.copyWith(
          bannersStatus: StateStatus.error(failure.message),
          productsStatus: StateStatus.error(failure.message),
        ));
      },
    );
  }

  Future<void> addToCart(int productId) async {
    if (state.loadingItemIds.contains(productId)) return;
    emit(state.copyWith(
      loadingItemIds: {...state.loadingItemIds, productId},
      cartStatus: const StateStatus.loading(),
    ));

    final result = await _cartRepository.addToCart(
      type: 'product',
      itemId: productId,
      quantity: 1,
    );

    final remaining = Set<int>.from(state.loadingItemIds)..remove(productId);

    result.fold(
      onSuccess: (message) {
        CartTracker().add(productId);
        final currentProducts = state.productsStatus.data ?? [];
        final updatedProducts = currentProducts.map((product) {
          if (product.id == productId) {
            return product.copyWith(isAddedToCart: true);
          }
          return product;
        }).toList();

        emit(state.copyWith(
          productsStatus: StateStatus.success(updatedProducts),
          cartStatus: StateStatus.success(message),
          loadingItemIds: remaining,
        ));

        // Tell the Repository to update its cache too
        _repository.updateCachedProduct(
          categoryId: state.activeCategoryId ?? 0,
          search: state.searchQuery,
          productId: productId,
          updater: (cached) => FeatureResponse(
            products: cached.products.map((p) {
              if (p.id == productId) return p.copyWith(isAddedToCart: true);
              return p;
            }).toList(),
            banners: cached.banners,
          ),
        );
      },
      onFailure: (failure) {
        emit(state.copyWith(
          cartStatus: StateStatus.error(failure.message),
          loadingItemIds: remaining,
        ));
      },
    );
  }
}
```

### What Changed in the Cubit
| Before (Cache in Cubit) | After (Offline-First Repository) |
|:---|:---|
| `_CachedStoreEntry` class | ❌ Removed from Cubit |
| `Map<String, _CachedStoreEntry> _cache` | ❌ Removed from Cubit |
| `Timer? _cacheTimer` | ❌ Removed from Cubit |
| `_cacheKey()` method | ❌ Moved to Repository |
| Three-branch `getProductsAndBanners()` | ✅ Simple: emit loading → call repo → emit result |
| Manual cache mutation in `addToCart()` | ✅ Single call: `_repository.updateCachedProduct()` |
| `close()` cancels timer | ✅ No `close()` override needed |
| `useCache` parameter | ✅ Replaced by `repo.forceRefreshProductsAndBanners()` |

---

### Step 6 — Update Dependency Injection

File: `di/feature_di.dart`

```dart
import 'package:get_it/get_it.dart';
import 'package:batresia/features/cart/data/repo/cart_repository.dart';
import '../cubit/feature_cubit.dart';
import '../data/data_source/feature_remote_data_source.dart';
import '../data/data_source/feature_local_data_source.dart';
import '../data/repo/feature_repo.dart';

final sl = GetIt.instance;

void setupFeatureDI() {
  // Remote Data Source
  sl.registerLazySingleton<FeatureRemoteDataSource>(
    () => FeatureRemoteDataSourceImpl(sl()),
  );

  // Local Data Source — lazySingleton: ONE shared cache instance
  sl.registerLazySingleton<FeatureLocalDataSource>(
    () => FeatureLocalDataSourceImpl(),
  );

  // Repository — lazySingleton: orchestrates remote + local
  sl.registerLazySingleton<FeatureRepository>(
    () => FeatureRepositoryImpl(sl(), sl()),
  );

  // Cubit — factory: new instance per screen visit
  sl.registerFactory(
    () => FeatureCubit(sl(), sl<CartRepository>()),
  );
}
```

### DI Registration Rules

| Component | Registration | Why |
|:---|:---|:---|
| `RemoteDataSource` | `lazySingleton` | Stateless — one instance shared. |
| **`LocalDataSource`** | **`lazySingleton`** | **Cache must persist across Cubit instances** (e.g., when switching bottom nav tabs, the old Cubit is disposed but the cache survives). |
| `Repository` | `lazySingleton` | Stateless orchestrator — references the singletons above. |
| `Cubit` | `factory` | Fresh Cubit per screen visit — but it reads from the shared `LocalDataSource` via `Repository`. |

> **Critical**: `LocalDataSource` as `lazySingleton` means the cache survives Cubit disposal. When the user returns to the screen, the new Cubit gets cached data instantly via the Repository.

---

## 5. Cache Invalidation Points

| Trigger | Who Clears | How |
|:---|:---|:---|
| `initFeature()` | Cubit → `_repository.clearCache()` | Full reset on initial load |
| `RefreshIndicator` (pull-to-refresh) | Cubit → `initFeature()` → `_repository.clearCache()` | User-initiated refresh |
| `RefreshOnPopFromCart` | Cubit → `initFeature()` → `_repository.clearCache()` | Return from cart if changes occurred |
| `searchProducts()` | Cubit → `_repository.forceRefreshProductsAndBanners()` | Search must always be fresh |
| TTL expiry (1 minute) | `CachedEntry.isStale` check in Repository | Automatic — no timer needed |

> **Note**: With the Offline-First Repository, the periodic `Timer` is **no longer needed**. TTL expiry is checked lazily via `CachedEntry.isFresh` on each `get()` call. Memory cleanup happens naturally through `clearCache()` on screen init.

---

## 6. Cart Mutation Sync (Cache Consistency)

When `addToCart()` succeeds, the Cubit does **two things**:

### A. Updates the emitted state (for immediate UI feedback)
```dart
final updatedProducts = currentProducts.map((product) {
  if (product.id == productId) {
    return product.copyWith(isAddedToCart: true);
  }
  return product;
}).toList();
emit(state.copyWith(productsStatus: StateStatus.success(updatedProducts)));
```

### B. Tells the Repository to update the cache
```dart
_repository.updateCachedProduct(
  categoryId: state.activeCategoryId ?? 0,
  search: state.searchQuery,
  productId: productId,
  updater: (cached) => FeatureResponse(
    products: cached.products.map((p) {
      if (p.id == productId) return p.copyWith(isAddedToCart: true);
      return p;
    }).toList(),
    banners: cached.banners,
  ),
);
```

> **Critical**: The `updater` function receives the cached `FeatureResponse` and returns a new one with the mutation applied. The `LocalDataSource.updateItem()` preserves the original `fetchedAt` — mutations do NOT extend the TTL.

---

## 7. Presentation Layer (Unchanged)

The View and Section remain **exactly the same** as before. They only interact with the Cubit — they never see the Repository, LocalDataSource, or cache:

### View
```dart
class FeatureView extends StatelessWidget {
  @override
  Widget build(BuildContext context) {
    // Edge-to-edge: no SafeArea, no appBar slot (global rules §3/§14).
    // The BlocProvider lives in the feature router (global rules §8).
    return RefreshOnPopFromCart(
      onRefresh: (ctx) => ctx.read<FeatureCubit>().initFeature(),
      child: const FeatureSection(),
    );
  }
}
```

### Section
```dart
// Uses BlocConsumer as before:
// - Listens to cartStatus for snackbar feedback
// - Builds UI with Skeletonizer for loading states
// - RefreshIndicator.onRefresh → cubit.initFeature()
```

> The presentation layer is **completely decoupled** from the caching strategy. You could switch from in-memory cache to Hive/SharedPreferences/SQLite without touching a single presentation file.

---

## 8. Full File Structure Checklist

```
lib/features/<feature_name>/
├── cubit/
│   ├── feature_cubit.dart                    ← NO cache logic
│   └── feature_states.dart
├── data/
│   ├── data_source/
│   │   ├── feature_endpoints.dart
│   │   ├── feature_remote_data_source.dart   ← API only
│   │   └── feature_local_data_source.dart    ← NEW: in-memory cache
│   ├── model/
│   │   └── responses/
│   │       └── feature_response.dart
│   └── repo/
│       └── feature_repo.dart                 ← Offline-First orchestrator
├── di/
│   └── feature_di.dart                       ← Updated: registers LocalDataSource
└── presentation/
    ├── sections/ ...
    ├── views/ ...
    └── widgets/ ...

lib/core/cache/
└── cached_entry.dart                         ← NEW (optional): reusable CachedEntry<T>
```

---

## 9. Comparison: Before vs After

| Aspect | Before (Cache in Cubit) | After (Offline-First Repository) |
|:---|:---|:---|
| **Cache location** | `Map` inside Cubit | `LocalDataSource` (lazySingleton) |
| **Cache key logic** | Cubit | Repository |
| **Three-branch logic** | Cubit | Repository |
| **TTL timer** | `Timer.periodic` in Cubit | `CachedEntry.isFresh` (lazy check, no timer) |
| **Mutation sync** | Cubit mutates `_cache[key]` directly | Cubit calls `repo.updateCachedProduct()` |
| **Force refresh** | `useCache: false` parameter | `repo.forceRefreshProductsAndBanners()` |
| **Cache survives Cubit disposal** | ❌ No (factory = new cache each time) | ✅ Yes (`lazySingleton` LocalDataSource) |
| **Testability** | Hard (cache is private) | Easy (mock `LocalDataSource` interface) |
| **SOLID compliance** | ❌ Cubit has 2 responsibilities | ✅ Single responsibility per class |
| **Cubit `close()` override** | Required (cancel timer) | Not needed |

---

## 10. When to Use Hive Instead of In-Memory

The in-memory `Map` approach is ideal for **short-lived, session-scoped caches** (1–5 minute TTL). Use Hive (`HiveService`) when:

| Condition | Use In-Memory | Use Hive |
|:---|:---|:---|
| TTL ≤ 5 minutes | ✅ | ❌ Overkill |
| Data must survive app restart | ❌ | ✅ |
| Large dataset (100+ items) | ❌ Memory concern | ✅ Disk-backed |
| Offline-first (no internet) | ❌ | ✅ |
| Simple product/banner cache | ✅ | ❌ |

If using Hive, the `LocalDataSource` implementation changes to use `HiveService` instead of a `Map`, but the **interface stays the same** — that's the power of the abstraction.

```dart
class FeatureLocalDataSourceHiveImpl implements FeatureLocalDataSource {
  final HiveService _hiveService;
  static const String _boxName = 'feature_cache';

  FeatureLocalDataSourceHiveImpl(this._hiveService);

  @override
  CachedEntry<FeatureResponse>? get(String key) async {
    final raw = await _hiveService.get(_boxName, key);
    if (raw == null) return null;
    // Deserialize from stored JSON map
    return CachedEntry.fromJson(raw, FeatureResponse.fromJson);
  }

  // ... save, updateItem, remove, clearAll follow the same pattern
}
```

---

## 11. Validation Checklist

### LocalDataSource
- [ ] Interface + Impl in the same file
- [ ] `get(key)` returns `CachedEntry<T>?`
- [ ] `save(key, response)` stores with `DateTime.now()`
- [ ] `updateItem()` preserves `fetchedAt` (does NOT reset TTL)
- [ ] `clearAll()` empties the entire cache
- [ ] Registered as `lazySingleton` in DI

### Repository
- [ ] Depends on both `RemoteDataSource` and `LocalDataSource`
- [ ] `_cacheKey()` builds composite key from all filter params
- [ ] Branch 1: Fresh cache → `ApiResult.success(cached.data)` (no API call)
- [ ] Branch 2: Stale cache → `ApiResult.success(cached.data)` + `_backgroundRefresh()`
- [ ] Branch 3: Cache miss → `_fetchAndCache()` → API + save
- [ ] `forceRefreshProductsAndBanners()` → `remove(key)` + `_fetchAndCache()`
- [ ] `updateCachedProduct()` → `_localDataSource.updateItem()`
- [ ] `clearCache()` → `_localDataSource.clearAll()`
- [ ] `_backgroundRefresh()` swallows failures silently
- [ ] Registered as `lazySingleton` in DI

### Cubit
- [ ] **Zero** cache-related fields (`_cache`, `Timer`, `_CachedEntry`)
- [ ] **No** `close()` override for cache cleanup
- [ ] **No** `useCache` parameter — uses `forceRefresh` method instead
- [ ] Calls `_repository.clearCache()` in `initFeature()`
- [ ] Calls `_repository.updateCachedProduct()` after mutations
- [ ] Calls `_repository.forceRefreshProductsAndBanners()` for search
- [ ] Registered as `factory` in DI

### Presentation
- [ ] **Zero** knowledge of caching
- [ ] `RefreshOnPopFromCart.onRefresh` → `cubit.initFeature()`
- [ ] `RefreshIndicator.onRefresh` → `cubit.initFeature()`

---

## 12. Common Pitfalls

| Pitfall | Fix |
|:---|:---|
| Registering `LocalDataSource` as `factory` | Use `lazySingleton` — cache must survive Cubit disposal. |
| Resetting `fetchedAt` on mutation | Always preserve original `fetchedAt` in `updateItem()`. |
| Adding cache logic to the Cubit | All cache decisions belong in the Repository. |
| Adding cache logic to the RemoteDataSource | RemoteDataSource is API-only. Cache is LocalDataSource. |
| Forgetting `clearCache()` in `initFeature()` | Init must clear cache so pull-to-refresh fetches fresh data. |
| Showing error on stale-while-revalidate failure | `_backgroundRefresh()` must swallow failures — user has stale data. |
| Using `Timer.periodic` for TTL | Not needed — `CachedEntry.isFresh` handles TTL lazily. |
| Not syncing `CartTracker` from repository results | Always iterate products and call `CartTracker().add()` for `inMyCart: true`. |
| Putting `CachedEntry` in the model layer | `CachedEntry` is a cache concern — put it in `core/cache/` or inside the local data source file. |

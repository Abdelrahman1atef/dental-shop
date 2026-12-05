---
name: global-rule-10-data-layer
description: Load when adding or editing repositories, data sources, or any data-fetching flow — applies Global Rule 10: data-source-only I/O, repository-only merging/sync logic.
---

# Skill: Global Rule 10 — Data Layer (Repositories & Data Sources)

Source: `.agents/rules/00_global_rules.md` §10.

## The Rule

- **Data Sources only** touch the outside world: remote API calls and local database/cache
  queries live in the `data_source/` layer.
- **Repositories never** call APIs or storage — they call Data Sources and apply logic
  (mapping, merging, deduplication).
- **Data merging / syncing** (remote + local) lives in the **Repository** — the single source
  of truth for the Cubit.
- Repositories return `ApiResult<T>`.

## How to Apply

```dart
class ProductsRepositoryImpl implements ProductsRepository {
  ProductsRepositoryImpl(this._remote, this._local);

  final ProductsRemoteDataSource _remote;
  final ProductsLocalDataSource _local;

  @override
  Future<ApiResult<List<ProductModel>>> getProducts() async =>
      _remote.getProducts(); // repo never touches HTTP/storage directly
}
```

- Keep interface + impl in the same marked `feature_repo.dart` file.
- Merge case: fetch remote, then join with cache inside the repository, not the cubit, not the UI.

## Focus Checklist

### Productivity
- Thin repos: one line per data source method. Copy a sibling repo, swap impls.

### Code Quality
- The repository has zero imports of Dio/cache helpers — its only dependencies are Data Sources
  + models + `ApiResult`.

### Scalability
- Swapping API ↔ local cache or adding fallback-on-offline happens in one file: the repository.

### Debug
- "Who talks to the network?" → exactly the `*_remote_data_source.dart` files. That single
  answer localizes every data bug.
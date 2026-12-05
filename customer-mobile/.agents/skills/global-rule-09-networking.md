---
name: global-rule-09-networking
description: Load when adding or editing any API call, endpoint, or result handling — applies Global Rule 09: ApiConsumer, GenericResponse envelope, ApiResult + fold, parsers, isFormData.
---

# Skill: Global Rule 09 — Networking & Results Handling

Source: `.agents/rules/00_global_rules.md` §9.

## The Rule

- All HTTP through the interface-based **`ApiConsumer`** (`core/network/`) — **never** Dio/http
  directly in a feature.
- Every response is `{status, message, data}` → wrap with **`GenericResponse<T>`**
  (`core/network/util/generic_response.dart`). Never hand-write a per-feature envelope.
- **`ApiResult<T>`** wraps every call; always handle with **`.fold()`**.
- API methods use generics + optional `parser` functions for model mapping.
- **Multipart**: `isFormData: true` for file uploads.
- Endpoints live in the feature's `feature_endpoints.dart` — never inline URLs.

## How to Apply

```dart
// data source
return apiConsumer.get<GenericResponse<List<ProductModel>>>(
  endpoint: ProductsEndpoints.products,
  queryParameters: {'page': page},
  parser: (json) => ParseUtils.ensureList(json, ProductModel.fromJson),
);

// repo → cubit
final result = await _repo.getProducts();
result.fold(
  onSuccess: (data) => emit(state.copyWith(products: StateStatus.success(data))),
  onFailure: (failure) => emit(state.copyWith(products: StateStatus.error(failure.message))),
);
```

## Focus Checklist

### Productivity
- One generic call shape (`apiConsumer.get/post/put/delete`) covers ~all endpoints — copy an
  existing data source and swap the endpoint + model.

### Code Quality
- No `DioException` handling in features — `ErrorHandler` does that centrally (rule 11).

### Scalability
- A new endpoint = constants + one method in the feature's data source. Nothing leaks to UI.

### Debug
- The Dio interceptor logs the envelope; parsing errors surface inside `GenericResponse`'s
  parser — check `data` shape there before touching UI code.
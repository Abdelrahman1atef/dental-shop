---
trigger: always_on
---

# 05. Networking and Data Layer Standards

This document defines the usage of `ApiConsumer` and mandatory data handling patterns.

---

## 1. Networking (`ApiConsumer`)
Located in `lib/core/network/interfaces/api_consumer.dart`. **Always** use this interface for HTTP requests.

| Function | When to Use | Typical Example |
| :--- | :--- | :--- |
| **`get`** | Fetch data. | `apiConsumer.get(path: ApiEndpoints.products, parser: ProductModel.fromJson)` |
| **`post`** | Create data. | `apiConsumer.post(path: ApiEndpoints.login, body: {...})` |
| **`put`** | Update data. | `apiConsumer.put(path: ApiEndpoints.updateProfile, body: {...})` |
| **`delete`** | Remove data. | `apiConsumer.delete(path: ApiEndpoints.notificationDelete(id))` |
| **`patch`** | Partial update. | `apiConsumer.patch(path: ..., body: {...})` |
| **`uploadFile`** | Upload files. | `apiConsumer.uploadFile(path: ..., data: {...}, onProgress: ...)` |
| **`downloadFile`** | Download files. | `apiConsumer.downloadFile(path: ..., savePath: ...)` |

### Key Parameters:
- **`path`**: (Required) Endpoint path from `ApiEndpoints`.
- **`parser`**: (Recommended) A function `T Function(Map<String, dynamic>)` to parse the response JSON. If provided, the result data will be of type `T`.
- **`showLoading`**: (Optional) Boolean to trigger a global loading state (default: `false`).
- **`isFormData`**: (Optional) Boolean for multipart/form-data requests (default: `false`).

### Error Handling & Results:
- **`ApiResult<T>`**: (MANDATORY) All `ApiConsumer` methods return `ApiResult<T>`.
- **Repository Pattern**: Repositories MUST return `ApiResult<T>` to the Cubit.
- **DioConsumer**: Concrete implementation in `lib/core/network/impl/dio_consumer.dart`.

---

## 2. The API Envelope (`GenericResponse`) — MANDATORY

Every backend response in this project shares one shape:

```json
{ "status": true, "message": "...", "data": ... }
```

`GenericResponse<T>` (`lib/core/network/util/generic_response.dart`) is the **single** model for that
envelope. **NEVER** hand-write a per-feature `XResponse` class that re-declares `status` / `message`.

- **Model only what is inside `data`** — e.g. `UserModel`, `WalletData`, `FaqCategoryModel`.
  These live in `data/model/responses/` and keep their own `fromJson` + `ParseUtils`.
- **Wrap it at the call site** with the matching factory:

| Payload | Factory | Repository signature |
| :--- | :--- | :--- |
| none (message only) | `GenericResponse.fromJson` | `ApiResult<GenericResponse>` |
| single object | `GenericResponse.object(json, X.fromJson)` | `ApiResult<GenericResponse<X>>` |
| list | `GenericResponse.list(json, X.fromJson)` | `ApiResult<GenericResponse<List<X>>>` |
| list nested under a key in `data` | `GenericResponse.nestedList(json, 'items', X.fromJson)` | `ApiResult<GenericResponse<List<X>>>` |
| **anything paginated** | `GenericResponse.envelope(json, XData.fromEnvelope)` | `ApiResult<GenericResponse<XData>>` |

```dart
// message-only endpoint
Future<ApiResult<GenericResponse>> logout() => apiConsumer.post<GenericResponse>(
      path: MoreEndpoints.logout,
      parser: GenericResponse.fromJson,
    );

// object payload
Future<ApiResult<GenericResponse<ContactUsData>>> getContactUs() =>
    apiConsumer.get<GenericResponse<ContactUsData>>(
      path: ContactUsEndpoints.contactUs,
      parser: (json) => GenericResponse.object(json, ContactUsData.fromJson),
    );

// list payload
Future<ApiResult<GenericResponse<List<FaqCategoryModel>>>> getFaq() =>
    apiConsumer.get<GenericResponse<List<FaqCategoryModel>>>(
      path: FaqEndpoints.faq,
      parser: (json) => GenericResponse.list(json, FaqCategoryModel.fromJson),
    );
```

### ⚠️ Paginated endpoints: `pagination` sits OUTSIDE `data`

This backend returns `pagination` as a **sibling** of `data`, not nested inside it:

```json
{ "status": true, "message": "...", "data": [...], "pagination": {...} }
```

`object` / `list` / `nestedList` only ever see `data`, so they **silently drop** the pagination meta.
The analyzer cannot catch this. At runtime `pagination` becomes null → `isLastPage` becomes true →
**the list loads page 1 and never paginates again.** This exact regression has already been
introduced once during a refactor; do not reintroduce it.

For ANY paginated endpoint use `GenericResponse.envelope`, whose parser receives the whole envelope,
and read pagination tolerantly so the code survives either shape:

```dart
// data_source
parser: (json) => GenericResponse.envelope(json, WalletTransactionsData.fromEnvelope),

// model — takes the FULL envelope, not just `data`
factory WalletTransactionsData.fromEnvelope(Map<String, dynamic> json) {
  final data = json['data'];
  final rawPagination =
      json['pagination'] ?? (data is Map ? (data['pagination'] ?? data['meta']) : null);
  ...
}
```

The paginated payload is modelled as ONE data class holding the list + the pagination meta
(e.g. `WalletTransactionsData { balance, transactions, pagination }`) — never split across two types.

### Consumption Rules:
- **Null-safety**: `object` and `fromJson` yield a nullable `data` — always null-check in the Cubit.
  `list` / `nestedList` yield an empty list instead of null, so list UIs need no null branch.
- **Backend failure**: `ApiResult.isSuccess` means the HTTP call succeeded. A successful call can
  still carry `status: false` — check `response.isSuccess` (or `status`) in the Cubit and surface
  `response.message` to the user.
- **Mocks**: skeleton/preview mocks belong on the inner data model (`X.mock`), not on the envelope.

---

## 3. Data Flow & Models
- **Endpoints**: Each feature owns its endpoints in `data/data_source/<feature>_endpoints.dart`.
  NO hardcoded URL strings in repositories, cubits, or widgets.
- **Models**: Located in `data/model/` within each feature — **always** split into `requests/` and
  `responses/`. Nothing lives directly in `data/model/` except non-DTO helpers (e.g. the
  `StaticPageType` enum that selects an endpoint).

### Request models — MANDATORY

A data source / repo method takes **either no argument, or exactly one `XRequest` object**. Never a
loose parameter list.

```dart
// ✅
Future<ApiResult<GenericResponse<OrdersData>>> getOrders(GetOrdersRequest request);
Future<ApiResult<GenericResponse<List<FaqCategoryModel>>>> getFaqs();   // no input at all

// ❌ loose params — do not do this
Future<...> getOrders({required String tab, String? subTab, required int page});
```

Rules:
- **Positional, not named.** `getOrders(request)`, not `getOrders(request: request)`.
- **`toJson()` returns only what goes on the wire** — the query parameters or the body. Build it in
  the request, not in the data source: conditional keys (`sub_tab`, an optional `search`) belong in
  `toJson()`, so the data source stays a plain call. Use `toMap()` instead when it must be `async`
  (multipart/`MultipartFile`).
- **Path segments are plain fields on the request**, excluded from `toJson()`. The data source reads
  them when building the path (`ChatEndpoints.chatMessages(request.orderId)`). Document this with a
  short comment on the model.
- **Never hand-build a query string** in the `path` (`'$base?page=$page'`) — pass `queryParameters`.
- A request whose input is *only* path segments still gets a model (e.g. `DeleteNotificationRequest`)
  and simply has no `toJson()`.
- **Cubits keep their own readable API** (`getOrders({required int page})`) and construct the request
  internally, so sections/widgets never touch request models.
- **Parsing**: Every model must have a `fromJson` factory. Always use `ParseUtils` from
  `lib/core/utils/parse_utils.dart` to safely parse values instead of using raw casting to ensure
  type safety. **There must be no `as String` / `as int` / `as bool` / `as List` / `as Map` and no
  `?.toString() ?? ''` anywhere in a model** — every one of those throws a `TypeError` the moment
  the backend sends a different shape, and the analyzer cannot catch it.

| Payload | Helper |
| :--- | :--- |
| scalar | `ensureInt` / `ensureString` / `ensureDouble` / `ensureBool` |
| list of objects | `ensureList(json['x'], XModel.fromJson)` → `[]` when absent/not a list |
| list of scalars | `ensureStringList(json['x'])` |
| nested object | `ensureMap(json['x'])` |

```dart
factory ProductModel.fromJson(Map<String, dynamic> json) => ProductModel(
      id: ParseUtils.ensureInt(json['id']),
      name: ParseUtils.ensureString(json['name']),
      isActive: ParseUtils.ensureBool(json['is_active']),        // NOT `as bool? ?? false`
      tags: ParseUtils.ensureStringList(json['tags']),
      variants: ParseUtils.ensureList(json['variants'], VariantModel.fromJson),
      brand: BrandModel.fromJson(ParseUtils.ensureMap(json['brand'])),
    );
```

Notes:
- `ensureBool` accepts `true`, `1` and `"true"` — the backend sends all three for the same flag, so
  a plain `as bool?` cast is a live crash, not a style issue.
- `ensureList` skips non-map entries, so a partially malformed array degrades instead of throwing.
- **Never hand-roll `(x as List).whereType<Map<String, dynamic>>().map(...)`** or a private
  `_parseList` helper on a model — that is exactly `ensureList`.
- Keep a field nullable only when `null` carries meaning the default cannot express (e.g. an
  optional `serviceId` where `0` would be a real id). Otherwise prefer the non-null default.

---

## 4. Data Source Implementation
Every feature must have a `RemoteDataSource` that uses `ApiConsumer`.

| File Type | Purpose | Content / Logic |
| :--- | :--- | :--- |
| **Interface** | Definition | `abstract class MyDataSource` |
| **Impl** | Implementation | `MyDataSourceImpl` (uses `ApiConsumer`) |

**Note**: The interface and implementation MUST reside in the same file to keep the feature folder structure clean.

### Mandatory Rules:
- **No Logic in DataSource**: Only API calling and parsing.
- **Return Models**: DataSources return Models, Repositories return Models (or Entities if mapped).
- **Endpoint Usage**: Always use `ApiEndpoints` constants.
- **Placement**: Data sources MUST be located in `data/data_source/`.
 
 ---
 
## 5. Mock & Fake Data (MANDATORY)

There are two different situations. Both start from the **same** fake data on the model — never
invent a second source of fake data.

### 5.1 The mock ALWAYS lives on the model

Every model that a list or a skeleton renders MUST expose its fake data as a **static getter that
returns a List**, built with `List.generate(10, ...)`:

```dart
class WalletTransactionModel {
  ...
  static List<WalletTransactionModel> get mock => List.generate(
        10,
        (index) => WalletTransactionModel(
          id: index,
          title: 'wallet.recharge_wallet'.tr(),
          amount: 50.0,
          sign: '+',
        ),
      );
}
```

Rules:
- **One shape, repeated.** Write a **single** model inside `List.generate` and repeat it 10 times.
  Do NOT hand-write 10 different literals.
- **Vary only when the UI depends on the variety.** If the screen cannot be judged without different
  shapes (e.g. a chat with sent *and* received bubbles, a list with positive *and* negative amounts),
  branch on `index` — `index % 2 == 0 ? ... : ...`. Otherwise keep it identical.
- **Placement**: on the model class itself, next to `fromJson`. Never in a widget, a section, or a
  separate `*_mock.dart` file.
- A model that is only ever rendered alone (a details header, a profile card) may expose a single
  `static const X mock` instead of a list.

### 5.2 If the API EXISTS → stop at the model

The model's fake data is used **only** as the Skeletonizer placeholder. Do **not** create a mock data
source. See §5.4 for how it is rendered.

### 5.3 If there is NO API yet → add a mock data source

Create a mock implementation **next to** the real one, both implementing the same interface:

```
data/data_source/
  <feature>_remote_data_source.dart        // interface + real impl (ApiConsumer)
  mock_<feature>_remote_data_source.dart   // MockXRemoteDataSource, returns the model's mock
```

```dart
class MockWalletRemoteDataSource implements WalletRemoteDataSource {
  const MockWalletRemoteDataSource();

  @override
  Future<ApiResult<GenericResponse<WalletTransactionsData>>> getTransactions({
    required int page,
  }) async {
    return ApiResult.success(
      GenericResponse(
        status: true,
        message: '',
        data: WalletTransactionsData(
          transactions: WalletTransactionModel.mock,
          pagination: null,
        ),
      ),
    );
  }
}
```

Then **swap it in the DI**, so switching to the real API is a one-line change:

```dart
// <feature>/di/<feature>_di.dart
sl.registerLazySingleton<WalletRemoteDataSource>(
  // TODO: swap for WalletRemoteDataSourceImpl(apiConsumer: sl()) once the API is ready.
  () => const MockWalletRemoteDataSource(),
);
```

Rules:
- The mock returns the **same** types as the real one — always wrapped in `GenericResponse`, so the
  repository, cubit and UI never know the difference.
- Never put `if (useMock)` branches inside the real data source, the repository, or a cubit. The
  swap happens **only** in the DI.
- Keep the real implementation written and complete even while the mock is registered.
- **No Entity**: use the single model class across all layers.

### 5.4 Rendering: Skeletonizer wraps the SUCCESS UI

`Skeletonizer` is fed the model's fake data and wraps **the real success widget**.

- **NEVER build a separate `*_skeleton_widget.dart`.** A hand-drawn skeleton drifts out of sync with
  the real layout the moment the UI changes; wrapping the real widget cannot drift.
- Always go through `StateStatus` + `StateBuilder`
  (`lib/core/common/widgets/state/state_builder.dart`) — never hand-roll
  `if (isLoading) ... else if (isError) ...` in a section.

```dart
BlocBuilder<FaqCubit, FaqState>(
  builder: (context, state) => StateBuilder<GenericResponse<List<FaqCategoryModel>>>(
    status: state.status,
    onRetry: () => context.read<FaqCubit>().getFaqs(),
    // the SAME _buildBody as success, fed the mock
    loading: Skeletonizer(enabled: true, child: _buildBody(context, FaqCategoryModel.mock)),
    builder: (context, response) => _buildBody(context, response.data ?? const []),
  ),
)
```

For paginated lists use `StateBuilderPaginated` (`lib/core/common/widgets/state/state_builder_paginated.dart`) — the
pagination counterpart of `StateBuilder`. It already wires the skeleton, spinner, error, empty
and retry states, so a feature passes the controller and describes its rows, nothing else. Feed it
the model's mock via `skeletonItems`:

```dart
StateBuilderPaginated<int, WalletTransactionModel>(
  controller: cubit.pagingController,
  itemBuilder: (context, tx, _) => WalletTransactionTile(transaction: tx),
  skeletonItems: WalletTransactionModel.mock,
  emptyTitle: 'wallet.no_transactions'.tr(),
)
```

Never hand-roll a `PagedChildBuilderDelegate` or a `Skeletonizer(Column(...))` in a feature. For a
grid or a layout `StateBuilderPaginated` does not cover, build the delegate with `AppPagedDelegate.build` so
the placeholders still come from one place.


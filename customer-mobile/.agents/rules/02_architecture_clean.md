---
trigger: always_on
---

# 02. Clean Architecture Standards

This document defines the architectural layers, their responsibilities, and the mandatory data flow.

---

## 1. Directory Structure

| Layer | Responsibility | Mandatory Content |
| :--- | :--- | :--- |
| **`presentation/`** | UI & Layout | `views/`, `sections/`, `widgets/`. **NO business logic here.** |
| **`cubit/`** | State Management | `feature_cubit.dart`, `feature_states.dart` (single state class + `StateStatus`, see rule 04). |
| **`data/`** | Data Source & Repository | `repo/` (Interfaces & Impl), `model/` (DTOs), `data_source/`, `feature_endpoints.dart`. |
| **`di/`** | Dependency Injection | `feature_di.dart` setup. |
| **`router/`** | Navigation | `feature_router.dart` (RouteBase) & `feature_router_names.dart` (Route names). |
| **`core/`** | Shared Foundation | Network, Error, Utils, Extensions, Common Widgets, Services. |

> **Known deviation**: `auth` and `static` features use `routes/` and `presentation/view/` (singular) instead of `router/` and `presentation/views/` (plural). Both spellings are accepted for these two features.


### The Layer Rules:
- **Dependency Flow**: Every feature MUST depend on `core`.
- **Feature Structure**: Every feature follows: `lib/features/<name>/[cubit, data, di, presentation, router]`.
- **Presentation Isolation**: Logic belongs in `cubit`, UI in `presentation`.
- **Data Isolation**: `RemoteDataSource` handles API calls, `Repository` handles logic and results.
- **API Endpoints**: (MANDATORY) Every feature MUST have its own dedicated endpoints file (e.g., `auth_endpoints.dart`) inside `data/data_source/`. Global endpoints are NOT allowed unless they are truly shared across multiple unrelated features.
- **Interface & Impl**: (MANDATORY) Use abstractions. For repository and data source layers, the interface and implementation MUST reside in the same file to keep the feature folder structure clean (e.g., `products_repo.dart` contains both `ProductsRepository` and `ProductsRepositoryImpl`). Larger features with extreme complexity MAY separate them if explicitly requested.
- **Navigation (go_router)**: (MANDATORY) ALWAYS use the `go_router` package for all navigation logic. Define feature routes using `GoRoute` and `RouteBase`. Avoid manual `Navigator` calls.


---

## 2. Data Flow (The logic path)
1. **UI (Section)**: Triggers a method in **Cubit**.
2. **Cubit**: Calls a **Repository** method.
3. **Repository**: Returns `Future<ApiResult<T>>` from a **DataSource** (if separate) or directly from **ApiConsumer**.
4. **Cubit**: Uses `.fold()` on `ApiResult` to emit `Success` or `Error` states.
5. **UI**: Listens to state changes and updates.

---

## 3. Implementation Patterns

### Repository & Result Handling
Repositories MUST return `ApiResult<T>` (from `core/network/interfaces/api_result.dart`) to handle success and failure uniformly.
```dart
Future<ApiResult<List<ProductModel>>> getProducts() async {
  return await _remoteDataSource.getProducts();
}
```

### Model & JSON Parsing
- Every Model MUST include a `factory Model.fromJson(Map<String, dynamic> json)`.
- (MANDATORY) Always use `ParseUtils` from `lib/core/utils/parse_utils.dart` to safely parse fields in `fromJson` (e.g., `ParseUtils.ensureInt(json['id'])`, `ParseUtils.ensureString(json['name'])`). Do not use direct type casts like `as int` or `as String` to ensure type safety.
- **Single File Principle**: (MANDATORY) Every model or response DTO class must reside in its own dedicated, separate file under the `data/model/` subdirectories (e.g. `user_model.dart` and `login_response.dart` must be separate files rather than bundled together in `auth_model.dart`).
- **Request and Response Subdirectories**: (MANDATORY) Model folders MUST be separated into `data/model/requests/` and `data/model/responses/` to group DTOs logically by context.
- **Use Request Models**: (MANDATORY) Always pass a dedicated Request Model (e.g. `GetShipmentsRequest`) between architectural layers (Cubit → Repository → RemoteDataSource) instead of passing multiple individual parameters.
- **No Raw API Structure Checks in Data Sources**: (MANDATORY) Never check or extract API responses inline inside the `RemoteDataSource` using raw string casting (e.g., `final data = json['data'] as Map<String, dynamic>`). Instead, always define a dedicated Response Model class (e.g. `TruckTypesResponse`) to encapsulate the JSON parsing logic, and call its `fromJson` parser function.

---

## 4. SOLID & Quality
- **Dependency Inversion**: Use abstractions for repositories and data sources.
- **Single Responsibility**: Keep Views for layout, Sections for interaction/logic connection, and Widgets for pure UI.
- **Maintenance**: Respect existing patterns; preserve style and naming during modifications.


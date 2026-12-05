# Favorites Cross-Feature Sync Workflow

## Overview

Favorites uses a **`FavoriteEventBus`** (broadcast `StreamController`) pattern to sync favorite
state across all features. When a product is favorited/unfavorited in **any** screen, every other
screen that shows that product immediately reflects the change — without a full refetch.

| Feature | Cubit | Toggle Method | Listens | Fires |
|---------|-------|---------------|---------|-------|
| Home | `HomeCubit` | `toggleFavorite(int)` | ✅ | ✅ |
| Catalog | `CatalogCubit` | `toggleFavorite(int)` | ✅ | ✅ |
| Product Details | `ProductCubit` | `toggleFavorite()` | ✅ | ✅ |
| Favorites Tab | `FavoritesCubit` | `removeFavorite(int)` | ✅ | ✅ |

---

## Key Files

### Core (Event Bus + Guest Sheet)

| Category | File Path | Purpose |
|----------|-----------|---------|
| Event Bus | `lib/core/services/favorite_event_bus.dart` | `FavoriteEventBus` + `FavoriteToggleEvent` — singleton broadcast stream |
| Guest Sheet | `lib/core/common/widgets/feedback/guest_login_sheet.dart` | Reusable bottom sheet for guest login prompt, opened via `GuestLoginSheet.show(context)` |
| DI | `lib/core/locator/service_locator.dart` | `FavoriteEventBus` registered as `registerLazySingleton` |
| Translations | `assets/translations/{ar,en}.json` | `common.login_required_title`, `common.login_required_hint`, `common.login` |

### Favorites Feature

| Category | File Path | Purpose |
|----------|-----------|---------|
| Cubit | `lib/src/features/favorites/cubit/favorites_cubit.dart` | `removeFavorite` + bus listener (removes items on unfavorite, refreshes on favorite) |
| States | `lib/src/features/favorites/cubit/favorites_states.dart` | Sealed states: Initial, RemoveLoading, RemoveSuccess, RemoveError |
| DI | `lib/src/features/favorites/di/favorites_di.dart` | Injects `FavoriteEventBus` into `FavoritesCubit` |
| Data Source | `lib/src/features/favorites/data/data_source/favorites_data_source.dart` | Real API: `GET /favorites`, `POST /favorites/:id` |
| Endpoints | `lib/src/features/favorites/data/data_source/favorites_endpoints.dart` | `/favorites`, `/favorites/:id` |
| Repository | `lib/src/features/favorites/data/repo/favorites_repository.dart` | Interface + impl |
| Model | `lib/src/features/favorites/data/model/responses/favorite_product_model.dart` | `FavoriteItemModel`, `FavoriteProductModel` |
| Request | `lib/src/features/favorites/data/model/requests/toggle_favorite_request.dart` | `ToggleFavoriteRequest(productId)` |

### Home Feature (Favorites Integration)

| Category | File Path | Purpose |
|----------|-----------|---------|
| Cubit | `lib/src/features/home/cubit/home_cubit.dart` | `toggleFavorite(int)` + bus listener + guest guard |
| States | `lib/src/features/home/cubit/home_states.dart` | Includes `HomeGuestAction` |
| DI | `lib/src/features/home/di/home_di.dart` | Injects `FavoriteEventBus` + `FavoritesRepository` |
| Section | `lib/src/features/home/presentation/sections/home_products_section.dart` | Listens for `HomeGuestAction` → `GuestLoginSheet.show()` |
| Widget | `lib/src/features/home/presentation/widgets/home_product_image_header.dart` | Heart icon: `Icons.favorite` / `Icons.favorite_border` based on `isFavorite` |
| Model | `lib/src/features/home/data/model/responses/home_product_model.dart` | Has `isFavorite` field + `copyWith` |

### Catalog Feature (Favorites Integration)

| Category | File Path | Purpose |
|----------|-----------|---------|
| Cubit | `lib/src/features/catalog/cubit/catalog_cubit.dart` | `toggleFavorite(int)` + bus listener + guest guard |
| States | `lib/src/features/catalog/cubit/catalog_states.dart` | Includes `CatalogGuestAction` |
| DI | `lib/src/features/catalog/di/catalog_di.dart` | Injects `FavoriteEventBus` + `FavoritesRepository` |
| Section | `lib/src/features/catalog/presentation/sections/catalog_products_section.dart` | Listens for `CatalogGuestAction` → `GuestLoginSheet.show()` |
| Widget | `lib/src/features/catalog/presentation/widgets/product_card.dart` | Heart icon: `Icons.favorite` / `Icons.favorite_border` |
| Model | `lib/src/features/catalog/data/model/responses/product_model.dart` | Has `isFavorite` field + `toggledFavorite()` |

### Product Details Feature (Favorites Integration)

| Category | File Path | Purpose |
|----------|-----------|---------|
| Cubit | `lib/src/features/product/cubit/product_cubit.dart` | `toggleFavorite()` + bus listener + guest guard. `isFavorite` is a standalone `bool` on cubit (NOT on model) |
| States | `lib/src/features/product/cubit/product_states.dart` | Includes `ProductGuestAction`, `ProductFavoriteToggled(bool)` |
| DI | `lib/src/features/product/di/product_di.dart` | Injects `FavoriteEventBus` + `FavoritesRepository` |
| Section | `lib/src/features/product/presentation/sections/product_gallery_section.dart` | Listens for `ProductGuestAction` → `GuestLoginSheet.show()` |
| Widget | `lib/src/features/product/presentation/widgets/product_gallery_top_bar.dart` | Heart icon: `Icons.favorite` / `Icons.favorite_border` |

---

## FavoriteEventBus Pattern

### Event Model

```dart
class FavoriteToggleEvent {
  final int productId;
  final bool isFavorite;
  const FavoriteToggleEvent({required this.productId, required this.isFavorite});
}
```

### Bus (Singleton)

```dart
class FavoriteEventBus {
  final _controller = StreamController<FavoriteToggleEvent>.broadcast();
  Stream<FavoriteToggleEvent> get stream => _controller.stream;
  void fire(FavoriteToggleEvent event) => _controller.add(event);
  void dispose() => _controller.close();
}
```

### Cubit Subscription Pattern (apply to every cubit)

```dart
class XxxCubit extends Cubit<XxxStates> {
  final FavoriteEventBus _eventBus;
  StreamSubscription<FavoriteToggleEvent>? _favSub;
  int? _lastToggledProductId; // self-echo guard

  XxxCubit({required FavoriteEventBus eventBus, ...})
    : _eventBus = eventBus, super(XxxInitial()) {
    _favSub = _eventBus.stream.listen(_onFavoriteEvent);
  }

  void _onFavoriteEvent(FavoriteToggleEvent event) {
    // Skip self-fired events
    if (event.productId == _lastToggledProductId) {
      _lastToggledProductId = null;
      return;
    }
    // Find product by id in local state, flip isFavorite, re-emit
  }

  Future<void> toggleFavorite(int productId) async {
    // 1. Guest guard
    if (UserSession.isGuest || UserSession.token.isEmpty) {
      emit(XxxGuestAction());
      return;
    }
    // 2. Set self-echo guard
    _lastToggledProductId = productId;
    // 3. Optimistic update + emit
    // 4. API call
    // 5. On success: fire event to bus
    _eventBus.fire(FavoriteToggleEvent(productId: productId, isFavorite: newState));
    // 6. On failure: revert locally + fire corrective event
  }

  @override
  Future<void> close() {
    _favSub?.cancel();
    return super.close();
  }
}
```

### FavoritesCubit Listener (special case)

```dart
void _onFavoriteEvent(FavoriteToggleEvent event) {
  if (event.productId == _lastToggledProductId) {
    _lastToggledProductId = null;
    return;
  }
  final items = pagingController.itemList ?? [];
  if (!event.isFavorite) {
    // Remove from list
    final newItems = items.where((i) => i.product.id != event.productId).toList();
    if (newItems.length != items.length) pagingController.itemList = newItems;
  } else {
    // Can't construct FavoriteItemModel without API data — refresh
    pagingController.refresh();
  }
}
```

---

## GuestLoginSheet Pattern

### Widget

Located at `lib/core/common/widgets/feedback/guest_login_sheet.dart`.

Opened via static method: `GuestLoginSheet.show(context)` which calls `Alerts.bottomSheet()`.

Contains: circled heart icon, title (`common.login_required_title`), hint
(`common.login_required_hint`), primary login button, outline cancel button.

### Section Listener Pattern

```dart
BlocListener<XxxCubit, XxxStates>(
  listenWhen: (_, current) => current is XxxGuestAction,
  listener: (context, state) {
    if (state is XxxGuestAction) GuestLoginSheet.show(context);
  },
  child: ...,
)
```

---

## Edge Cases

| Edge Case | Solution |
|-----------|----------|
| **Self-echo** | `_lastToggledProductId` guard — skip when product ID matches |
| **API failure revert** | Cubit reverts locally **and** fires corrective event to bus |
| **Guest taps heart** | Guard → emit `XxxGuestAction` → section shows `GuestLoginSheet` |
| **Favorites tab stale** | Bus listener removes/refreshes items in real time |
| **Cubit disposed** | `StreamSubscription.cancel()` in `close()` |
| **Rapid toggles** | Each toggle replaces `_lastToggledProductId` — last wins |
| **ProductDetailsModel no `isFavorite`** | `ProductCubit` holds `isFavorite` as standalone `bool` |

---

## Implementation Steps (Ordered)

### Step 1 — Core Foundation

1. Create `lib/core/services/favorite_event_bus.dart` (event + bus).
2. Register `FavoriteEventBus` in `lib/core/locator/service_locator.dart`.
3. Create `lib/core/common/widgets/feedback/guest_login_sheet.dart`.
4. Add translation keys to `ar.json` and `en.json` under `common`.

### Step 2 — Favorites Cubit

1. Update `FavoritesCubit`: inject bus, subscribe, fire on `removeFavorite` success.
2. Update `FavoritesDI`: pass bus.

### Step 3 — Home Cubit

1. Update `HomeCubit`: inject bus, subscribe, fire, guest guard.
2. Add `HomeGuestAction` to `home_states.dart`.
3. Update `HomeDI`: pass bus.
4. Update `home_products_section.dart`: listen for `HomeGuestAction`.

### Step 4 — Catalog Cubit

1. Update `CatalogCubit`: inject bus, subscribe, fire, guest guard.
2. Add `CatalogGuestAction` to `catalog_states.dart`.
3. Update `CatalogDI`: pass bus.
4. Update `catalog_products_section.dart`: listen for `CatalogGuestAction`.

### Step 5 — Product Cubit

1. Update `ProductCubit`: inject bus, subscribe, fire, guest guard.
2. Add `ProductGuestAction` to `product_states.dart`.
3. Update `ProductDI`: pass bus.
4. Update `product_gallery_section.dart`: listen for `ProductGuestAction`.

### Step 6 — Verification

1. Run `dart analyze` — zero issues.
2. Manual test all 10 scenarios from the verification checklist.

---

## Verification Checklist

| # | Test | Expected |
|---|------|----------|
| 1 | Favorite on Home → switch to Favorites tab | Product appears in grid |
| 2 | Remove from Favorites tab → switch to Home | Heart is outlined |
| 3 | Favorite in Catalog → open Product Details | Heart is filled |
| 4 | Unfavorite in Product Details → back to Catalog | Heart is outlined |
| 5 | Unfavorite in Product Details → go to Home | Heart is outlined |
| 6 | Guest taps heart on Home | Login bottom sheet appears |
| 7 | Guest taps heart on Product Details | Login bottom sheet appears |
| 8 | Guest taps heart on Catalog | Login bottom sheet appears |
| 9 | API failure → toggle reverts | All screens stay consistent |
| 10 | Rapid toggles (5x quickly) | UI settles on correct final state |

---

## Searching

To find all favorite-related code:

```bash
Select-String -Path lib/**/*.dart -Pattern "FavoriteEventBus|FavoriteToggleEvent"
Select-String -Path lib/**/*.dart -Pattern "toggleFavorite|removeFavorite"
Select-String -Path lib/**/*.dart -Pattern "GuestLoginSheet|GuestAction"
Select-String -Path lib/**/*.dart -Pattern "isFavorite"
```

To find all bus fire points:

```bash
Get-ChildItem -Path lib/ -Filter *.dart -Recurse | Select-String -Pattern "_eventBus.fire"
```

To find all bus listeners:

```bash
Get-ChildItem -Path lib/ -Filter *.dart -Recurse | Select-String -Pattern "_onFavoriteEvent"
```

---

## Adding Favorites to a New Feature

1. Inject `FavoriteEventBus` in the new cubit's constructor.
2. Subscribe in constructor: `_favSub = _eventBus.stream.listen(_onFavoriteEvent)`.
3. Implement `_onFavoriteEvent`: find product by ID, flip state, re-emit.
4. In `toggleFavorite`: add guest guard, self-echo guard, fire on success/revert.
5. Cancel subscription in `close()`.
6. In the DI: pass `sl<FavoriteEventBus>()`.
7. In the section: add `BlocListener` for `XxxGuestAction` → `GuestLoginSheet.show()`.

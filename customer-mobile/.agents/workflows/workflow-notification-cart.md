# Cart & Notification Workflow

## Overview

Both Cart and Notification features use a **`ValueNotifier<int>`** badge count pattern:

| Feature | Notifier | Resolution | Register File |
|---------|----------|------------|---------------|
| Cart | `sl<ValueNotifier<int>>()` | unnamed | `home_di.dart:30` |
| Notification | `sl<ValueNotifier<int>>(instanceName: 'notificationCount')` | named `'notificationCount'` | `home_di.dart:34` |

The badge widget listens via `ListenableBuilder` and refreshes count by calling `HomeRepository` API directly.

---

## Cart Feature

### Key Files

| Category | File Path | Purpose |
|----------|-----------|---------|
| DI | `lib/features/cart/di/cart_di.dart` | Registers CartCubit (factory), CartRepository (singleton), data sources |
| Router | `lib/features/cart/router/cart_router.dart` | `/cart` route, creates BlocProvider with `sl<CartCubit>()..getCart()` |
| Names | `lib/features/cart/router/cart_names.dart` | `CartRoutes.cart = '/cart'` |
| Cubit | `lib/features/cart/logic/cart_cubit.dart` | getCart, updateCart, removeCartItem, applyCoupon, checkout, addToCart |
| States | `lib/features/cart/logic/cart_states.dart` | All CartStates (success/loading/error for each operation) |
| View | `lib/features/cart/presentation/views/cart_view.dart` | Cart page with BlocConsumer, calls `_refreshCartCount()` on UpdateCartSuccess, RemoveCartItemSuccess, CheckoutSuccess |
| Repository | `lib/features/cart/data/repository/cart_repository.dart` | Abstract interface |
| Remote DS | `lib/features/cart/data/data_source/remote/cart_remote_data_source.dart` | API calls to `cart`, `cart/update`, `cart/remove`, `cart/apply-coupon`, `cart/set-address`, `cart/add`, `orders/checkout/charge`, `orders/free-meal` |
| Models | `lib/features/cart/data/models/*.dart` | CartModel, CartItemModel, CartType (paid/free/charity/special), request/response models |

### Badge Widget

**File:** `lib/features/home/presentation/widgets/home_cart_widget.dart`
- `StatefulWidget` + `ListenableBuilder`
- Retrieves notifier: `sl<ValueNotifier<int>>()`
- Fetches count: `sl<HomeRepository>().getCartCount()` (hits `GET cart/cart-count`)

### All Places Setting Cart Count

| File | When |
|------|------|
| `home_cart_widget.dart:28` | initState + when navigating back from cart |
| `cart_view.dart:134` (in `_refreshCartCount()`) | On `UpdateCartSuccess`, `RemoveCartItemSuccess`, `CheckoutSuccess` |
| `add_to_cart_bottom_sheet.dart:56` | On `AddToCartSuccess` |

### API Endpoints

| Operation | Method | Path |
|-----------|--------|------|
| Get cart | GET | `cart` |
| Get count | GET | `cart/cart-count` |
| Add item | POST | `cart/add` |
| Update item | POST (PUT) | `cart/update` |
| Remove item | DELETE | `cart/remove?product_id=X` |
| Apply coupon | POST | `cart/apply-coupon` |
| Set address | POST | `cart/set-address` |
| Checkout paid | POST | `orders/checkout/charge` |
| Checkout free | POST | `orders/free-meal` |

---

## Notification Feature

### Key Files

| Category | File Path | Purpose |
|----------|-----------|---------|
| DI | `lib/features/notifications/di/notifications_di.dart` | Registers NotificationsCubit (factory), NotificationsRepository (singleton), data sources |
| Router | `lib/features/notifications/router/notifications_router.dart` | `/notifications` route, creates BlocProvider with `sl<NotificationsCubit>()` |
| Names | `lib/features/notifications/router/notifications_names.dart` | `NotificationsRoutes.notifications = '/notifications'` |
| Cubit | `lib/features/notifications/logic/notifications_cubit.dart` | getNotifications (pagination), deleteNotification |
| States | `lib/features/notifications/logic/notifications_states.dart` | GetNotificationsSuccess/Error, DeleteNotificationSuccess/Error |
| View | `lib/features/notifications/presentation/views/notifications_view.dart` | Notifications page with PagedListView |
| List | `lib/features/notifications/presentation/components/notifications_list.dart` | PagedListView + RefreshIndicator |
| Items | `lib/features/notifications/presentation/widgets/notification_item.dart` | Notification tap → navigation (order/private_order/wallet/withdraw/chat) |
| Repository | `lib/features/notifications/data/repository/notifications_repository.dart` | Abstract interface |
| Remote DS | `lib/features/notifications/data/data_source/remote/notifications_remote_data_source.dart` | API calls: `GET notifications?cursor=`, `DELETE notifications/:id` |
| Model | `lib/features/notifications/data/models/notifications_response.dart` | NotificationsResponse, NotificationModel, NotificationDataModel |

### Badge Widget

**File:** `lib/features/home/presentation/widgets/home_notification_widget.dart`
- `StatefulWidget` + `ListenableBuilder`
- Retrieves notifier: `sl<ValueNotifier<int>>(instanceName: 'notificationCount')`
- Fetches count: `sl<HomeRepository>().getNotificationsCount()` (hits `GET notifications-count`)
- Has `static refreshCount()` helper re-used by other parts of the app

### All Places Setting Notification Count

| File | When | Value |
|------|------|-------|
| `home_notification_widget.dart:16` (in `refreshCount()`) | initState, after returning from notifications page | API result |
| `home_notification_widget.dart:47` | Before pushing to notifications page | **0** (immediate reset) |
| `notifications_cubit.dart:57` | On first-page notification fetch success | **0** |
| `notifications_cubit.dart:113` (in `_refreshNotificationBadge()`) | After deleting a notification | API result |
| `firebase_message.dart:230` (in `_refreshNotificationBadge()`) | When FCM message arrives in foreground | API result |

### FCM Notifications

**File:** `lib/core/utils/firebase_message.dart`
- `FBMessaging.initialize()` → sets up channels, handlers, topics
- Foreground: `_processMessageInForeground` → show notification + refresh badge
- Notification tap: `_handleNotificationOnClick` → navigates based on `type` (order, wallet, etc.)
- Background: `firebaseMessagingBackgroundHandler` (entry point @pragma)
- Uses `Utils.navigatorKey.currentContext` for navigation
- Notification payload parsed via `FCMNotification.fromMap()`

### Notification Types (from `notification_item.dart`)

```
product, admin_notification, order, withdraw,
private_order_bid_status, private_order_negotiation,
private_order_status, provider, chat, wallet
```

### Navigation dispatch (FCM tap + in-app notification tap)

| Type | Route | Extra |
|------|-------|-------|
| `order` | `/order_details` | `OrderDetailsArgs(orderId, isSpecial: false)` |
| `private_order*` | `/order_details` | `OrderDetailsArgs(orderId, isSpecial: true)` |
| `wallet` / `withdraw` | `/wallet` | none |
| `chat` | `/chat` | none |

---

## How to Work With These Features

### Searching

To find all badge-related code:
```bash
rg "ValueNotifier<int>" --type dart
rg "instanceName: 'notificationCount'" --type dart
rg "HomeCartWidget|HomeNotificationWidget" --type dart
```

To find all count refresh points:
```bash
rg "getCartCount\(\)|getNotificationsCount\(\)" --type dart
rg "refreshNotificationBadge|refreshCount|_refreshCartCount" --type dart
rg "\.value = count|\.value = 0" --type dart
```

To find all UI usages:
```bash
rg "HomeCartWidget" --type dart
rg "HomeNotificationWidget" --type dart
```

### Adding a New Refresh Trigger

1. Inject `HomeRepository` (or use `sl<HomeRepository>()`)
2. Call the appropriate getter:
   - Cart: `sl<HomeRepository>().getCartCount()`
   - Notification: `sl<HomeRepository>().getNotificationsCount()`
3. Set the notifier value:
   - Cart: `sl<ValueNotifier<int>>().value = count`
   - Notification: `sl<ValueNotifier<int>>(instanceName: 'notificationCount').value = count`
4. Alternatively, use the static helper: `HomeNotificationWidget.refreshCount()`

### Adding a New Notification Type

1. Add the type string to navigation handling in **both**:
   - `firebase_message.dart:_handleNotificationOnClick` (FCM push click)
   - `notification_item.dart:onTap` (in-app notification list tap)
2. Import the target route and args
3. Add `context.push(RouteName, extra: Args(...))`
4. If the route doesn't exist, create it following the feature structure

### Adding a New Notification Sub-Type

When the server sends a new `type` value, add it to the comment block in `notification_item.dart` and implement matching navigation in both tap handlers.

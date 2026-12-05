# Almasader Flutter Base

A production-ready Flutter starter. Clone it, rename it, flip one flag, and you
have a running app with auth, theming, localization, networking, and
ready-to-activate Firebase & Pusher — all following one strict architecture so
every project built on it looks the same.

**Runs 100% offline out of the box**: `GeneralConstants.useFakeData = true`
routes the auth feature through a mock data source (any phone number, OTP
`1234`), so every screen is demoable before a backend exists.

---

## Contents

1. [Quick start](#quick-start)
2. [Tech stack](#tech-stack)
3. [Architecture](#architecture)
4. [Project structure](#project-structure)
5. [The data flow, end to end](#the-data-flow-end-to-end)
6. [Presentation: View – Section – Widget](#presentation-view--section--widget)
7. [Adding a new feature](#adding-a-new-feature)
8. [Core systems](#core-systems)
9. [Firebase — one-step activation](#firebase--one-step-activation)
10. [Pusher — realtime](#pusher--realtime)
11. [Widget library](#widget-library)
12. [New-project checklist](#new-project-checklist)
13. [Commands](#commands)

---

## Quick start

```bash
flutter pub get
flutter run
```

Flow on first run: **Splash → Language (ar/en) → Onboarding (3 pages) →
Login**. Enter any phone → OTP `1234` → **Home** (example feature with mock
data). Or tap "continue as guest". On restart an authenticated session goes
straight to Home.

No Firebase project, no backend, and no Pusher key are required to run.

## Tech stack

| Concern | Package |
|---|---|
| State management | `flutter_bloc` (Cubit) |
| Functional results | `dartz` (`Either<Failure, T>`) |
| Dependency injection | `get_it` |
| Navigation | `go_router` |
| Networking | `dio` + `pretty_dio_logger` + `internet_connection_checker_plus` |
| Localization | `easy_localization` (ar/en, ARB-style JSON) |
| Storage | `shared_preferences`, `hive_flutter`, `flutter_secure_storage` |
| Push / config | `firebase_core`, `firebase_messaging`, `firebase_remote_config`, `flutter_local_notifications` |
| Realtime | `pusher_channels_flutter` |
| Maps / location | `google_maps_flutter`, `geolocator`, `geocoding` |
| Media | `image_picker`, `file_picker`, `video_player`, `chewie`, `cached_network_image` |
| UI helpers | `flutter_svg`, `skeletonizer`, `shimmer`, `infinite_scroll_pagination`, `flutter_smart_dialog`, `bot_toast` |

Font: **Cairo** (weights 300–800 bundled in `assets/fonts/`), declared once in
`AppStyles.fontFamily`.

## Architecture

Feature-first Clean Architecture with a strict **two-layer result rule**:

```
┌──────────── presentation ────────────┐
│  View → Sections → Widgets           │   Views stack sections; sections talk
│        (BlocBuilder / BlocSelector)  │   to the cubit; widgets are pure UI.
└──────────────────┬───────────────────┘
                   │ states (classic per-case classes)
┌──────────────────▼───────────────────┐
│  Cubit — business logic only         │   result.fold((failure) => …,
│  speaks Result<T>                    │               (data) => …)  ← dartz
└──────────────────┬───────────────────┘
┌──────────────────▼───────────────────┐
│  Repository (abstract + Impl)        │   Merges/syncs data, session side
│  speaks Result<T>                    │   effects. Never calls APIs directly.
└──────────────────┬───────────────────┘
┌──────────────────▼───────────────────┐
│  Data source (abstract, remote/local)│   Converts ApiResult → Result here,
│  ApiResult<T> → Result<T>            │   and nowhere else.
└──────────────────┬───────────────────┘
┌──────────────────▼───────────────────┐
│  ApiConsumer (Dio) → ApiResult<T>    │   Timeouts, retry, 401 events,
│                                      │   connectivity check, error mapping.
└──────────────────────────────────────┘
```

- `ApiResult<T>` (named `fold(onSuccess:, onFailure:)`) exists **only** at the
  `ApiConsumer` boundary.
- `Result<T> = Either<Failure, T>` (typedef in
  `lib/core/error/result_extensions.dart`) is what data sources, repositories,
  and cubits speak, handled with dartz's **positional** fold (failure first).

## Project structure

```
lib/
├── main.dart                  # bootstrap (see below)
├── firebase_options.dart      # throwing placeholder → replaced by flutterfire
├── core/                      # app-agnostic infrastructure (never imports features)
│   ├── base/                  # MyBlocObserver
│   ├── bootstrap/             # FirebaseBootstrap (one-step activation)
│   ├── cache/                 # CacheConsumer contract · CacheKeys · CachePolicy · impls
│   ├── common/
│   │   ├── functions/         # location_helper
│   │   └── widgets/           # design system — see “Widget library”
│   ├── config/                # RemoteConfigService (base URL + force update)
│   ├── error/                 # Failure hierarchy · ErrorHandler · Result<T> typedef
│   ├── extensions/            # extensions.dart barrel (string/num/date/widget/…)
│   ├── locator/               # ServiceLocator.init() + global `sl`
│   ├── network/               # ApiConsumer / ApiResult · DioConsumer · interceptors
│   ├── router/                # AppRouter (static final GoRouter) · RouteNames
│   ├── services/              # Alerts · media picker · FCM stack · PusherService
│   ├── session/               # UserSession (token, user, guest mode)
│   ├── theme/                 # AppPalette · AppColors · AppStyles · AppSizes · manager
│   ├── utils/                 # Log · ParseUtils · GeneralConstants · launcher · share
│   └── validation/            # FormValidator
└── src/
    ├── app.dart               # MaterialApp.router + theme + localization wiring
    └── features/
        ├── intro/             # splash → language → onboarding
        ├── auth/              # phone + OTP (passwordless) + guest mode
        └── home/              # example feature: remote/mock/local + CachePolicy
                               #   (replace its content with the real home)
```

Every feature follows the same skeleton:

```
feature_name/
├── cubit/                     # feature_cubit.dart + feature_states.dart
├── data/
│   ├── data_source/
│   │   ├── feature_data_source.dart          # abstract contract
│   │   ├── remote/
│   │   │   ├── endpoints.dart                # abstract class XEndpoints
│   │   │   └── feature_remote_data_source.dart
│   │   └── mock_feature_data_source.dart     # optional, switched by useFakeData
│   ├── model/requests/ · model/responses/    # hand-written fromJson/toJson
│   └── repo/
│       ├── feature_repository.dart           # abstract
│       └── feature_repository_impl.dart
├── di/feature_di.dart         # XDI.setup() — called from ServiceLocator.init()
├── router/                    # XRouter.routes + path constants
└── presentation/
    ├── views/                 # *_view.dart — stacks sections, zero logic
    ├── sections/              # *_section.dart — cubit ↔ UI bridge, zero styling
    └── widgets/               # pure UI, data via parameters only
```

### Bootstrap order (`main.dart`)

1. `EasyLocalization.ensureInitialized()`
2. `Bloc.observer = MyBlocObserver()`
3. `AppThemeManager.instance.initialize()` — restores persisted theme before first frame
4. `ServiceLocator.init()` — Hive → CacheHelper → cache registrations (`HiveService`, `CacheConsumer`) → `UserSession.getUser()` → remaining core registrations → every feature's `XDI.setup()`
5. `setupAuthListener()` — any 401 clears the session and returns to login
6. `FirebaseBootstrap.init()` — no-op until `flutterfire configure` (see below)
7. `runApp` wrapped in `EasyLocalization` (ar default, persisted choice restored)

## The data flow, end to end

The canonical shapes — every feature must look exactly like this.

**Endpoints** (`data/data_source/remote/endpoints.dart`):

```dart
abstract class AuthEndpoints {
  AuthEndpoints._();
  static const String sendOtp = '/auth/send-otp';
  static const String verifyOtp = '/auth/verify-otp';
}
```

**Remote data source** — the ApiResult → Result conversion happens here and
nowhere else:

```dart
@override
Future<Result<AuthResponse>> verifyOtp(VerifyOtpRequest request) async {
  final result = await _apiConsumer.post<AuthResponse>(
    path: AuthEndpoints.verifyOtp,
    body: request.toJson(),
    parser: (json) => AuthResponse.fromJson(json),
  );

  return result.fold(
    onSuccess: (data) => Right(data),
    onFailure: (failure) => Left(failure),
  );
}
```

**Repository** (abstract + Impl) — session/merging side effects live here:

```dart
abstract class AuthRepository {
  Future<Result<AuthResponse>> verifyOtp({
    required String phone,
    required String otp,
  });
}
```

**Cubit** — dartz positional fold, failure first:

```dart
Future<void> verifyOtp(String otp) async {
  emit(VerifyOtpLoading());

  final result = await _repo.verifyOtp(phone: phone, otp: otp);

  result.fold(
    (failure) => emit(VerifyOtpError(failure.message)),
    (_) => emit(VerifyOtpSuccess()),
  );
}
```

**States** — classic per-case classes. No `copyWith`, no status enum, no const:

```dart
abstract class AuthStates {}

class AuthInitial extends AuthStates {}

class VerifyOtpLoading extends AuthStates {}

class VerifyOtpSuccess extends AuthStates {}

class VerifyOtpError extends AuthStates {
  final String message;

  VerifyOtpError(this.message);
}
```

**Errors**: `ErrorHandler` maps every Dio/HTTP error to a typed `Failure`
(`ServerFailure`, `ValidationFailure` with a field-errors map, `AuthFailure`,
`NoInternetFailure`, …). UI shows `failure.message` (already localized via
`errors.*` keys). HTTP errors never become exceptions.

## Presentation: View – Section – Widget

- **View** (`*_view.dart`) — stacks independent sections in a
  Column/ListView/slivers. No logic, no BlocBuilder.
- **Section** (`*_section.dart`) — ONE logical block of the screen. Owns its
  own granular `BlocBuilder`/`BlocConsumer`/`BlocSelector` (always with
  `buildWhen`/`listenWhen`), passes plain data down. **No styling here.**
  Never create a catch-all "body" section.
- **Widget** — pure design. Receives everything through parameters. Never
  reads a cubit. Colors from `AppColors`, text styles from `AppStyles`,
  spacing from `AppSizes`. Files stay under ~200 lines.

## Adding a new feature

1. Create the skeleton above (`cubit/ data/ di/ router/ presentation/`).
2. Define endpoints → abstract data source → remote impl (+ mock if useful).
3. Abstract repository + impl.
4. Cubit + classic states.
5. `FeatureDI.setup()`: data source & repo as `registerLazySingleton`, cubit as
   `registerFactory`. Add the call in `ServiceLocator.init()`.
6. `FeatureRouter.routes` with each `GoRoute` wrapping its view in
   `BlocProvider(create: (_) => sl<FeatureCubit>())`. Spread it into
   `AppRouter.router`.
7. Build views from sections, sections from widgets.
8. Add translation keys to `assets/translations/ar.json` + `en.json` (keep the
   two files key-symmetric), then regenerate `LocaleKeys`
   (`dart run easy_localization:generate -S assets/translations -O lib/core/localization -o locale_keys.g.dart -f keys`).
9. `dart format .` → `flutter analyze`.

> A Claude Code skill (`flutter-base-architecture`) and the global Flutter
> rules encode all of this — AI-generated code follows the pattern
> automatically.

## Core systems

### Networking (`core/network/`)
- `ApiConsumer` — abstract contract: `get/post/put/patch/delete/uploadFile/downloadFile`,
  all generic with an optional `parser`, `isFormData: true` for multipart, and
  a `showLoading` flag that drives a `CustomLoading` overlay.
- `DioConsumer` — checks connectivity first (`NoInternetFailure` without a
  request), injects `Accept-Language` from the current locale and
  `Authorization: Bearer` from `UserSession.token`, JSON-decodes string
  bodies, maps `DioException` through `ErrorHandler`.
- `RetryInterceptor` — retries timeouts/connection errors and 500/502/503/504.
- `AuthInterceptor` — broadcasts a stream event on any 401;
  `setupAuthListener()` logs out and `go`es to login.
- `NetworkConfig` — development/production/testing presets; base URL comes
  from `RemoteConfigService.baseUrl` (falls back to `defaultBaseUrl`).

### Session (`core/session/user_session.dart`)
Static holder for `token`, `userModel`, plus `ValueNotifier`s
(`userNotifier`, `authNotifier`, `guestNotifier`). `saveUser()` accepts three
payload shapes (`user`, `data.user`, flat) and three token shapes. Persists to
Hive + SecureStorage. **Guest mode**: `setGuest(true)` — refuses if already
authenticated; `RequireAuthBottomSheet` gates guest users away from
auth-only screens.

### Router (`core/router/`)
`AppRouter.router` is a simple `static final GoRouter` — per-feature route
lists spread in, BotToast/SmartDialog observers, 404 → `NavigationErrorPage`.
`RouteNames` holds only the paths core itself needs (`/splash`, `/login`,
`/home`) so core never imports a feature. Auth gating is imperative: the
splash cubit decides the start destination; the 401 listener handles expiry.

### Theme (`core/theme/`)
`AppPalette` (~36 semantic colors, `light` + `dark` instances) →
`AppColors` static facade → `AppTheme.light/dark` built from the palette.
`AppStyles.s<size><Weight>` getters (Cairo). `AppSizes` for spacing/radii.
`AppThemeManager.instance` persists the choice;
`supportsDarkMode = false` by default — flip one line to enable dark mode
(`ThemeBottomSheet` UI is already there).

### Localization
`easy_localization`, ar (default) + en, JSON under `assets/translations/`
(both files kept key-symmetric — guarded by a test). All user-facing strings
go through the generated `LocaleKeys` constants + `.tr()` — including every
`Failure` message — never raw `'group.key'` strings. Locale config (supported
locales, fallback, translations path) lives in
`core/localization/app_locales.dart` (`AppLocales`); the chosen locale is
persisted and restored before `runApp`. After changing the JSONs, regenerate
the keys:

```bash
dart run easy_localization:generate -S assets/translations -O lib/core/localization -o locale_keys.g.dart -f keys
```

### Cache (`core/cache/`)
One async entry point: the `CacheConsumer` contract, implemented by
`AppCacheConsumer` (Hive-backed). Regular entries are stored as an envelope
`{'v': value, 'savedAt': …, 'maxAge': …}` so reads enforce an optional TTL;
`secure: true` routes the value to `SecureStorage` (tokens — no TTL there).
Keys live in `CacheKeys` (mirrors the endpoints-file pattern — no hardcoded
key strings at call sites). `CacheHelper` (SharedPreferences) remains ONLY
for synchronous startup flags read before `runApp` (language, onboarding,
isLoggedIn); everything else goes through `sl<CacheConsumer>()`.

#### Offline-first
Repositories merge remote and cached data with `CachePolicy` — one policy per
scenario:

| Scenario | Policy | Returns |
|---|---|---|
| Fresh data required, cache as offline fallback | `networkFirst` | `Future<Result<T>>` |
| Valid cache skips the network entirely | `cacheFirst` | `Future<Result<T>>` |
| Instant cache, silent background refresh (SWR) | `cacheThenNetwork` | `Stream<Result<T>>` |
| Force refresh (pull-to-refresh), always persist | `networkOnly` | `Future<Result<T>>` |
| Offline mode / read stored value only | `cacheOnly` | `Future<Result<T>>` |

Expiry (`maxAge` TTL) and invalidation (`delete`/`clear`) belong to
`CacheConsumer`, not to a policy.

```dart
@override
Future<Result<EmployeesResponse>> getEmployees() {
  return CachePolicy.networkFirst(
    network: _remoteDataSource.getEmployees,
    cache: _localDataSource.getEmployees,
    save: _localDataSource.saveEmployees,
  );
}
```

The stale-while-revalidate flow (`cacheThenNetwork`) shows cached data
instantly and swaps in the fresh payload without the user noticing — the
cubit consumes the stream:

```dart
Future<void> getHomeData() async {
  emit(HomeLoading()); // visible only when no cache exists

  await for (final result in repository.watchHomeData()) {
    if (isClosed) return;
    result.fold(
      (failure) => emit(HomeError(failure.message)),
      (homeResponse) => emit(HomeSuccess(homeResponse)),
    );
  }
}
```

The home example feature uses exactly this: `watchHomeData()`
(`cacheThenNetwork`) for the initial load and `refreshHomeData()`
(`networkOnly`) behind a `RefreshIndicator`.

The feature's `XLocalDataSource` is a 4-line wrapper over `CacheConsumer`:
`get` with a `parser` (`XResponse.fromJson`) and `put` with `value:
response.toJson()` plus an optional `maxAge` — never raw Hive or
SharedPreferences inside a feature.

### Mock mode
`GeneralConstants.useFakeData` (default `true`) — each feature's DI binds the
mock or the remote data source. Mock auth: any phone, OTP `1234`, 900 ms
simulated latency. Flip to `false` when the real API is ready.

## Firebase — one-step activation

The base ships with a **throwing placeholder** `firebase_options.dart`, and
`FirebaseBootstrap.init()` (called from `main`) catches it and logs
`Firebase not configured — running without Firebase`. Nothing crashes.

To activate everything in a real project — **one step, zero code edits**:

```bash
flutterfire configure
```

That overwrites `firebase_options.dart` (+ native config files). On the next
run `FirebaseBootstrap` automatically:
1. `Firebase.initializeApp(...)`
2. `RemoteConfigService.init()` — fetches `base_url`, store links, and
   force-update versions (runs before the first API call on purpose: the
   network config captures the base URL once).
3. Registers the FCM background handler and runs `FBMessaging.initialize()` —
   permissions, notification channels, foreground/opened-app handlers, token
   management, and local notifications.

Force update: set `force_update`, `android_version`/`ios_version`, and the
store links in Remote Config; `RemoteConfigService.needsForceUpdate` compares
semver+build against the installed app.

## Pusher — realtime

`PusherService` is registered in DI but **disabled until you set a key**
(`PusherConfig.appKey` — the public key only; private channels are authorized
by the backend via `/broadcasting/auth`, called with the app's bearer token).

```dart
// 1. core/services/pusher/pusher_config.dart
static const String appKey = 'xxxx';           // public key, safe to commit

// 2. anywhere after login:
final channel = PusherConfig.privateChannel('Chat', chatId); // "private-Chat.7"
await PusherService().initialize(channel);
PusherService().registerEventHandler(channel, 'MessageSent', (data) { ... });
```

Per-prefix auth endpoints (e.g. a different path for order channels) go in
`PusherConfig.authPathsByChannelPrefix`.

## Widget library

Everything exported through one barrel —
`import '.../core/common/widgets/widgets.dart';`

| Group | Contents |
|---|---|
| `buttons/` | `CustomButton` (variants/sizes/loading), `CustomBackButton` |
| `inputs/` | `CustomTextField`, `DropDownItem` — searchable bottom-sheet dropdown, single/multi select, optional pagination |
| `media/` | `CustomImage` (raster/SVG/network/video via one widget), `ImagePickerWidget`, video wrapper |
| `sheets/` | `CustomSheet`, `SheetHandle`, `RequireAuthBottomSheet` (guest gate), `ThemeBottomSheet` |
| `feedback/` | `CustomLoading`, toast widget (via `Alerts.snack`), `ConfirmDialog`, `AppStateMessage` (empty/error/loading states), `StateBuilderPaginated` + `AppPagedDelegate` (infinite scroll), `NavigationErrorPage` |
| `layout/` | `CustomAppBar`, `PublicLogoMark`/`PublicLogoCircle`, `AuthHeaderWidget` + `HeaderRowAuth` |
| `map/` | `MapPickerWidget`, `LocationPickerBottomSheet` + address chip / map area |

Services that pair with them: `Alerts` (snackbars/dialogs/sheets),
`MediaService` (image/file picking with permissions).

## New-project checklist

1. Rename the package (`pubspec.yaml` `name:`, bundle ids in `android/` + `ios/`).
2. Set `RemoteConfigService.defaultBaseUrl` (fallback used before/without Firebase).
3. Replace `assets/images/logo.png` and the `app.name` translations.
4. Run `flutterfire configure` → Firebase/FCM/Remote Config light up automatically.
5. Set `PusherConfig.appKey` if the project uses realtime (public key only).
6. Set `ShareHelper.iosAppId` if share-to-store is used.
7. Point the auth endpoints (`features/auth/data/data_source/remote/endpoints.dart`) at the real backend.
8. Flip `GeneralConstants.useFakeData` → `false`.
9. Replace the example home feature's content (`src/features/home/`) with the project's real home.
10. Optional: enable dark mode (`AppThemeManager.supportsDarkMode = true`).

> iOS minimum deployment target is **15.0** (required by Firebase); already set
> in the Podfile and Xcode project.

## Commands

```bash
flutter pub get           # dependencies
flutter run               # run (mock mode by default)
flutter analyze           # must stay at zero issues
flutter test              # model parsing + translations symmetry tests
dart format .             # required after every change
flutterfire configure     # one-step Firebase activation

# regenerate LocaleKeys after editing the translation JSONs
dart run easy_localization:generate -S assets/translations -O lib/core/localization -o locale_keys.g.dart -f keys
```

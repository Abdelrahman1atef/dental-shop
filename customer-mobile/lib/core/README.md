# Core

Everything in `core/` is app-agnostic infrastructure shared by all features.
Rule of thumb: **core never imports from `features/`** — shared route paths live
in `router/route_names.dart`, and anything feature-specific belongs in the feature.

| Folder | What lives here |
|---|---|
| `base/` | `MyBlocObserver` (bloc logging) |
| `cache/` | `CacheConsumer` (unified async storage contract) → `AppCacheConsumer` (Hive envelope + TTL, `secure: true` routes to `SecureStorage`), `CacheKeys` (no hardcoded key strings), `CachePolicy` (`networkFirst`/`cacheFirst`/`cacheThenNetwork` SWR-stream/`networkOnly`/`cacheOnly` for repositories); `CacheHelper` = synchronous startup flags only (read before `runApp`) |
| `config/` | `RemoteConfigService` — base URL + force update via Firebase Remote Config, with a local `defaultBaseUrl` fallback so the app runs before Firebase is wired |
| `error/` | `Failure` hierarchy + `DioFailureMapper` (the live HTTP error path), `Result<T> = Either<Failure, T>` (dartz) in `result_extensions.dart` — the type data sources, repositories, and cubits speak; minimal `AppException`s for local layers |
| `extensions/` | `extensions.dart` barrel: string/num/date/list/context/widget helpers (`16.ph`, `'logo'.png()`, …) |
| `localization/` | `AppLocales` (supported locales, fallback, translations path — the single source of locale config) + generated `LocaleKeys` (`locale_keys.g.dart`, regenerated via `dart run easy_localization:generate` after editing the translation JSONs) |
| `locator/` | `ServiceLocator.init()` + global `sl`; feature DIs are registered here |
| `network/` | `ApiConsumer`/`ApiResult` contract (boundary only — data sources convert to `Result<T>`), `DioConsumer`, interceptors (auth 401 events, retry), `NetworkConfig`, `setupAuthListener()` (wired in `main.dart`) |
| `router/` | `AppRouter` (GoRouter), `RouteNames` (paths shared between core and features), 404 page |
| `services/` | `Alerts` (dialogs/sheets/toasts), `MediaService` (+ picker sheet), FCM stack (dormant until `flutterfire configure`), `PusherService` (public key only — private channels authorize through the backend) |
| `session/` | `UserSession` — token + user + guest mode, persisted via `CacheConsumer` (secure token + user payload) |
| `theme/` | `AppPalette` (light/dark), `AppColors`, `AppStyles`, `AppSizes`, `AppTheme`, `AppThemeManager` |
| `utils/` | `Log`, `ParseUtils` (Arabic-digit aware), `GeneralConstants` (incl. `useFakeData`), `LauncherHelper`, `ShareHelper` |
| `validation/` | `FormValidator` — the single source of form validation rules |
| `common/widgets/` | The design system, exported via the `widgets.dart` barrel and grouped by concern: `buttons/` (`CustomButton`, `CustomBackButton`), `inputs/` (`CustomTextField`, searchable `DropDownItem` + sheet), `media/` (`CustomImage` raster/svg/video, `ImagePickerWidget`), `sheets/` (`CustomSheet`, `SheetHandle`, auth/theme sheets), `feedback/` (`CustomLoading`, toast, `ConfirmDialog`, `AppStateMessage` + paginated `StateBuilderPaginated`, 404 page), `layout/` (`CustomAppBar`, logo marks, auth header), `map/` (map picker set) |

## Per-project checklist when starting from this base

1. Set `RemoteConfigService.defaultBaseUrl`.
2. Replace `assets/images/logo.png` and the `app.name` translations.
3. Run `flutterfire configure`, then enable Firebase/FCM init in `main.dart`.
4. Set `PusherConfig.appKey` (public key only) if the project uses realtime.
5. Flip `GeneralConstants.useFakeData` to `false` when the real API is ready.

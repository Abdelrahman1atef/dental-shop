# Base Project: Intro + Auth Design

Date: 2026-08-03 — Approved by user.

## Goal

Company Flutter base (`customer_mobile`) that runs out of the box with exactly two
features — **intro** and **auth** — backed by a fake API so every flow is
demoable offline. New projects start from this base, flip one flag, and connect
the real API.

## Decisions

- Login method: **phone + OTP only** (passwordless). Mock OTP: `1234`.
- Auth screens: Login, Register (name + phone), OTP verification, guest mode.
- Intro: Splash → Language selection → Onboarding (3 pages) → Login.
- Fake API: `AuthDataSource` interface with `AuthRemoteDataSource` (real
  `ApiConsumer` calls) and `AuthMockDataSource` (canned responses). Switch via
  the existing `GeneralConstants.useFakeData` flag (true in the base).
- After auth success or guest entry → `/home`, a single placeholder view in
  `src/shared` (not a feature) that each project replaces.
- Firebase stays un-initialized in the base (`firebase_options.dart` is a
  throwing placeholder until `flutterfire configure` is run).

## Structure

- `lib/features/intro`: cubit (per-case states), di, router, presentation
  (views/sections/widgets) — splash decides next route from CacheHelper flags
  (`has_chosen_language`, `has_seen_onboarding`) + `UserSession`.
- `lib/features/auth`: data (requests/responses models, data_source ×2, repo),
  cubit (`SendOtp*/Register*/VerifyOtp*` per-case states + resend countdown),
  di, routes, presentation. Repo calls `UserSession.saveUser` on verify success.
- Localization: easy_localization, `assets/translations/{ar,en}.json`, covering
  every key already used by core plus intro/auth/home keys.
- `main.dart` boots EasyLocalization + theme + ServiceLocator; `src/app.dart`
  holds `MyApp` (MaterialApp.router + BotToast/SmartDialog builders).

## Cleanup

- Only intro + auth remain under `lib/features/`.
- `StaticPageType` moved into core (only core's `static_view_header` uses it).
- Old brand text "جودة" in logo widgets → `'app.name'.tr()`.
- Placeholder assets: `logo.png`, `calendar.svg`, `riyal.svg`.

---
trigger: always_on
---

# 09. Coding Standards and Quality

This document defines the high-level quality standards and global coding principles.

---

## 1. THE GOLDEN RULE: Core Foundation First
If a utility, helper, extension, or manager exists in `lib/core/`, you **MUST** use it. **This is the most critical rule of the project.**

- **No Reinvention**: Never write one-off logic for features already handled by Core (e.g., Navigator, Dio, Spacing).
- **Files > Raw**: Always prefer project-specific extensions and managers over raw Flutter/Dart code.

---

## 2. Coding Standards (Effective Dart 2026)

### Naming Conventions:
- **PascalCase**: Classes, Enums, Extensions.
- **lowerCamelCase**: Variables, Functions, Constants (No `SCREAMING_SNAKE`).
- **snake_case**: File names, Directories, URIs.
- **Privacy (`_`)**: Mandatory leading underscore for private members.
- **Descriptive Names**: NEVER use `id` or `name` alone. Use `productId`, `categoryName`, etc.
- **Imports**: (MANDATORY) Inside `lib/`, **always** use **relative** imports
  (`../data/model/x.dart`, `../../../core/base/state_status.dart`). Importing your own code via
  `package:public_services/...` is **forbidden** — the whole of `lib/` is relative-only, with zero
  exceptions.
  - **Why**: this repo is a **base template**. Features are copied from one app to another, and the
    package name changes with each app. A `package:<app_name>/...` import hardcodes the current
    app's name and breaks the moment the feature is copied; a relative import keeps working.
  - `package:` is **only** for third-party/SDK packages (`package:flutter/material.dart`,
    `package:flutter_bloc/flutter_bloc.dart`, ...).
  - This applies to `export` directives too, not just `import`.
  - **Exception — `test/`**: files *outside* `lib/` (i.e. `test/`) MUST import app code with
    `package:<app_name>/...`, never `../lib/...`. A relative import into `lib/` can load the same
    library under two URIs and cause bogus type errors; the `avoid_relative_lib_imports` lint
    (active here via `flutter_lints`) forbids it. The rule above is "relative **inside** `lib/`".
  - Some IDE "optimize imports" actions reinsert `package:` self-imports — if that happens, convert
    them back to relative before committing.

### Formatting (user rule — MANDATORY)
- **Never run `dart format`** (or any auto-formatter) on this codebase — not interactively, not as
  part of a verification step, not in scripts, workflows, or commit hooks.
- The code is written and arranged by hand; the formatter rewrites it in ways the user does not
  want (wrapping, alignment, line breaks).
- When editing, match the style of the surrounding code by hand. If the formatter was already run
  on a file, leave it as-is — do not "re-fix" it.

### Core Principles:
- **Const First**: (MANDATORY) ALWAYS use `const` for widgets and classes whenever possible. This is a fundamental requirement for performance and widget tree optimization.
- **Single File Principle**: (MANDATORY) Every class, widget, model, or entity MUST reside in its own separate file. Declaring multiple model/response classes in a single file (e.g. UserModel and LoginResponse in the same file) is strictly forbidden.
- **Explicit Typing**: (MANDATORY) Always specify types (e.g., `final int count = 0;`). Avoid `var` unless the type is redundant.
- **Strong Typing (No Stringly-Typed APIs)**: (MANDATORY) Never use raw String constants for action type switching, callbacks, or filter type identification. Always use strongly-typed Enums to prevent typos, improve discoverability, and guarantee compiler type safety.
- **DRY & SOLID**: Avoid duplication. Each file/function must have a single responsibility.
- **Method Extraction**: Always extract non-trivial callbacks and repetitive UI logic out of the `build` function.

---

## 3. Performance & Logic

| Area | Mandatory Standard |
| :--- | :--- |
| **Widgets** | Use `const` constructors wherever possible. |
| **Logic** | Avoid heavy computations in `build()`. Use isolates or caching for heavy tasks. |
| **Interactions**| Use **`.onTap()`** extension or `GestureDetector` over `InkWell`. |
| **Logging** | Always use `Log` utility (`Log.success`, `Log.error`, `Log.warning`, `Log.info`, `Log.debug`) from `lib/core/utils/log.dart` for console logging. **Never use raw print or debugPrint.** |
| **Confirmation**| (MANDATORY) Always require user confirmation before destructive actions (Delete, SignOut). |
| **Loading** | (MANDATORY) Use `Skeletonizer` shimmer placeholders for all feature-level loading/fetching states. Never use generic `CircularProgressIndicator` or raw spinners for loading screens. `Skeletonizer` **wraps the real success widget** fed with the model's `mock` — never build a separate `*_skeleton_widget.dart`. Always render through `StateStatus` + `StateBuilder`. See `05_networking_and_data_layer.md` §5. |
| **Refresh** | (MANDATORY) Always wrap scrollable lists, grids, and scroll views with a `RefreshIndicator` (where logically appropriate) to support standard pull-to-refresh behavior. |


---

## 4. Localization (easy_localization)
The project uses `easy_localization` package for multi-language support.

- **Usage**: Use the `.tr()` extension on strings (e.g., `'auth.login.title'.tr()`).
- **Keys**: All translation keys must be defined in the JSON files under `assets/translations/`.
- **Naming**: Keys in JSON should be in `snake_case`.
- **Arguments**: Use named arguments in `.tr()` if needed (e.g., `'home.welcome_user'.tr(namedArgs: {'name': 'Ahmed'})`).
- **Consistency**: (MANDATORY) Always ensure that all localization files (e.g., `ar.json` and `en.json`) are perfectly synchronized. Every key added to one file MUST be added to all others with the same structure and nesting.

### Extensions

All extensions live in `lib/core/extensions/`, grouped by the type they extend — `string/`, `num/`,
`date_time/`, `list/`, `context/`, `widget/` — one file per concern. Import the barrel
`core/extensions/extensions.dart` to get all of them.

- **Adding one**: put it in the file matching the type *and* concern. Never create a catch-all
  `extensions.dart` with everything in it.
- **Null checks**: use `isNullOrEmpty` / `isNotNullOrEmpty` (and `isNullOrBlank` for form validation,
  where `'   '` counts as no input) instead of `x == null || x.isEmpty`. For numbers the equivalent
  pair is `isNullOrZero` / `isNotNullOrZero`, plus `isNullOrNegative`, `orEmpty`, `orZero`.
- **Dependency-free files**: `string/string_digit_extensions.dart` must stay free of Flutter imports
  so the data layer can use it without a cycle back through `app_router`.

### Arabic digits (MANDATORY)

The app is Arabic-first, so an Arabic keyboard produces Arabic-Indic digits (`٠١٢…`). `int.parse` /
`double.parse` do not understand them — they throw or silently fall back to `0`, and a backend that
expects `0550000000` rejects `٠٥٥٠٠٠٠٠٠٠`.

- **Normalize at the network boundary**: every numeric user input in a request model's `toJson()` —
  phone, OTP, amount, national ID — must be `value.toEnglishDigits`
  (`lib/core/utils/digit_extensions.dart`). See `features/auth/data/model/requests/` for the pattern.
- `ParseUtils.ensureInt` / `ensureDouble` and `String.toDouble()` already normalize, so parsing an
  Arabic-Indic string is safe.
- `toArabicDigits` is the reverse — **display only**. Never send it to an API.

### Translation file format (MANDATORY)

`assets/translations/{ar,en}.json` follow one fixed layout. Both files must stay identical in
structure, key order, and nesting — only the values differ.

1. **One top-level object per feature.** The object name is the feature folder name under
   `lib/features/` (`auth`, `more`, `profile`, `edit_profile`, `notifications`, `chat`,
   `contact_us`, `faq`, `static`, `wallet`, `payment`, `home`, `services`, `my_orders`,
   `order_details`, `order_result`, ...). Cross-cutting groups that are not features get their own
   top-level object: `app`, `common`, `validation`, `errors`, `router`.
2. **No flat keys at the root.** Every string lives inside a feature object. `"save": "..."` at the
   root is a bug; it belongs in `common`.
3. **One blank line between every top-level object.** This is the visual separator between features —
   keep it when adding or removing a feature.
4. **Ordering — common first, app-specific after.** The file has two halves:
   - *Common* (reusable in any app built from this template, in this order):
     `app`, `common`, `validation`, `errors`, `router`, `intro`, `auth`, `layout`, `more`,
     `profile`, `edit_profile`, `notifications`, `chat`, `contact_us`, `faq`, `static`, `wallet`,
     `payment`.
   - *App-specific* (this project's domain, after the common half):
     `home`, `main_categories`, `sub_categories`, `services`, `service_details`, `my_orders`,
     `order_details`, `order_result`.
   A new feature goes in the half it belongs to, at the end of that half.
5. **A feature owns its strings.** A widget under `lib/features/<x>/` reads from `<x>.*`, plus the
   shared `common.*`, `validation.*`, `errors.*`, `router.*`, `app.*`. Never reach into another
   feature's namespace — if two features need the same word, either promote it to `common` or
   duplicate it under each feature. Features must stay independently copy-pasteable.
6. **Sub-nesting** is allowed one level deep for flows inside a feature
   (`auth.login.*`, `auth.otp.*`, `auth.forgot_password.*`, `layout.nav_bar.*`).
7. **Don't leave dead keys.** Delete a feature's object when the feature is removed.

---

## 5. Styling, Spacing & Assets

### Spacing & Sizing:
- **Extension**: (MANDATORY) Use `.ph` (pixel height) and `.pw` (pixel width) from `lib/core/extensions/num_extension.dart`.
- **Usage**: `16.ph` instead of `SizedBox(height: 16)`.

### Typography:
- **Standard**: (MANDATORY) Use `AppStyles` from `lib/core/theme/app_typography.dart`.
- **Example**: `Text('...', style: AppStyles.s14Medium.secondary)`. Never hand-write a `TextStyle`.

### Assets:
- **Manager**: (MANDATORY) Use `AppAssets` from `lib/core/assets/app_assets.dart`.
- **No Hardcoding**: Never use raw strings for image/svg paths.

---

## 6. Error Handling

### Error Propagation:
- **No Silent Failures**: Never let errors fail silently.
- **Repository Responsibility**: Error handling and mapping to `Failure` happens in the repository or data source.
- **ApiResult**: (MANDATORY) Repositories must return `ApiResult` (from `lib/core/network/interfaces/api_result.dart`) to wrap success and failure.
- **No try/catch in Cubits**: Cubits should NOT use try/catch for API calls. They use `.fold()` on the `ApiResult` returned by repositories.
- **Exceptions > Either**: Do NOT use `Either` or `dartz`. Use `ApiResult` instead.
- **Backend Messages**: (MANDATORY) Always use the message coming from the backend for both success and error notifications. NEVER write or use hardcoded messages from your side. Distinguish between internet errors, server errors, etc., but prioritize the message field from the API response.

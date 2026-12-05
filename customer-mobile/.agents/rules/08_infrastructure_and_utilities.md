# 08. Infrastructure and Utilities

This document defines how to interact with managers, safety parsing, and navigation helpers.

---

## 1. Core Utilities

| Utility | Purpose | Mandatory Usage |
| :--- | :--- | :--- |
| **`Utils`** | General Helpers | `lib/core/utils/utils.dart`. |
| **`ValidationUtils`**| Data Safety | Use for email and phone validation (`lib/core/utils/validation_utils.dart`). |
| **`AppRouter`** | Navigation | Use `AppRouter.router` or `context.go/push`. |

---

## 2. Interaction Managers (`lib/core/services/`)
Always use these pre-built services to maintain consistent UI/UX.

| Manager | Purpose | Key Function |
| :--- | :--- | :--- |
| **`Alerts`** | UI Feedback | `dialog`, `bottomSheet`, `confirmDialog`, `snack`, `success`, `error`. |
| **`AppRouter`** | Routing | Use `AppRouter.router.go()` / `context.go()` / `context.push()`. |

---

## 3. Localization and Assets
- **Localization**: (MANDATORY) Use `key.tr()` (via `easy_localization`).
- **Assets**: Use the `Photo` extension on strings: `'logo'.png()` or `'home'.svg()`.
- **Strings**: Keys are namespaced by feature — `'<feature>.<key>'.tr()` (e.g. `'wallet.my_wallet'.tr()`),
  plus the shared `common.*`, `validation.*`, `errors.*`, `router.*`, `app.*` groups.
  See the *Translation file format* section in `09_coding_standards_quality.md` for the required
  layout of `assets/translations/{ar,en}.json`.

---

## 4. Common Helpers
- **`Formatter`**: Methods for Date/Time formatting in `lib/core/utils/extensions.dart`.

---

## 5. Global Extensions (`lib/core/utils/extensions.dart`)

### Context
- **`context.theme`**: Get theme data.
- **`context.textTheme`**: Get text theme.
- **`context.colorScheme`**: Get color scheme.
- **`context.isDark`**: Check if dark mode is active.

### num (Spacing)
- **`16.ph`**: Vertical spacing (SizedBox).
- **`12.pw`**: Horizontal spacing (SizedBox).

### Widget
- **`.sliverBox`**: Wrap widget in `SliverToBoxAdapter`.
- **`.sliverPadding`**: Wrap in sliver with 16px horizontal padding.

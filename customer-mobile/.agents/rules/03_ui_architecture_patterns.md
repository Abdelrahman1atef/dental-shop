---
trigger: always_on
---

# 03. UI Architecture Patterns (S-S-W)

This document defines the **Screen-Section-Widget (S-S-W)** pattern for building user interfaces, adapted for this project's **View-Section-Widget** naming.

---

## 1. The V-S-W Layers

| Layer | Responsibility | State Management | Logic & Interaction |
| :--- | :--- | :--- | :--- |
| **View** | Orchestration & Router Entry | **None** (Stateless) | Entry point: Calls **Sections**. |
| **Section** | Layout Grouping & Interaction | **BlocBuilder/Listener** | Logic hub: Cubit calls, Dialogs. |
| **Widget** | Pure UI Presentation | **None** | Data via params, callbacks only. |

### I. View (`.../presentation/views/`)
- **Stateless by Default**: MUST be `StatelessWidget`.
- **Router Entry**: This is the file referenced in the `router.dart` file.
- **Single Duty**: Contains `Scaffold` and calls **Sections**.
- **No `appBar` slot**: The AppBar lives inside the body as a plain widget — never in
  `Scaffold(appBar:)`.
- **Edge-to-edge**: **No `SafeArea`** — the design runs under the status bar; AppBar/header
  widgets add the top inset via `MediaQuery.paddingOf(context).top` (see
  `.agents/rules/00_global_rules.md` §14).
- **No Rendering Logic**: Strictly no `BlocBuilder`, `BlocConsumer`, or `BlocListener` in the `build` method. It must only orchestrate the overall layout by containing sections.

### II. Section (`.../presentation/sections/`)
- **Logic Hub**: All Cubit interactions and business logic reside here.
- **Bloc Builders**: (MANDATORY) All `BlocBuilder`, `BlocConsumer`, and `BlocListener` widgets MUST reside in the Section layer, never in the View.
- **No Direct UI Layout**: Sections should only orchestrate state-dependent routing/logic and must not contain verbose UI layout code. Instead, delegate rendering of success, error, and loading states to dedicated widgets (e.g. content widgets or skeleton widgets).
- **Single File**: NEVER place multiple classes or widgets in the same file.
- **Responsibilities**: Handles navigation, showing dialogs/snackbars, and requesting permissions (camera, files, etc.).

### III. Widget (`.../presentation/widgets/` or `lib/core/common/widgets/`)
- **UI Only**: ZERO business logic or direct Cubit/Bloc access. No `BlocBuilder` or cubit reads/watches are allowed inside widgets.
- **Data via Parameters**: Receives all data via constructors.
- **Project Specific**: Use project core widgets whenever possible.
- **Single File Principle**: **CRITICAL**: Every widget MUST be in its own dedicated file. No file should contain more than one class.
- **Keep Widgets Small**: (MANDATORY) Always decompose complex components (like card widgets, list items, forms) into small, single-responsibility widgets, with each widget residing in its own dedicated file. Avoid verbose inline widgets or helpers.
- **Widgets > Functions**: Always use dedicated widget classes for UI components instead of helper functions returning widgets.
- **Bottom Sheets**: (MANDATORY) Any BottomSheet content must be refactored into its own dedicated widget class in a separate file, and that class must be built on the core `AppSheet` and opened with `Alerts.bottomSheet` — never a hand-drawn panel or a raw `showModalBottomSheet`. See *Bottom sheets* in `.agents/rules/07_core_widgets_design_system.md`.

### The 10-file rule (MANDATORY)

**A `widgets/` folder may hold at most 10 `.dart` files directly.** The 11th is the signal to group
them into subfolders — never a reason to merge two widgets back into one file.

- Group by **the screen or the component the widgets build**, not by widget type. `widgets/card/`,
  `widgets/filter_sheet/`, `widgets/header/` — not `widgets/buttons/`, `widgets/texts/`.
- A subfolder that would hold a single file does not earn its own folder; leave that widget at the
  top level of `widgets/`.
- Apply the same limit recursively: a subfolder that reaches 11 files gets split again.
- The limit is per directory, and it counts only that directory's own files — a `widgets/` folder
  with 3 loose files and 4 subfolders is fine.
- The same rule applies to `presentation/sections/` and to `lib/core/common/widgets/`, which is
  already grouped this way (`buttons/`, `inputs/`, `state/`, `layout/`, ...).

```
presentation/widgets/          # 20 widgets, grouped — not 20 loose files
├── auction_card/
│   ├── auction_card.dart
│   ├── auction_card_image.dart
│   ├── auction_card_footer.dart
│   └── auction_status_badge.dart
├── filter_sheet/
│   ├── auction_filter_sheet.dart
│   └── auction_filter_field.dart
├── auctions_header.dart       # loose: belongs to no group
└── auctions_empty_placeholder.dart
```

Why: a flat folder of 30 files stops being navigable, and the grouping is the only cheap signal of
which widgets belong to which part of the screen. Imports stay relative, so a move is mechanical.

---

## 2. Reusability & Performance

### Reusability Guide
- **View Specific**: Place in `features/X/presentation/widgets/`.
- **Feature Wide**: Place in `features/X/presentation/widgets/`.
- **App Wide**: Move to `lib/core/common/widgets/`.

### Performance Rules
1. **Const Constructors**: Use `const` wherever possible.
2. **Spacing**: Use `num` extensions (`16.ph`, `12.pw`) from `core/utils/extensions.dart`.
3. **Typography**: Use `AppStyles` from `lib/core/theme/app_typography.dart` (e.g., `AppStyles.s16Bold.primary`, `AppStyles.h1`).


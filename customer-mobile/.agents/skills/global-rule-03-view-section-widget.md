---
name: global-rule-03-view-section-widget
description: Load when creating or reviewing any screen (View, Section, Widget files) in this repo — applies Global Rule 03: the View-Section-Widget pattern, edge-to-edge with no SafeArea, no Scaffold appBar slot.
---

# Skill: Global Rule 03 — View-Section-Widget Pattern

Source: `.agents/rules/00_global_rules.md` §3.

## The Rule

**View** (`presentation/views/`) — Scaffold only:
- Contains only a `Scaffold`. No `appBar` slot. No `SafeArea` — the design is **edge-to-edge**.
- `body:` receives exactly one `XxxBodySection()`; `floatingActionButton` /
  `bottomNavigationBar` slots get their dedicated Sections.
- Zero logic, zero styling, zero `BlocBuilder`, zero `Padding`, zero `Column` in the view.

**Section** (`presentation/sections/`) — logic + layout bridge:
- All `BlocBuilder` / `BlocListener` / `BlocConsumer` live here. Cubit calls, dialogs, navigation.
- `XxxBodySection` is always `Column[AppBarSection, Expanded(content)]`.
- No design code: no colors, no padding, no decoration, no text styles — hand those to widgets.

**Widget** (`presentation/widgets/`) — pure UI:
- Data via constructor params, callbacks out. No `context.read`, no Bloc.
- Max ~100 lines per file — split aggressively (single-file-per-widget).
- 10-file rule per `widgets/` / `sections/` folder → group into subfolders past 10 files.

AppBar sections are plain `StatelessWidget`s (no `PreferredSizeWidget`) that also own the
status-bar inset (see `global-rule-14-styling`) since there is no SafeArea.

## How to Apply

- Write the view first: `Scaffold(body: const XBodySection())` — then resist adding anything.
- Put the `Column` + header + `Expanded` in the *Body Section*, never in the view.
- When a section starts mixing layouts, extract a widget; when a widget passes 100 lines,
  extract sub-widgets in the same folder.

## Focus Checklist

### Productivity
- Reuse `CustomAppBar`, `AppSheet`, `StateBuilder` from `core/common/widgets/` so sections
  stay thin.

### Code Quality
- The layering test: View has no imports from `cubit/`; Widget has no imports from `cubit/`.

### Scalability
- New screens = new section/widget files only — views and sections rarely grow.

### Debug
- BlocBuilder inside a view or `context.read` inside a widget are the two smoke-test smells —
  grep for them after writing (`BlocBuilder<` in `views/`, `context.read` in `widgets/`).
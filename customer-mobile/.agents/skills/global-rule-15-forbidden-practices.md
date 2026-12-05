---
name: global-rule-15-forbidden-practices
description: Load as a final self-review before finishing any task, or when code review is requested — applies Global Rule 15: the full forbidden-practices blacklist.
---

# Skill: Global Rule 15 — Forbidden Practices (Self-Review)

Source: `.agents/rules/00_global_rules.md` §15.

## The Rule (Blacklist)

- Logic, `BlocBuilder`, or widgets directly inside **Views** (Scaffold slots only).
- The **`appBar` slot** on `Scaffold` — the AppBar lives inside the body Column as a plain widget.
- **`SafeArea`** anywhere — the app is edge-to-edge; headers own the insets.
- **Design code** (colors, padding, decoration, text styles) inside **Sections**.
- **UI helper methods** in any class (`_buildHeader()`, `_buildCard()`, ...) — use widget classes.
- Hardcoded colors or text styles (incl. hex literals).
- Business logic inside **Widgets** or **Views**.
- Direct API calls inside UI; direct DB/API calls inside a **Repository**.
- Widget files over **~100 lines**; duplicated features or code.
- **Equatable, Freezed, copyWith-generators**, json_serializable, build_runner, `.g.dart`,
  `.freezed.dart` — for states *and* models.
- `context.read` inside **Widgets**.
- `dart analyze` warnings or errors left unresolved.
- `BlocProvider` inside Views/Sections/Widgets; `MultiBlocProvider` for app-wide feature cubits.

## How to Apply (pre-push self-review)

1. `dart analyze` — zero issues, else stop.
2. Grep your changed files for the blacklist tokens:

```powershell
Get-ChildItem lib -Recurse -Filter *.dart | Select-String -Pattern "SafeArea|appBar:|BlocProvider\(|context\.read|Color\(0x|0xFF[0-9A-Fa-f]{6}"
```

3. New/edited views: confirm only `Scaffold` + one `BodySection` + optional FAB/bottom-bar slots.
4. New/edited widgets: confirm no `BlocBuilder`, no `context.read`, < 100 lines.
5. Confirm no file was added with a `_build<X>()` helper method.

## Focus Checklist

### Productivity
- The blacklist covers ~90% of review comments — reading it once beats a five-round review.

### Code Quality
- Each violation maps to a positive: move logic → section, move design → widget.

### Scalability
- The 100-line + 10-file rules keep folders navigable at 36 features.

### Debug
- Runtime layout mystery → check the two layout offenders first: stray `SafeArea` (ghost gaps)
  and layout-in-view (missing Expanded scoping).
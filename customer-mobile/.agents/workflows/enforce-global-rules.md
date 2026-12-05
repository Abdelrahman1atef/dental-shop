# Enforce Global Rules — Compliance Scan & Auto-Fix

> **Trigger**: say **"rules check", "enforce rules", "rule violation", "check compliance"** — or
> run this workflow whenever code misses the conventions or a rule is reported broken.
> Source of truth: `.agents/rules/00_global_rules.md` (16 sections) + the per-rule skills in
> `.agents/skills/global-rule-*.md`.

---

## 1. What This Workflow Does

| Step | Action |
|:---|:---|
| 1 | Load `.agents/rules/00_global_rules.md` (rules may have changed since the scan patterns were written — if a scan flag contradicts the doc, the doc wins and this workflow is updated in the same change). |
| 2 | Run the **verification matrix** below over `lib/`. |
| 3 | Produce a `file:line` violation report grouped: **critical** (must fix) / **moderate** (fix) / **informational** (report only). |
| 4 | **Auto-fix** every critical & moderate item using the fix recipes in §3. |
| 5 | Re-scan the changed files only, then `dart analyze` — zero warnings is the exit gate. |

---

## 2. Verification Matrix (scan `lib/`, group by rule)

Run these checks; every hit that is NOT already an example inside `.agents/` docs is a violation.

**§3/§15 — View-Section-Widget, edge-to-edge**

| # | Check | Command |
|:---|:---|:---|
| V1 | `SafeArea` anywhere | `Select-String -Path lib/**/*.dart -Pattern "SafeArea"` |
| V2 | `Scaffold(appBar:)` slot | `Select-String -Path lib/**/*.dart -Pattern "^\s+appBar:"` |
| V3 | `PreferredSizeWidget` | `Select-String -Path lib/**/*.dart -Pattern "PreferredSizeWidget"` |
| V4 | `BlocBuilder/Listener/Consumer` inside `views/` | `Select-String -Path lib/features/*/presentation/views/*.dart -Pattern "BlocBuilder<|BlocListener<|BlocConsumer<"` |
| V5 | `context.read` / `BlocProvider.of` inside `widgets/` | `Select-String -Path lib/features/*/presentation/widgets/*.dart -Pattern "context\.read<|BlocProvider\.of<|BlocBuilder<"` |
| V6 | Layout/`Column`/`Padding` directly in a View body | grep views for `body: Column(` / `body: Padding(` |
| V7 | `BlocProvider(` outside `router/` | `Select-String -Path lib/features/*/presentation -Pattern "BlocProvider\("` |
| V8 | Widget files >100 lines | `Get-ChildItem lib/features -Recurse -Filter *.dart -Path *presentation/widgets*` then line counts |
| V9 | UI helper methods (`_build<X>()` returning widgets) | `Select-String -Pattern "Widget _build[A-Z]|_buildHeader"` |

**§5 — State Management**

| # | Check | Command |
|:---|:---|:---|
| S1 | Sealed/Equatable/Freezed states | `Select-String -Pattern "sealed class|with Equatable|@freezed|part '.*\.freezed"` |
| S2 | Hand-rolled status ladders (`if (state.isLoading)`) instead of `StateBuilder` | grep `isLoading` outside `StateBuilder` usage |
| S3 | `PagingController` without `dispose()` in `close()` | grep `PagingController(` then check cubit `close()` |
| S4 | `emit(` new state built from scratch instead of `copyWith` | grep `emit(MyState(` |

**§9/§10/§11 — Data & Networking**

| # | Check | Command |
|:---|:---|:---|
| N1 | `Dio(`/`http.`/`http://` URLs in features | `Select-String -Path lib/features -Pattern "Dio\(|package:http|http\.get|http\.post"` |
| N2 | API calls in `repo/` (must go through Data Source) | grep `apiConsumer` inside `data/repo/` |
| N3 | Raw envelope parsing (`json['data'] as`) in data sources | `Select-String -Pattern "json\['data'\] as|json\['status'\] as"` |
| N4 | Direct casts in `fromJson` (`as int`/`as String`) instead of `ParseUtils` | `Select-String -Path lib/features -Pattern "as int|as String"` (filter `fromJson` context) |
| N5 | Hand-written `XResponse` envelope classes | grep files named `*response.dart` wrapping status/message |
| N6 | Raw `try/catch` around API calls in cubits | grep `try {` in `cubit/` |
| N7 | Hardcoded error strings (`userMessage` bypass) | grep `SnackBar` with string literals |

**§12 — Localization**

| # | Check | Command |
|:---|:---|:---|
| L1 | Arabic/English literals inside UI strings | `Select-String -Pattern "'[^']*[\u0600-\u06FF][^']*'|'[A-Za-z][^']{3,} *[A-Za-z]{3,}'"` in `presentation/` |
| L2 | `context.l10n` usage | `Select-String -Pattern "context\.l10n"` |

**§6/§14/§13 — Models, Styling, Code Style**

| # | Check | Command |
|:---|:---|:---|
| M1 | Generated code artifacts | `Select-String -Pattern "@JsonSerializable|\.g\.dart|build_runner|@freezed"` |
| M2 | Hex literals in features | `Select-String -Pattern "0xFF[0-9A-Fa-f]{6}|Color\(0x"` |
| M3 | `package:public_services` / self `package:` imports inside `lib/` | `Select-String -Path lib -Pattern "package:public_services"` |
| M4 | Raw `SizedBox` for spacing | grep `SizedBox(width: 16|SizedBox(height: 16` etc. — must use `.ph/.pw` |
| M5 | `dart analyze` warnings/errors | `flutter analyze` |

**§8 — DI / Router**

| # | Check | Command |
|:---|:---|:---|
| D1 | `MultiBlocProvider` wrapping app root for feature cubits | grep `MultiBlocProvider` in `app.dart`/`main.dart` |
| D2 | Cubit fetched with `GetIt.I` directly | `Select-String -Pattern "GetIt\.I|get_it.*\.get<"` |

---

## 3. Fix Recipes (critical & moderate must be fixed here)

### R-V1 SafeArea → edge-to-edge (§14)
- Remove the `SafeArea` wrapper. Add the status-bar inset to the AppBar/header widget of that
  screen: `final double topInset = MediaQuery.paddingOf(context).top;` then
  `EdgeInsetsDirectional.only(top: topInset)`.
- If the screen is a sheet (`SafeArea(top: false, ...)`), drop the wrapper and let the sheet's
  own chrome handle the bottom inset (check `core/common/widgets/sheets/app_sheet.dart`).
- Bottom-pinned bars: `MediaQuery.paddingOf(context).bottom`.

### R-V4/V5 Bloc access in wrong layer
- View with `BlocBuilder` → move the state block into a Section; the view keeps
  `Scaffold(body: XBodySection())`.
- Widget with `context.read` → hoist: pass data + callbacks as constructor params; the parent
  Section does the reads.

### R-V6 Layout in View
- Wrap into the BodySection: `Column[HeaderSection(), Expanded(ContentSection)]` in
  `<feature>_body_section.dart`, view body becomes `const XBodySection()`.

### R-V7 BlocProvider in presentation
- Move to the feature router's `GoRoute.builder`:
  `BlocProvider(create: (_) => locator<XCubit>()..init(), child: const XView())`.

### R-V8 Widget > 100 lines
- Split into sub-widgets in the same folder (keep the 10-file rule: >10 loose files → new
  subfolder). Do NOT merge or pad.

### R-S2 Hand-rolled status ladder
- Replace with `StateBuilder<T>(status: ..., loading: skeleton, onRetry: ..., builder: ...)`.
  Error/empty via `AppStateMessage`. Submit actions use `CustomButton(isLoading:)` +
  `BlocListener`.

### R-N4 Raw casts in fromJson
- Replace with `ParseUtils.ensureInt/String/Double/Bool/List`.

### R-N6 try/catch in cubit
- Remove; the data source/interceptor returns `ApiResult` — use `.fold()`.

### R-L1 Hardcoded string
- Move to `assets/translations/{ar,en}.json` (both files, in the right feature group), use
  `'feature.key'.tr()`.

### R-M2 Hex literal
- Add/extend `AppColors` in `core/theme/app_colors.dart`; reference by name.

### R-M4 Raw SizedBox
- Replace with the `AppSizes` extensions: `16.ph`, `12.pw`.

### R-M5 Analyzer noise
- Fix every warning/error in changed files; only pre-existing unrelated noise stays, listed in
  the report.

---

## 4. Exit Gate (MANDATORY — do not skip)

1. `flutter analyze` → **zero** warnings/errors on the changed files (whole project preferred).
2. Re-run the matrix commands **only on changed files** → zero critical/moderate hits.
3. If a fix changes state shape or a route, run `flutter test` (even the single
   `test/widget_test.dart`).
4. Add/update translation keys symmetrically in `ar.json` + `en.json`.
5. **Rule-bug rule**: if the scan found a pattern that contradicts `00_global_rules.md`, fix
   the doc and the matching `global-rule-*.md` skill in the same change.
6. Hand the user the final violation report (before/after counts), or a clean bill.

## 5. Escalation — report only (do NOT auto-fix without asking)

- Anything that changes a **public API contract** or cascades across features (>3 features
  affected by one fix) — fix the clearest 1–2, then present the plan.
- Violations outside this repo's conventions that are actually *repo-wide deliberate* patterns
  (e.g. existing `SizedBox` spacing) — flag in the report and ask before mass-rewriting.
- Missing translations for new keys — add both locales, but if a whole locale group is missing,
  report it.
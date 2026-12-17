# WEB-00 evidence and review

Baseline 951fa248597c9f740955c53ebbec0e369197057e on Windows, Node 24.12.0, npm 11.8.0. Production inventory excludes .test files and src/test helpers. TypeScript AST scan of both src trees counted JSX opening or self-closing controls, links, forms or elements with on* handlers once each. Direct api.get/list/mutate/binary sites matched by method and parameter-normalized path. Separate architecture scan includes additional sources.

|Measure|Customer|Super Admin|
|---|---:|---:|
|Explicit paths + fallback|8 + 1|21 + 1|
|Design units|41|34|
|TS and TSX modules / TSX subset|36 / 17|64 / 35|
|Named function components|20|36|
|Interactive sites / buttons / forms / tables|117 / 42 / 3 / 2|430 / 188 / 34 / 16|
|API sites / literal distinct matches|26 / 20|134 / 122|
|Distinct IDs with dispatch and provisional match|23|127 including UX-021|
|Architecture sources / resolved edges|37 / 81|67 / 179|
|Checker self-tests and architecture contract|9 + 1 pass|9 + 1 pass|
|npm.cmd test with 4096 MiB heap|213 pass in 27 files|538 pass, 5 fail in 55 files|
|Clean tsc and Vite build, JS kB / gzip|700.53 / 214.95|877.70 / 253.30|
|CSS kB / gzip|53.37 / 11.50|42.16 / 9.88|

Both installed workspaces passed architecture and typechecking. ESLint completed but npm.cmd run lint could not launch missing stylelint. Builds lacked installed Inter and Cairo. npm.cmd run format:check reported 69 and 138 files respectively. Diagnostic --end-of-line auto passed both. No formatting applied.

Isolated git archive of the same HEAD, npm.cmd ci --ignore-scripts --no-audit --no-fund, npm.cmd run build and npm.cmd run lint completed for both. Engine warnings for stylelint 18.2 and write-file-atomic 8 require a newer supported Node patch. Both builds emit one large JS chunk above Vite warning threshold. React tests repeated with shared sources and fixtures. Initial isolated admin run omitted AdminIdentity.php and skipped two tests. Restore this tracked fixture in the archive for valid comparison. See UX-016–018 for baseline failures. Ledger diagnostics compare backslashes with forward slashes and rawMoments expects a slash-delimited panel. Keep these checks intact.

The final isolated rerun included backend/app/Identity/AdminIdentity.php as a read-only fixture and reproduced the table totals. No Laravel execution. Repository meta check python scripts/architecture/verify_architecture.py --scope meta failed one of 138 tests. scripts/architecture/test_screen_grants.py:41 expects forward slashes in the ShipmentsPanel diagnostic. Windows returned backslashes. Record separately from both passing React architecture suites.

No explicit native dialog, disclosure details, tab role or aria-modal declaration surfaced in the production TSX scan. Review conditional sections in the maps before assuming modal behavior. Source sites are locators, not unique user tasks.

## Acceptance protocol

- Functional review traces decision → FR/BR → journey and child → operation and guard → component state → TC and result. Use synthetic happy, denied, malformed, boundary, race, stale session, interrupted mutation and recovery cases. Preserve existing checks. Test architecture and design checkers with valid and deliberately invalid fixtures. No waiver inferred from a pre-existing failure.
- Engineering review requires scoped type, lint, format, architecture, runtime schema, regression and build evidence, no secret leakage, no weakened baselines, unchanged contracts and named dispositions for failures. Security gates are workflow-specific.
- UX review compares steps, lost input, focus and recovery with the initial path. Visual direction needs actual references per DESIGN_SYSTEM. Later visual regression needs separate authorization, matched fonts, data, viewport, locale and theme, reviewed diffs and explicit reviewer sign-off. Keyboard, screen reader, contrast and zoom checks remain outstanding. Component tests cannot establish visual or WCAG conformance.
- Performance proposals use the measured gzip baseline, no unexplained growth, aim for 15% less entry JS, inspect route chunks above 150 KiB gzip. Budget thumbnails 150 KiB, hero 300 KiB. Check font subsets, preload only critical faces, stable dimensions, offscreen loading, request counts, render counts, zero avoidable duplicate reads or theme requests. Compare cold and warm lab runs separately from production p75 LCP ≤2.5s, INP ≤200ms, CLS ≤0.1. No browser timings, network traces or field evidence collected.
- Verify public localized titles, descriptions, canonical, hreflang, crawlable links, sitemap, robots, actual public product schema and missing resources. Keep private and admin content protected and noindex. Record SPA status limitations separately. No SSR or endpoint changes.
- Done requires current evidence, reviewed exceptions, independent functional, engineering, UX, visual and accessibility decisions, plus a separate launch decision. WEB-00 exit pending independent review. Static site coverage does not certify every FR/TC, dynamic branch, permission combination or workflow reachable. Browser, E2E, CI, deployment and unrelated builds were not run.

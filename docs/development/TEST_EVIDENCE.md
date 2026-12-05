# Test evidence

## 2026-12-05 — FOUNDATION-01

Environment: Windows, PHP 8.3.36, Composer 2, Node 24.12.0, npm 11.8.0, Python 3.10 and isolated MySQL 8.4. The [status](PROJECT_STATUS.md) records the Git identity available for this run.

| Result | Command or check | Observed evidence |
| --- | --- | --- |
| PASS | Backend `composer install --no-interaction --prefer-dist` | Existing lock accepted. Composer completed package discovery. |
| PASS | Backend `composer validate`, `composer check-platform-reqs`, `composer audit` | Manifest and platform passed. No advisories. |
| FAIL | Backend `composer validate --strict` | Existing exact Laravel pin produces a Composer advisory and strict mode exits 1. The manifest and lock are consistent. The pin was retained. |
| PASS | Backend `php vendor/bin/pint --test` | Formatting passed after targeted fixes. |
| PASS | `DENTAL_MYSQL_TEST=1 php artisan test` in backend | 15 tests, 53 assertions, including localized API failure envelopes, preserved headers, framework CSRF bootstrap, and isolated MySQL integrity. |
| PASS | `docker compose -f compose.foundation.yml config --quiet` and `docker compose -f compose.foundation.yml up -d --wait --wait-timeout 100 testing` | Compose validated. Test service healthy on loopback. |
| PASS | Backend `DENTAL_MYSQL_TEST=1 php artisan test --filter MySqlFoundationTest` | One test and eight assertions. Independent connections, UTC, strict mode, MySQL 8.4, CHECK enforcement, row lock contention and rollback. |
| PASS | Backend `php artisan route:list --json` | Framework routes `/up` and `/sanctum/csrf-cookie`. Zero business routes. |
| PASS | Both web apps `npm ci` and `npm audit` | Independent locks install. Zero reported vulnerabilities. The first generated locks needed a second `npm install --package-lock-only` resolution pass before `npm ci` accepted AJV dependencies. |
| PASS | Both web apps `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm test`, `npm run build` | Five Vitest tests per app. Both builds succeeded with upstream Zod annotation warnings. |
| PASS | Local Node HTTP probe using each actual Vite configuration and a synthetic upstream | Both proxies forwarded the exact CSRF bootstrap path and API v1 fixture. An unrelated Sanctum path did not reach the upstream. |
| PASS | `npx playwright install --only-shell chromium` and both web apps `npm run test:e2e` | One smoke passed per app using the required Chromium headless revision 1255 and the repository Playwright configurations. Initial runs failed because the required revision was absent. The first full browser download timed out, and the headless-only install succeeded. |
| PASS | Both web apps `npx playwright test --config=<temporary configuration>` | One shell smoke per app using the preinstalled Chromium headless revision 1248 through an explicit executable override. The project configuration is unchanged. |
| PASS | `python docs/audit/validate_foundation.py` | 274 canonical operation rows, 144 requirements and rules, 90 source tests, 158 checklist records, 40 scenarios, 41 gate references, agent inventory, 565 local links across 152 Markdown files, and the original S01 digest. The validation also passed from an index-only checkout. |
| PASS | `python docs/audit/validate_docs.py` on an isolated staged snapshot | Historical preservation checks passed, including archived tooling hashes and local navigation. |
| FAIL | `python docs/audit/validate_business_baseline.py` on an isolated staged snapshot | The legacy business-only export filter rejected monorepo links under `exported_navigation_targets_and_anchors`. The active repository links passed foundation validation. |
| PASS | `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | OpenAPI 3.1 draft structure and shared schemas valid. Zero operation paths. |
| BLOCKED | Full OpenAPI operation and DTO validation | S02-V03 remains open. The canonical operation registry is available as source evidence. |
| PASS | Parse `.github/workflows/foundation.yml` and inspect its references | Workflow YAML and backend, web and contract job definitions checked. Referenced local checks ran as recorded here. |
| PASS | `git check-ignore -v`, `git add -n --all`, `git ls-files --stage`, and isolated `git checkout-index --all` | Staged snapshot includes the three locks, workflow, source and documentation. Local variables, generated dependencies, delivery exports and nested Flutter are excluded. Zero Gitlinks. |
| PASS | `git diff --cached --check` on maintained application, workflow and documentation paths | Targeted check passed. |
| FAIL | `git -c core.whitespace=cr-at-eol diff --cached --check` over the full unborn baseline | 99 existing whitespace findings in 28 retained source documents. Original evidence and Markdown hard breaks were preserved. |
| PASS | Pattern and inventory scan of staged Git blobs with Python, ZIP recursion and PDF text and attachments | No matches for common key, token, credential and dump patterns. Scanned 335 staged files and four prior local exports, covering 22,365 nested archive members and 79 PDFs. The previous exports are excluded from Git. |
| NOT RUN | GitHub Actions, PHP 8.4 and Flutter tests | Remote and baseline authorization are pending. Local PHP is 8.3.36. Flutter belongs to the independent checkout. |
| N/A | Business API acceptance and provider sandbox tests | No F01–F14 operations or provider adapters were implemented in this task. Review the [existing gates](../governance/foundation-registers.md) before scheduling affected work. |

The React unit tests use synthetic MSW fixtures. Local checks cover shared mechanics. Live customer/admin cookie isolation, session transitions and the Flutter consumer contract require separate evidence under the affected gates.

## FOUNDATION-02 — Verified remote baseline

[Foundation run 47522894299](https://github.com/Abdelrahman1atef/dental-shop/actions/runs/47522894299) for `9a828daa6db8f5cddc33846fe0745cbe20495410` completed successfully. PASS: backend PHP 8.3.36 and 8.4 with isolated MySQL integration, customer-web and admin-web including Playwright, and contracts. This completes the pending baseline remote and PHP 8.4 checks above.

## FOUNDATION-03 — Correction branch

| Result | Command or check | Observed evidence |
| --- | --- | --- |
| PASS | `php vendor/bin/pint --test`; `DENTAL_MYSQL_TEST=1 php artisan test` | Pint passed. 15 tests, 53 assertions on local PHP 8.3.36. |
| PASS | `docker compose -f compose.foundation.yml up -d --wait --wait-timeout 100 testing`; `DENTAL_MYSQL_TEST=1 php artisan test --filter MySqlFoundationTest` | Dedicated real MySQL service healthy, 1 test and 8 assertions. Service stopped after verification. |
| PASS | Both apps: `npm ci`, `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm test`, `npm run build`, `npm run test:e2e` | 13 tests per app and one Playwright smoke per app with pinned Chromium. Clean installs reported no vulnerabilities. Existing ESLint deprecation and Zod Rollup warnings remained. |
| PASS | `python docs/audit/validate_foundation.py`, `python docs/audit/test_openapi_coverage.py`, `python -m openapi_spec_validator docs/architecture/openapi-draft.json` | Canonical registry parity, local documentation and agent references, six fixtures, and valid OpenAPI structure. Design coverage 2/274, both authored operations gated for release. |
| PASS | Staged Git diff and recursive secret-pattern scan | Scope and ignored paths checked. No credential or database dump signatures in the staged snapshot. |
| BLOCKED | GitHub protected-main API | main is unprotected. Private-repository controls returned HTTP 403 under the current plan. |
| NOT RUN | F14/F01 business acceptance, actual session isolation, Flutter consumer fixtures | Preparation only. CSRF shell and foundation checks supply no session isolation evidence. |

Use the GitHub PR checks for the latest remote results associated with the correction branch SHA.

## FOUNDATION-04 — Workflow and pre-integration checks

- PASS — The reviewed FOUNDATION-03 commit was merged as `da8bca49a19162df4ff5a1e4a250577d9c887dcf` and local main was fast-forwarded. All five jobs in [Foundation run 47526380445](https://github.com/Abdelrahman1atef/dental-shop/actions/runs/47526380445) passed.
- PASS — The Flutter recovery ZIP was read-tested and restored outside the repository. Restored SHA-256 hashes, HEAD, refs and full Git status matched; `git fsck --full --no-dangling` and `git bundle verify` passed. Historical and snapshot scans found no matches for checked key, credential, dump and sensitive file patterns across seven commits and 322 source candidates.
- PASS — In a separate snapshot, `flutter --version`, `dart --version` and `flutter doctor -v` confirmed Flutter 3.47.0, Dart 3.13.0 and an available Android toolchain.
- FAIL (pre-existing) — `flutter pub get --enforce-lockfile` exited 65 before any import. The current `pubspec.yaml` package name `customer-mobile` contains a hyphen and is rejected as a Dart identifier. This file is preserved. Dependency resolution and publish eligibility remain blocked.

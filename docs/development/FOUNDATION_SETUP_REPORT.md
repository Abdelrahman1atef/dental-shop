# Foundation setup report

**FOUNDATION PARTIALLY READY — REMAINING BLOCKERS DOCUMENTED**

## FOUNDATION-01 — 2026-12-05

The existing foundation was corrected in place. The root Git index is the pre-commit review candidate on unborn `main`. The root has no accepted baseline, base SHA, head SHA, remote, synchronization or PR. The GitHub CLI is authenticated. No repository resolved under the authenticated account at the intended name. Existence under another owner or organization depends on the URL supplied by the project owner.

| Finding | Disposition and evidence |
| --- | --- |
| FD-01 — Documentation | The [documentation index](../README.md) covers the business baseline candidate, Governance v39, latest owner decisions, S01–S05, effective S01 v1.2, the canonical 274 operations, traceability, development and existing registers. Local document targets and headings, four external Markdown references, and the exact S01 digest were checked. The draft OpenAPI has zero of 274 operation paths. Full conversion and route/schema evidence remain open under S02-V03. |
| FD-02 — Dependency locks | The existing Composer lock installed and was retained. Both npm lockfiles were absent in the workspace. Added them with the React Hooks dev dependency and verified independent installations using npm ci. Existing direct dependency pins were retained. |
| FD-03 — CI | Reviewed the Foundation workflow and its referenced scripts and fixtures. CI targets PHP 8.3.36 and 8.4, isolated MySQL, both React apps with npm 11.8.0 and Playwright Chromium, documentation, and OpenAPI structure. Local results are recorded in [test evidence](TEST_EVIDENCE.md). Both pinned Chromium smoke tests passed locally. Remote execution and PHP 8.4 verification remain pending. |
| FD-04 — Secrets | Reviewed root ignore and stage eligibility before the candidate was staged. Safe environment examples and synthetic local test configuration are included. The local backend environment, runtime output, dependency caches and delivery archives are excluded. Stage review found no common credential or dump signatures across Git blobs and nested evidence, including extracted PDF text. A read-only check of reachable Flutter history found no matches for selected live-token and private-key formats. |
| FD-05 — Git and Flutter | The independent Flutter checkout remains at `154ca1f383e8ca903fbcc2e6d8dc8b756078962f` on local `main`, with its prior tracked changes and untracked `.agents/`. The root ignores the entire checkout and contains no Gitlink. The [Flutter arrangement](GETTING_STARTED.md#flutter-checkout) requires an owner decision about where its history should live. |
| FD-06 — Laravel API core | Centralized S02/S03 framework error normalization and Arabic/English messages, validation errors, public error headers, server correlation and redacted reporting. Enabled the approved framework CSRF bootstrap route. Automated tests cover both framework CSRF error forms, auth/permission errors, request validation, throttling, and safe errors even with debug enabled. |
| FD-07 — React networking | Both apps validate typed success, list and failure envelopes, retain safe response metadata, constrain transport to same-origin API v1 paths and the fixed CSRF bootstrap, and normalize failures. Query clients and initial auth contexts are independent, safe GET retries are bounded, and mutations have retry and offline resumption disabled. Principal lifecycle and actual session isolation remain gated. |
| FD-08 — React configuration | 30-second request timeout, Arabic default and fallback, RTL/LTR, React Hooks ESLint, strict TypeScript, and same-origin CSRF proxy. Existing Tailwind/shadcn configuration and automated test tooling were retained. |
| FD-09 — Agent instructions | Verified 17 rule categories, 21 skill files and 15 workflow files. Read root and application scope instructions and checked local links. Skills appeared in the current session catalog. On-disk rules and workflows use explicit links and reads. Automatic discovery in other clients remains unverified. The owner handoff is Arabic. |
| FD-10 — Validation | See [actual commands and results](TEST_EVIDENCE.md). Framework and MySQL tests, React checks and builds, Playwright smoke tests with pinned Chromium, audits, Vite proxy probes, documentation, and draft contract validation ran locally. Business implementation and acceptance remain gated. |

### Staged review and onboarding

Root tracking includes code, tests, dependency locks, safe environment templates, approved source references, engineering rules, and CI. Original Governance v39, the archival sources required for provenance and the source review evidence are included after scanning. Generated alternate exports remain excluded under output/. The full baseline whitespace check flagged 99 existing lines in 28 preserved source documents. The targeted check covers application, workflow and maintained documentation areas.

Create or identify the empty private `dental-shop` repository in the intended GitHub account, grant repository access to the authenticated developer account if needed, and provide the HTTPS URL and explicit approval for the initial commit and push. Follow [private GitHub onboarding](GETTING_STARTED.md#private-github-onboarding) for reviewer access and subsequent authorized branches and pull requests. Business work waits for independent review and the [affected gates](../governance/foundation-registers.md).

## Historical setup evidence

The following records describe the preceding setup run.

## Inventory and changes

The initial workspace had a root AGENTS.md, organized business documentation, the Governance v39 archive and approved deltas, S01–S05, and documentation exports. There was no root Git metadata, application project, agent package, or application lockfile. Git was initialized on main with no commit or remote operation. Existing documentation was reused. The original technical evidence and archives remain in place. A separate Flutter checkout appeared during the task and is now at `customer-mobile/`. Its source, dependencies, instructions and configuration were inspected read-only.

The repository now contains `backend/`, `customer-web/`, `admin-web/`, `customer-mobile/`, `docs/`, `.agents/` and `.github/`. The Flutter checkout has independent Git metadata. The root documentation index connects the decision and gate registers, 14 feature references, effective database correction chain, operation index and original traceability records.

The unified technical package and separate `.agents.rar` were unavailable in the initial inventory and existing archives. The active references and agent catalog were reconstructed from the approved source documents. Complete independent semantic reconciliation remains open.

The Laravel framework scaffold is 13.45.0, with PHP 8.3.36, Composer 2.11.1, Sanctum 4.5.0, PHPUnit 12.5.47 and Pint 1.32.3. PHP 8.3 was chosen because the installed release satisfies Laravel 13. The framework starter identity migration was moved out of the executable migration path. The API route file registers no business operations. The React apps use separate npm manifests, same-origin development proxies and isolated QueryClients. Runtime versions are Node 24.12.0, npm 11.8.0 and Docker Engine 29.10.1. See [local setup](GETTING_STARTED.md) for startup commands.

Both web apps pin React 19.3.1, React Router 7.18.7, Vite 7.3.8, TypeScript 5.9.3, Tailwind 4.3.5, TanStack Query 5.108.4, Axios 1.22.0, Zod 4.6.7, i18next 26.3.4, Vitest 4.1.12 and Playwright 1.65.2. Full direct and transitive versions are in the per-application locks. The PHP 8.4 target remains unverified on this workstation. See the [Laravel release compatibility table](https://laravel.com/docs/13.x/releases) and [MySQL LTS release policy](https://dev.mysql.com/doc/refman/8.4/en/mysql-releases.html).

## Agent discovery

Root and scoped AGENTS.md files provide explicit instructions to read the applicable rules, skills and workflows. The 17 rules, 21 skills and 15 workflows were materialized from S05 §7. Automatic discovery of every repository artifact in this running session remains unverified. See the [Codex AGENTS.md guide](https://developers.openai.com/codex/guides/agents-md) and [Codex skills documentation](https://developers.openai.com/codex/skills).

## Evidence and gates

- PASS — Archive CRC checks on the ten existing ZIP files. Existing business baseline reused.
- PASS — Source registry extraction found 274 unique IDs and method/path pairs. No Laravel business routes are registered.
- PASS — `python docs/audit/validate_foundation.py` verified operation row parity, 144 FR/BR records, 90 source tests, agent counts and active links. The old business export validator rejected the larger monorepo navigation because it filters to the business-only export. Its existing evidence was restored from the preserved baseline archive.
- PASS — `python -m openapi_spec_validator docs/architecture/openapi-draft.json` validated the draft document. This validates its shared schemas and structure, with no operation coverage.
- PASS — `composer check-platform-reqs` for the initial Laravel install. `composer audit` reported zero advisories for the initial dependency set.
- PASS — `vendor/bin/pint --test` after formatting. The full `php artisan test` run with MySQL enabled passed four tests and 14 assertions.
- PASS — Laravel served loopback HTTP. `curl.exe` observed 200 at `/up` and a localized 404 envelope with a generated request ID on an unimplemented API path.
- PASS — `docker compose -f compose.foundation.yml config --quiet` and YAML parsing of the workflow. The MySQL image manifest resolved to official MySQL 8.4.13.1 and Compose pins its digest.
- PASS — MySQL 8.4.13 started on separate loopback ports and named volumes. The development schema connection verified UTC, strict mode and utf8mb4. `php artisan migrate --no-interaction` and `php artisan migrate:status` confirmed the two framework infrastructure migrations.
- PASS — With `DENTAL_MYSQL_TEST=1`, `php artisan test --filter MySqlFoundationTest` passed with eight assertions against the isolated test schema, including CHECK enforcement, two independent connections, a row-lock timeout and rollback.
- PASS — Both web apps passed clean `npm ci`, Prettier, ESLint, TypeScript, two tests each (RTL localization and MSW error-envelope handling), production builds and npm audit. Both shells returned HTTP 200 and both proxies returned the expected API 404. Customer Web was assigned port 5175 to avoid an existing listener on 5173.
- Initial failures resolved — The first admin install encountered a registry 404 for a newly resolved TanStack package. The independent admin lock now uses the verified compatible versions. An initial i18next audit advisory was cleared by pinning 26.3.4. ESLint 9 is deprecated upstream and the current lock remains functional. A live Vite process held a customer dependency file during the first clean reinstall. The reinstall passed after stopping that process. Initial MySQL containers reported incomplete anonymous data. Fresh explicit named volumes initialized successfully.
- PASS — Scoped secret-pattern scan found no known private-key or live-token formats in the new application configuration. Git ignores local `.env` files. HTTP rejected an unexpected CORS origin by omitting the allow-origin header. Compose values are synthetic local credentials.
- PASS — Reviewed the new-work diff and ran `git diff --check` using a temporary index with Windows CRLF recognized. S01 SHA-256 matches the S02 baseline. The Flutter repository's own uncommitted changes were left intact.
- BLOCKED — Full OpenAPI conversion and schema/route/example validation. The draft contains no route definitions, and the source operation index preserves the contract text for reconciliation. The effective S01 reference specifies the correction chain. Consolidated physical DDL and slice-specific upgrades still require MySQL evidence.
- NOT RUN — Flutter parser validation, business acceptance tests and scenarios, provider sandboxes, and remote CI. Flutter consumer gates remain open.
- NOT RUN — Local Playwright execution under the repository browser-testing instruction. CI wiring includes the automated smoke suite.
- OPEN — Customer/admin auth, verification and recovery, MFA, permission mapping, contract replay/ETags, inventory and financial integrity, legal eligibility and retention, provider and restore evidence. See the [gate register](../governance/foundation-registers.md).

The next approved implementation sequence begins with F14/F01 after the affected gates and foundation checks are addressed. No business feature development or deployment was performed.

## FOUNDATION-04 mobile stabilization follow-up

The existing Flutter checkout and its history-preserving merge candidate were retained. The Android debug build remains blocked by an invalid application ID in the original user edits. See the [Flutter environment](MOBILE_COMPATIBILITY.md) and [executed checks](TEST_EVIDENCE.md#foundation-04--toolchain-stabilization). The existing identity, security and API consumer gates remain open. iOS build verification is deferred to macOS.

### Android identity and integration completion

The Flutter application is tracked under `customer-mobile/`. Its original seven-commit history is retained as the merge's second parent. The approved Android application ID and namespace are `com.dentalshop.customer`. Android debug APK and Flutter verification are recorded in [test evidence](TEST_EVIDENCE.md#foundation-04--android-identity-and-integration). Independent review and the existing business gates remain open.

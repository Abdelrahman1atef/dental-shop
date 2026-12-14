# Local development

Use PHP 8.3.36 with Composer 2 and PDO MySQL, BCMath, mbstring, OpenSSL, fileinfo, GD, XML and ZIP. The Laravel 13 release supports PHP 8.3 and the design targets PHP 8.4. Use Node 24.12.0 and npm 11.8.0 for both independent web apps. Use MySQL 8.4 LTS.

From the repository root, run `docker compose -f compose.foundation.yml up -d --wait` if you need local MySQL. The dev service listens on loopback port 3307. The isolated synthetic-data testing service uses port 3308 and a different user, schema and volume. Keep production credentials and URLs out of local configuration. Use strict mode, UTC and utf8mb4 on native MySQL as well.

In `backend/`, run `composer install`, copy `.env.example` to `.env`, run `php artisan key:generate`, verify the local connection settings, and run `php artisan migrate` for framework infrastructure. Start `php artisan serve --host=127.0.0.1 --port=8000`. Where needed, run `php artisan queue:work --timeout=60 --tries=3` and `php artisan schedule:work` separately. Laravel local storage is private by default. Run `php artisan storage:link` only when public assets are in scope.

In each web app, run `npm ci` and `npm run dev`. Customer Web uses port 5175 and Admin Web uses 5174. The Vite dev servers proxy relative API calls to the backend on loopback port 8000. Browser authentication remains gated.

Run `php artisan test` and `vendor/bin/pint --test` in the backend. To verify the isolated MySQL service, set `DENTAL_MYSQL_TEST=1` and run `php artisan test --filter MySqlFoundationTest`. In each web app run `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm test` and `npm run build`. From the root run `python docs/audit/validate_foundation.py`.

Stop the app processes with Ctrl+C and stop the optional databases with `docker compose -f compose.foundation.yml stop`.

## Git and deployment

Work on one branch per phase and deliver it as a pull request under the [approved workflow](../governance/foundation-registers.md#controlled-override--2026-12-12--pull-request-review-workflow). Record source IDs, executed checks and the exact commit in the review handoff. See S05 §4 for the pilot deployment and backup/recovery topology. Validate clean and upgrade migrations, isolated restore, secrets and rollback before any separately authorized deployment.

### Private GitHub onboarding

1. In the intended owner or organization account on GitHub, check for a private repository named `dental-shop`. If absent, create `dental-shop` with visibility **Private** and keep the repository empty (leave README, license and gitignore initialization unchecked).
2. Provide the HTTPS repository URL without credentials, grant the active GitHub account access if necessary, and explicitly approve the staged initial commit and initial push to `main`. The two approvals can be given together.
3. Verify the repository is private and confirm its branches before adding `origin`. If the remote already contains commits, reconcile the branch plan before synchronization. Use the authenticated GitHub CLI or secure Git credential helper.
4. For subsequent tasks, work on a task branch, run checks, review the diff and secret scan, update evidence, commit and push the branch, and open a pull request. Record local results and CI disposition for that SHA under the Local-first Testing policy. Privately authorize the reviewer's GitHub access and stop for independent review; merge only after review. Never push directly to `main`.

### Flutter checkout

`customer-mobile/` is a normal tracked directory. The original standalone checkout and verified recovery bundle were retained outside the monorepo. The [Flutter compatibility record](MOBILE_COMPATIBILITY.md) records the pinned SDK and Android build settings. From the mobile checkout, use the documented SDK to run `flutter doctor -v`, `flutter pub get`, `flutter pub get --enforce-lockfile`, `flutter analyze`, `flutter test` and `flutter build apk --debug`.

### Review handoff

Provide the task ID and title, private repository URL, branch, and exact previous and submitted SHAs. Link the commit diff and any CI runs actually executed. Include the PR URL when a PR was requested. Summarize the changed scope, affected requirements and decisions, executed validation commands and results, blockers, limitations and items for independent review. Report missing commits or PRs explicitly. Update [project status](PROJECT_STATUS.md), [task status](TASK_REGISTER.md) and [test evidence](TEST_EVIDENCE.md) before handoff.

## Git governance

The [owner-approved workflow](../governance/foundation-registers.md#controlled-override--2026-12-12--pull-request-review-workflow) replaced the earlier direct-main and manual-only instructions: every change goes through a branch and a reviewed pull request before merge. The original S05-D08 branch-protection requirement is not what governs today; this workflow is. Keep the repository private, protect secrets and user changes, and record applicable local checks and any authorized manual Foundation runs for the exact pushed commit. Manual Foundation dispatch accepts all, backend, web or contracts. Review remains independent and precedes the next assigned task.


## IDENTITY-02 synthetic verification

Start only the documented isolated `testing` MySQL service. The admin identity
routes, commands and migration require `APP_ENV=testing`,
`ADMIN_IDENTITY_ENABLED=true`, and the MySQL test database at
`127.0.0.1:3308/dental_shop_test`. Use the synthetic database account from
`compose.foundation.yml` and a local synthetic encryption key. Do not carry
these settings into an operational environment. Keep the database URL unset
when using the isolated test connection. In Admin Web the workspace renders for
any signed-in administrator and what it shows is decided by that session, so
there is no build flag to set; the synthetic admin client uses its dedicated
CSRF endpoint through the existing proxy.

Run the isolated migration with the test environment set before Laravel boots,
then run the Laravel suite with `DENTAL_MYSQL_TEST=1`. The admin MySQL tests
use real request dispatch and roll back their synthetic account fixtures.
Keep this work separate from Customer Authentication. No operational recovery
delivery, legal retention acceptance, deployment or real account use belongs
to this setup.


## One-click Windows owner preview

Double-click [START_LOCAL.bat](../../START_LOCAL.bat) at the repository root. From PowerShell, a bare name does not resolve, so the launcher is always invoked with a leading ``.\``: ``.\START_LOCAL.bat``, or ``.\START_LOCAL.bat -SkipMobile`` to skip Android.

| Flag | What it does |
| --- | --- |
| `-SkipMobile` | Leaves the Android emulator alone; the web preview and API still start. |
| `-ResetDatabase` | Recreates the preview database. Synthetic demo data only; the working checkout and its database are untouched. |
| `-ResetOwner` | Replaces the seeded preview owner with a fresh one, in the same environment the preview runs, then continues starting. It prints the username it created; sign in with the one-click local sign-in, which needs no password. |

`-ResetOwner` is the launcher's form of `php artisan identity:reset-owner --unattended`, which keeps the same synthetic-environment guard: run it through the launcher rather than from a working checkout, where the guard refuses it on purpose. It launches the Windows PowerShell helper in [scripts/start-local.ps1](../../scripts/start-local.ps1). Owner requested this local tooling on 2026-12-07; it is independent of F02-DRAFT-01 and does not change the task assignment or authorize deployment.

Prerequisites: the pinned PHP/Composer, Node/npm, Git, running local Docker Desktop with Compose v2 (local named-pipe context), and Firebase CLI available on PATH (install `firebase-tools` separately if missing). For mobile use the pinned Flutter/Android SDK and one already-running Android emulator. No physical phone, live Firebase project, actual email, production credential or external database is required or allowed.

The launcher exports **committed local HEAD** (not uncommitted changes) into ignored `output/owner-preview/<sha>/`. It installs locked dependencies once for each snapshot, configures a separate synthetic environment, starts only the testing service under the dedicated per-checkout Docker Compose project `dental-shop-owner-preview-<path-hash>`, runs forward migrations, and checks the singleton owner marker through the read-only [Laravel/PDO helper](../../scripts/owner-preview-status.php), and asks for the synthetic owner username/display name/password only if no owner exists. On a first run it also offers to create the two synthetic staff accounts the count workspace needs, `preview.inventory` (Inventory maker) and `preview.checker` (Stock checker), with one local-only password typed at the prompt; the owner account is refused on every F06 operation by design, so an owner-only preview cannot open the count screens. A rerun leaves existing accounts and passwords untouched, and the banner names both usernames. If a forward migration fails, the launcher prints the failing migration, `migrate:status` and the full log path under `output/owner-preview/logs/migrate.log`. The helper requires the exact owner-preview database profile; it does not pass database passwords or SQL text to a native MySQL command. Existing owner and database data remain untouched on failure. It then starts the loopback Auth Emulator (demo project), Laravel and both Vite servers. It opens Admin and Customer Web after basic HTTP readiness checks. Use `127.0.0.1` exactly, not a LAN IP; use a browser that accepts secure host-only cookies on loopback, and do not relax cookie/security checks to fix a browser issue. Existing MFA enrollment remains required.

| Service | Local address |
| --- | --- |
| Admin Web | http://127.0.0.1:5174 |
| Customer Web | http://127.0.0.1:5175 |
| Laravel health | http://127.0.0.1:8000/up |
| Auth Emulator | http://127.0.0.1:9199 (or next free port through 9299; printed on startup) |
| Isolated synthetic MySQL | 127.0.0.1:3309 |

**Stock holds do not lapse in the preview.** The hold sweep runs from the scheduler, and the launcher starts the API and both web servers but no `schedule:work` process. So a placed order keeps its hold until it is cancelled, and `HOLD_EXPIRED` never appears in the preview on its own. That is a preview limitation and not a rule: to see the sweep work, run `php artisan orders:release-expired-holds` by hand against the preview database, and read its output, which names how many holds it released and how many are still standing for a payment or a claim.

Important: the agent's MySQL test service remains on port 3308. The launcher uses [a dedicated Compose file](../../compose.owner-preview.yml), port 3309, a distinct Compose project/volume and a locally generated password for the dental_preview database account; the agent's default dental_test account has no access. The existing synthetic guard now permits this exact opt-in local preview profile only: testing environment, synthetic admin enabled, explicit ADMIN_IDENTITY_OWNER_PREVIEW, MySQL on loopback:3309, dental_shop_test, dental_preview, generated 64-character lowercase hex password, no DB URL or Unix socket. The original 3308 test profile remains the default; production is not enabled. The owner Auth Emulator automatically selects a free loopback port from 9199–9299, with independent hub (4500–4549) and logging (4550–4599) ports. Its generated per-snapshot config is passed to both start and export; backend, web and mobile all use the selected auth port. The agent's firebase.json and default port 9099 remain untouched. Fixed preview ports (3309, 8000, 5174, 5175) still require availability; a conflict causes a safe exit. The launcher never kills an existing process or switches databases to work around a conflict. No need to stop the agent's MySQL. The script never runs git pull/reset, tests, CI or deployment, and does not alter the source checkout. After an interrupted run, inspect the dedicated project with docker compose ls; stop only that preview project if needed. No schema reset, volume deletion or real user provisioning. Keep local test encryption key, local DB password, SQL volume and emulator export together; do not run an older snapshot against an already upgraded preview DB. To update, synchronize main safely when the agent permits, then launch again; a fresh snapshot uses current committed HEAD. Data survives restarts; orderly ENTER shutdown attempts Auth Emulator export, then stops only launcher processes and its own MySQL container without deleting volumes. Unexpected window termination can leave preview processes or the dedicated container running; stop those specifically after identifying them. Never stop unrelated containers or remove volumes.

The mobile attempt is optional. The launcher uses adb reverse on one already-running emulator (not a physical device) for loopback API/Auth Emulator with debug dart-defines; it will not overwrite other mappings. It never changes Flutter source or native security configuration. Device build/launch, loopback cleartext policy and actual sign-in are NOT independently verified by this script. Current app features are limited to implemented code; draft catalog appears only after F02 is implemented and the local HEAD includes it. Customer auth uses the local emulator and synthetic verification link; no real email or live Google OAuth is proven. Admin secure-cookie browser behavior also requires actual manual validation. Runtime/operational gates remain OPEN.

Launcher delivery validation: source/config inspection and repository diff review only (including the 3309 database, Firebase port isolation and owner-status probe corrections); Windows end-to-end execution NOT RUN in the review environment. The owner should report the exact local startup error if any. Do not claim production readiness or task acceptance from launcher readiness checks.

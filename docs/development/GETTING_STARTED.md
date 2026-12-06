# Local development

Use PHP 8.3.36 with Composer 2 and PDO MySQL, BCMath, mbstring, OpenSSL, fileinfo, GD, XML and ZIP. The Laravel 13 release supports PHP 8.3 and the design targets PHP 8.4. Use Node 24.12.0 and npm 11.8.0 for both independent web apps. Use MySQL 8.4 LTS.

From the repository root, run `docker compose -f compose.foundation.yml up -d --wait` if you need local MySQL. The dev service listens on loopback port 3307. The isolated synthetic-data testing service uses port 3308 and a different user, schema and volume. Keep production credentials and URLs out of local configuration. Use strict mode, UTC and utf8mb4 on native MySQL as well.

In `backend/`, run `composer install`, copy `.env.example` to `.env`, run `php artisan key:generate`, verify the local connection settings, and run `php artisan migrate` for framework infrastructure. Start `php artisan serve --host=127.0.0.1 --port=8000`. Where needed, run `php artisan queue:work --timeout=60 --tries=3` and `php artisan schedule:work` separately. Laravel local storage is private by default. Run `php artisan storage:link` only when public assets are in scope.

In each web app, run `npm ci` and `npm run dev`. Customer Web uses port 5175 and Admin Web uses 5174. The Vite dev servers proxy relative API calls to the backend on loopback port 8000. Browser authentication remains gated.

Run `php artisan test` and `vendor/bin/pint --test` in the backend. To verify the isolated MySQL service, set `DENTAL_MYSQL_TEST=1` and run `php artisan test --filter MySqlFoundationTest`. In each web app run `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm test` and `npm run build`. From the root run `python docs/audit/validate_foundation.py`.

Stop the app processes with Ctrl+C and stop the optional databases with `docker compose -f compose.foundation.yml stop`.

## Git and deployment

Work directly on main under the [approved workflow](../governance/foundation-registers.md#controlled-override--2026-12-05). Record source IDs, executed checks and the exact commit in the review handoff. See S05 §4 for the pilot deployment and backup/recovery topology. Validate clean and upgrade migrations, isolated restore, secrets and rollback before any separately authorized deployment.

### Private GitHub onboarding

1. In the intended owner or organization account on GitHub, check for a private repository named `dental-shop`. If absent, create `dental-shop` with visibility **Private** and keep the repository empty (leave README, license and gitignore initialization unchecked).
2. Provide the HTTPS repository URL without credentials, grant the active GitHub account access if necessary, and explicitly approve the staged initial commit and initial push to `main`. The two approvals can be given together.
3. Verify the repository is private and confirm its branches before adding `origin`. If the remote already contains commits, reconcile the branch plan before synchronization. Use the authenticated GitHub CLI or secure Git credential helper.
4. For subsequent tasks, work on `main`, run checks, review the diff and secret scan, update evidence, commit and push. Record local results and CI disposition for that SHA under the Local-first Testing policy. Privately authorize the reviewer's GitHub access and stop for independent review before the next task. Use a branch or PR only if explicitly requested by the owner.

### Flutter checkout

`customer-mobile/` is a normal tracked directory. The original standalone checkout and verified recovery bundle were retained outside the monorepo. The [Flutter compatibility record](MOBILE_COMPATIBILITY.md) records the pinned SDK and Android build settings. From the mobile checkout, use the documented SDK to run `flutter doctor -v`, `flutter pub get`, `flutter pub get --enforce-lockfile`, `flutter analyze`, `flutter test` and `flutter build apk --debug`.

### Review handoff

Provide the task ID and title, private repository URL, branch, and exact previous and submitted SHAs. Link the commit diff and any CI runs actually executed. Include the PR URL when a PR was requested. Summarize the changed scope, affected requirements and decisions, executed validation commands and results, blockers, limitations and items for independent review. Report missing commits or PRs explicitly. Update [project status](PROJECT_STATUS.md), [task status](TASK_REGISTER.md) and [test evidence](TEST_EVIDENCE.md) before handoff.

## Git governance

The [owner-approved workflow](../governance/foundation-registers.md#controlled-override--2026-12-05) supersedes S05-D08 mandatory branch protection and PRs. Keep the repository private, protect secrets and user changes, and record applicable local checks and any authorized manual Foundation runs for the exact pushed commit. Manual Foundation dispatch accepts all, backend, web or contracts. Review remains independent and precedes the next assigned task.


## IDENTITY-02 synthetic verification

Start only the documented isolated `testing` MySQL service. The admin identity
routes, commands and migration require `APP_ENV=testing`,
`ADMIN_IDENTITY_SYNTHETIC=true`, and the MySQL test database at
`127.0.0.1:3308/dental_shop_test`. Use the synthetic database account from
`compose.foundation.yml` and a local synthetic encryption key. Do not carry
these settings into an operational environment. Keep the database URL unset
when using the isolated test connection. In Admin Web, enable the isolated
panel with `VITE_ADMIN_IDENTITY_SYNTHETIC=true`; the synthetic admin client
uses its dedicated CSRF endpoint through the existing proxy.

Run the isolated migration with the test environment set before Laravel boots,
then run the Laravel suite with `DENTAL_MYSQL_TEST=1`. The admin MySQL tests
use real request dispatch and roll back their synthetic account fixtures.
Keep this work separate from Customer Authentication. No operational recovery
delivery, legal retention acceptance, deployment or real account use belongs
to this setup.

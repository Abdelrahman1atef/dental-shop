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
4. For subsequent tasks, work on `main`, run checks, review the diff and secret scan, update evidence, commit and push. Verify CI for that SHA. Privately authorize the reviewer's GitHub access and stop for independent review before the next task. Use a branch or PR only if explicitly requested by the owner.

### Flutter checkout

`customer-mobile/` remains an independent checkout and is ignored by the root Git repository. Preserve the nested history and local changes. Continue root reviews with the mobile compatibility record while the owner decides where Flutter history should live. For eventual inclusion in the Simple Monorepo, review a non-destructive history import into a separate branch using an isolated copy of the Flutter repository, reconcile the local working changes there with owner approval, and verify the final source and test inventory before replacing the root ignore. The current checkout remains the source for mobile work until an arrangement is approved.

### Review handoff

Provide the task ID and title, private repository URL, branch, and exact previous and submitted SHAs. Link the commit diff and CI runs. Include the PR URL when a PR was requested. Summarize the changed scope, affected requirements and decisions, executed validation commands and results, blockers, limitations and items for independent review. Report missing commits or PRs explicitly. Update [project status](PROJECT_STATUS.md), [task status](TASK_REGISTER.md) and [test evidence](TEST_EVIDENCE.md) before handoff.

## Git governance

The [owner-approved workflow](../governance/foundation-registers.md#controlled-override--2026-12-05) supersedes S05-D08 mandatory branch protection and PRs. Keep the repository private, protect secrets and user changes, and verify applicable Foundation checks for the exact pushed commit. Review remains independent and precedes the next assigned task.

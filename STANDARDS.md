# Engineering Standards

The short version of how this repository is built and shipped. The full rule set lives in
[`.agents/rules/`](.agents/rules) and the approved specifications under [`docs/`](docs/README.md).
When this page and a scoped rule file disagree, the scoped rule wins and this page gets fixed.

## Repository layout

| Path | What lives there |
| --- | --- |
| `backend/` | Laravel 13 API. Single monolith, one MySQL database. |
| `admin-web/` | React 19 + TypeScript + Vite admin client. |
| `customer-web/` | React 19 + TypeScript + Vite customer client. |
| `customer-mobile/` | Flutter customer app. Keeps its own `.agents/` rules. |
| `docs/` | Approved specifications, governance registers, delivery notes. |
| `.agents/` | Agent rules, skills and workflows used while changing code. |
| `scripts/`, `tools/` | Helper scripts and shared architecture checkers, each with its own tests. |

One feature per application. Do not add a new top-level directory without an owner decision.

## Naming

English for code, identifiers, comments and technical documentation. Arabic for owner-facing
delivery notes and progress updates.

- Classes and React components: `PascalCase`
- Functions and variables: `camelCase`
- Constants: `UPPER_SNAKE_CASE`
- Database columns, JSON fields, API payload keys: `snake_case`
- HTTP routes: `kebab-case`
- Files: follow the local convention of the app you are in (`PascalCase.tsx` for components,
  `snake_case.php` for PHP classes under `app/`, `snake_case.dart` for Dart files)

Backend is PSR-4 with typed signatures and Pint. Web is TypeScript strict with ESLint and Prettier.
Flutter keeps its existing analyzer rules and is never auto-formatted as part of a change.

## Branches

Branch from `main`, one branch per change:

```
<type>/<short-slug>        ci/github-actions, fix/admin-login-redirect, docs/testing-standard
```

`type` is one of `feat`, `fix`, `chore`, `docs`, `refactor`, `test`, `ci`, `build`, `perf`.
Keep the slug under about 40 characters, lowercase, hyphenated.

## Commits

Conventional Commits:

```
<type>(<scope>): <subject>
```

- `type` as in the branch list above
- `scope` is the area: `backend`, `admin-web`, `customer-web`, `mobile`, `ci`, `docs`, `tools`
- `subject` is imperative, lowercase, no trailing period, 72 characters or less
- Body explains why the change is needed when the subject cannot
- One logical change per commit

Example: `ci(web): run lint, typecheck, tests and build on every push`

## Merging

Owner instruction of 12 December 2026: fetch and inspect open pull requests and branches before work;
use one branch per phase; submit every change as a pull request; and wait for review before merge.
Never push directly to or merge into `main`. The 11 December record already preserved independent
business implementation review; the earlier summary here that read it as merge-without-review
contradicted that record and is withdrawn. The 11 December authorization of affected-area automatic CI
remains in force, while Foundation stays manual-only.

Never merge with a red check, and never disable, skip or delete a failing check to get a green run.
A check that cannot pass needs a written reason in the pull request or commit body.

## API response decoding

A decoder for a body the server sends **strips** a key it does not declare. A schema for a body the client sends
**refuses** one. An unexpected value of a declared enum is refused in both directions.

The asymmetry is deliberate. Strictness on a read turns a harmless server addition into a dead screen in front of the
owner: an orders list answering "Could not load the orders" because the server had started sending one field the decoder
did not declare (#290), and a payment panel that never showed the `link` the server was already sending. Tolerance moves
that detection to CI instead, where it names the path: every recorded body is walked against the schema's own shape at
every depth, through arrays and nested objects (`admin-web/src/test/undeclaredKeys.ts`), so a field the server starts
sending fails the build rather than disappearing from a screen. Unknown *values* stay strict, because an unexpected enum
is a real state the client cannot render.

A read decoder may not arrive without a recorded body from the server. `admin-web/src/test/adminReadShapes.ts` is the
ledger of every read the panel decodes, with the body that pins it or the reason it has none yet, and
`adminReadCoverage.test.ts` fails on a read the ledger does not carry, on a shape whose body is missing, on a shape that
has joined the unpinned backlog without being named there, and on a read that is strict without being named as such.
Reads that are still strict, and the deliberate exceptions to the rule, are named in that ledger with their reasons;
those lists may only shrink. The bodies are the server's own output:
`backend/tests/Support/export_admin_read_inventory.php` for the reads that are a function of a row, and
`AdminReadInventoryMySqlTest` for the ones that need a seeded connection.

## Before you push

Run the checks for the area you touched:

| Area | Commands (run inside the app directory) |
| --- | --- |
| `backend/` | `vendor/bin/pint --test` then `composer test` |
| `admin-web/`, `customer-web/` | `npm run lint`, `npm run format:check`, `npm run typecheck`, `npm test`, `npm run build` |
| `customer-mobile/` | `flutter analyze` then `flutter test` |
| `tools/`, `scripts/` | `node --test` on the matching test file |

## Continuous integration

Every push and every pull request runs the checks for the areas it touches:

| Workflow | Trigger paths | Runs |
| --- | --- | --- |
| `ci-backend.yml` | `backend/**` | six jobs on PHP 8.3: Pint; architecture suite and exception contract; unit and feature tests on SQLite; the MySQL 8.4 suite matrix, one job per suite (identity and money, catalog and orders); foundation contracts (`validate_foundation.py`, OpenAPI schema and coverage) |
| `ci-admin-web.yml` | `admin-web/**` | lint, format check, typecheck, vitest + architecture tests, build, on Node 24 |
| `ci-customer-web.yml` | `customer-web/**` | lint, format check, typecheck, vitest + architecture tests, build, on Node 24 |
| `ci-meta.yml` | `docs/**`, `scripts/architecture/**`, the workflow files | architecture meta rules, foundation and OpenAPI contracts |
| `pr-body.yml` | every pull request | the body against `.github/pull_request_template.md`: missing, empty or still-placeholder sections, a mutation with no runner line naming a test, and a contract-path change that claims no decisions |
| `ci-mobile.yml` | `customer-mobile/**` | `flutter analyze`, `flutter test` |
| `foundation.yml` | manual only | the full gate: PHP 8.3 and 8.4 matrix, MySQL integration suite, npm audit, Playwright, OpenAPI contracts |

Path filters keep unrelated changes cheap: a backend commit does not run the web or mobile jobs.
`foundation.yml` stays the place for the long, manual, whole-repo verification.

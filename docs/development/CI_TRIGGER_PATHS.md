# Which workflow a change starts

Every workflow in this repository filters on paths, and a branch that touches none of them starts nothing.
That is not a broken run and not a green one: the workflow simply never fires, and a pull request can sit
with no checks while its author waits for a result that will not arrive. It cost one wasted run in this
repository already, on a branch whose only change was a byte in `admin-web/` while the author watched
`CI Backend` for the answer.

This table is the source of truth for the filters, and `scripts/architecture/test_ci_trigger_paths.py`
fails when a workflow's `paths` and its row here disagree, naming the line in this file to update. Change
one, change the other in the same pull request. The one file the check leaves alone is `ci.yml`, for the
reason below.

| Workflow | Event | Paths |
| --- | --- | --- |
| ci-backend.yml | push | `backend/**`, `docs/**`, `compose.foundation.yml`, `.github/workflows/ci-backend.yml` |
| ci-backend.yml | pull_request | `backend/**`, `docs/**`, `compose.foundation.yml`, `.github/workflows/ci-backend.yml` |
| ci-admin-web.yml | push | `admin-web/**`, `tools/architecture/**`, `scripts/architecture/check_conflict_markers.sh`, `.github/workflows/ci-admin-web.yml` |
| ci-admin-web.yml | pull_request | `admin-web/**`, `tools/architecture/**`, `scripts/architecture/check_conflict_markers.sh`, `.github/workflows/ci-admin-web.yml` |
| ci-customer-web.yml | push | `customer-web/**`, `tools/architecture/**`, `scripts/architecture/check_conflict_markers.sh`, `.github/workflows/ci-customer-web.yml` |
| ci-customer-web.yml | pull_request | `customer-web/**`, `tools/architecture/**`, `scripts/architecture/check_conflict_markers.sh`, `.github/workflows/ci-customer-web.yml` |
| ci-meta.yml | push | `.agents/rules/global/**`, `.agents/workflows/**`, `AGENTS.md`, `STANDARDS.md`, `scripts/architecture/**`, `.github/workflows/**`, `docs/**` |
| ci-meta.yml | pull_request | `.agents/rules/global/**`, `.agents/workflows/**`, `AGENTS.md`, `STANDARDS.md`, `scripts/architecture/**`, `.github/workflows/**`, `docs/**` |
| ci-mobile.yml | push | `customer-mobile/**`, `.github/workflows/ci-mobile.yml` |
| ci-mobile.yml | pull_request | `customer-mobile/**`, `.github/workflows/ci-mobile.yml` |
| e2e-purchase.yml | push | `backend/**`, `customer-web/**`, `.github/workflows/e2e-purchase.yml` |
| e2e-purchase.yml | pull_request | every change |
| local-start.yml | push | `scripts/**`, `.github/workflows/local-start.yml` |
| local-start.yml | pull_request | `scripts/**`, `START_LOCAL.bat`, `compose.owner-preview.yml`, `backend/routes/console.php`, `backend/app/Catalog/PreviewCatalog.php`, `backend/app/Catalog/PreviewProductImage.php`, `.github/workflows/local-start.yml` |
| pr-body.yml | pull_request | every change |

`foundation.yml` has no push or pull request trigger: it is `workflow_dispatch` only, and it runs when a
person starts it.

`ci.yml` is not in this table on purpose. It belongs to the user's own machine agent, and its filters are
that agent's to change. `scripts/architecture/test_ci_trigger_paths.py` steps around it rather than
asserting anything about it, so a change there cannot be blocked by a check that belongs to this
repository.

## What the table means in practice

- A branch that only touches `admin-web/` starts `CI Admin Web` and nothing else **on a push**. `CI Backend`
  does not fire, so a backend result has to be asked for another way: put the change on a branch that also
  touches `backend/`, or start `CI Backend` with `workflow_dispatch`.
- A branch that only touches `docs/` starts `CI Backend` and `CI Architecture Meta` on a push. That is why a
  documentation change can show a full backend run.
- Every pull request also starts `PR Body`, which has no path filter, and `E2E purchase`, whose
  `pull_request:` trigger is bare. So the web-only branch above shows three checks on a pull request and one
  on a push, and a `docs/` change shows four. This page's own pull request is the demonstration: a `docs/`
  plus `scripts/` diff fired `CI Backend`, `CI Architecture Meta`, `Local start`, `PR Body` and
  `E2E purchase`, and no web workflow.
- `scripts/architecture/**` starts `CI Architecture Meta`, which is the job that runs the scanners' own
  tests. A scanner change with no `scripts/` path in it is a scanner change nobody ran.
- A pull request that touches `.github/workflows/**`, `docs/**` or `scripts/architecture/**` runs the check
  below, and it fails when the table here is stale. The repair is to update the table in the same pull
  request. No new status check appears: the check is one more test inside "Architecture workflow and runner
  checks", so a repository where that job is required already gates these paths.
- Each workflow lists its own file among its paths, so editing a workflow runs that workflow. `e2e-purchase.yml`
  carries a note about why its pull request trigger has no filter at all: the file that decides whether the
  gate runs is the one thing a filter cannot be trusted to catch.
- `push` and `pull_request` are two events with two refs, `refs/heads/<branch>` and `refs/pull/<n>/merge`.
  Each workflow's concurrency group is keyed on the ref, so a branch with an open pull request has two runs
  of the same workflow and they do not cancel each other. On one ref the newer run cancels the older, which
  is why a superseded run can read `cancelled` rather than `failure` and why a queued run beside a finished
  one is expected rather than a sign that something is wrong.

## Reading a run

Read the run's jobs by name and their conclusions from the commit, not from the pull request tab, and read
the job log for the test names that matter rather than trusting a green tick. A workflow that never fired
has no run to read, and that is the case this page exists to make visible.

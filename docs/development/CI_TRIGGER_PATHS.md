# Which workflow a change starts

Every workflow in this repository filters on paths, and a branch that touches none of them starts nothing.
That is not a broken run and not a green one: the workflow simply never fires, and a pull request can sit
with no checks while its author waits for a result that will not arrive. It cost one wasted run in this
repository already, on a branch whose only change was a byte in `admin-web/` while the author watched
`CI Backend` for the answer.

This table is the source of truth for the filters, and `scripts/architecture/test_ci_trigger_paths.py`
fails when a workflow's `paths`, `branches` or a row here disagree, naming the line in this file to update.
Change one, change the other in the same pull request. The one file the check leaves alone is `ci.yml`, for
the reason below.

| Workflow | Event | Branches | Paths |
| --- | --- | --- | --- |
| ci-backend.yml | pull_request | every branch | `backend/**`, `compose.foundation.yml`, `.github/workflows/ci-backend.yml` |
| ci-admin-web.yml | pull_request | `**` | `admin-web/**`, `tools/architecture/**`, `scripts/architecture/check_conflict_markers.sh`, `.github/workflows/ci-admin-web.yml` |
| ci-customer-web.yml | pull_request | `**` | `customer-web/**`, `tools/architecture/**`, `scripts/architecture/check_conflict_markers.sh`, `.github/workflows/ci-customer-web.yml` |
| ci-meta.yml | push | `main` | `.agents/workflows/**`, `AGENTS.md`, `**/AGENTS.md`, `.agents/rules/**`, `.agents/skills/**`, `customer-mobile/.agents/**`, `STANDARDS.md`, `scripts/architecture/**`, `.github/workflows/**`, `docs/**` |
| ci-meta.yml | pull_request | `**` | `.agents/workflows/**`, `AGENTS.md`, `**/AGENTS.md`, `.agents/rules/**`, `.agents/skills/**`, `customer-mobile/.agents/**`, `STANDARDS.md`, `scripts/architecture/**`, `.github/workflows/**`, `docs/**` |
| ci-mobile.yml | pull_request | every branch | `customer-mobile/**`, `.github/workflows/ci-mobile.yml` |
| main-smoke.yml | push | `main` | `backend/**`, `compose.foundation.yml`, `.github/workflows/main-smoke.yml` |
| e2e-purchase.yml | push | `main` | `backend/**`, `customer-web/**`, `.github/workflows/e2e-purchase.yml` |
| e2e-admin.yml | push | `main` | `admin-web/**`, `.github/workflows/e2e-admin.yml` |
| e2e-admin.yml | pull_request | every branch | `admin-web/**`, `backend/app/Settings/**`, `backend/routes/**`, `.github/workflows/e2e-admin.yml` |
| e2e-purchase.yml | pull_request | every branch | every change except `**.md`, `docs/**` |
| local-start.yml | pull_request | every branch | `scripts/**`, `START_LOCAL.bat`, `compose.owner-preview.yml`, `backend/routes/console.php`, `backend/app/Catalog/PreviewCatalog.php`, `backend/app/Catalog/PreviewProductImage.php`, `.github/workflows/local-start.yml` |
| pr-body.yml | pull_request | `**` | every change |

`**` in the Branches column means every branch; `every branch` means the workflow carries no `branches` key at all.

`every change` means the event carries no path filter. `every change except ...` is the page's way of writing a
`paths-ignore` list, and the two are not interchangeable: the check fails when a workflow's ignore list and its row
disagree, and fails when an event carries both `paths` and `paths-ignore`, because GitHub refuses that pair. The
list is written out in the workflow rather than aliased with a YAML anchor: an anchor is one more shape between the
file and the parser that decides whether the workflow runs at all.

`foundation.yml` has no push or pull request trigger: it is `workflow_dispatch` only, and it runs when a
person starts it.

`ci.yml` is not in this table on purpose. It belongs to the user's own machine agent, and its filters are
that agent's to change. `scripts/architecture/test_ci_trigger_paths.py` steps around it rather than
asserting anything about it, so a change there cannot be blocked by a check that belongs to this
repository.

## What the table means in practice

- A push runs on `main` only, and only in the workflows that still carry a push trigger: `CI Architecture Meta`,
  `E2E admin`, `E2E purchase` and `Main smoke` (2026-12-16). The area workflows - `CI Backend`, `CI Admin Web`,
  `CI Customer Web`, `CI Mobile`, `Local start` - are proved on the pull request and do not run again after the merge:
  in the day to 2026-12-16T12:15Z, 81 of the 166 `main` push runs re-tested a tree the same workflow had already run on
  a pull request, 202 job-minutes. What stays post-merge is the smoke backstop, the instruction gate and the two browser
  flows, because a browser regression that only showed after a merge would merge green with nothing stopping the next one.
- A feature branch is verified once, by its pull request, instead of twice. **The cost is real: a branch pushed with no
  open pull request gets no CI at all.** Every head we relay today is a pull request head, so nothing waits on a run that
  will not come; a branch pushed first and opened as a pull request later sits with no checks until it is opened.
- A pull request that touches `.github/workflows/**`, `docs/**` or `scripts/architecture/**` runs the check
  below, and it fails when the table here is stale. The repair is to update the table in the same pull
  request. No new status check appears: the check is one more test inside "Architecture workflow and runner
  checks", so a repository where that job is required already gates these paths.
- A branch that only touches `admin-web/` starts `CI Admin Web` and nothing else once its pull request
  exists. `CI Backend` does not fire for it, so a backend result has to be asked for another way: put the
  change on a branch that also touches `backend/`, or start `CI Backend` with `workflow_dispatch`.
- `Main smoke` is the post-merge backstop: the PHP architecture suite, the exception contract, the committed
  inventories and the Laravel SQLite suite, on the merged tree. It is thinner than the matrix on purpose, and the
  case it exists for is a squash onto a base that moved - the pull request ran `merge(base_at_run, head)`, not the
  squash commit, so the merged tree is not in general the tree any pull request proved.
- A branch that only touches `docs/` starts `CI Architecture Meta` and nothing else (2026-12-16). It used to start
  `CI Backend` as well, and that job's `contracts` step ran the same three validators `CI Architecture Meta` runs -
  `validate_foundation.py`, `test_openapi_coverage.py` and the OpenAPI draft validator - so nothing a documentation
  change was checked for stopped being checked; it stopped being checked by six PHP jobs.
- Every pull request also starts `PR Body`, which has no path filter, and `E2E purchase`, which now ignores
  documentation instead of running on every change. So the web-only branch above shows three checks on a pull
  request, and a `docs/`-only change shows two (`CI Architecture Meta` and `PR Body`). A `docs/` plus `scripts/`
  diff still fires `CI Architecture Meta`, `Local start`, `PR Body` and `E2E purchase`, because a `scripts/`
  change is not documentation. And any pull request that touches a workflow file starts that workflow, since each
  one lists its own path - the same property `CI Architecture Meta` relies on to re-run when an instruction file
  changes - which is why a diff that edits workflows cannot demonstrate the documentation-only shape.
- `scripts/architecture/**` starts `CI Architecture Meta`, which is the job that runs the scanners' own
  tests. A scanner change with no `scripts/` path in it is a scanner change nobody ran.
- Each workflow lists its own file among its paths, so editing a workflow runs that workflow on the pull
  request that carries it. `e2e-purchase.yml` carries a note about why its pull request trigger is an ignore
  list and not a filter: a positive filter has to name its own file and failed to catch it once, while an
  exclusion list cannot leave its own file out, because a workflow file is not documentation.
- `push` and `pull_request` are two events with two refs, `refs/heads/<branch>` and `refs/pull/<n>/merge`.
  Each workflow's concurrency group is keyed on the ref - and on `github.run_id` for `main` - so a branch
  with an open pull request has two runs of the same workflow and they do not cancel each other. Both can be
  green: on #221 the same sha was built by run 49553156006 for the pull request and 49553143040 for the push,
  and both concluded success. A second green run on one sha is expected, not a sign that something ran twice
  by mistake.
- Two runs on the *same* branch ref do cancel each other: a new push to a branch supersedes the run before it,
  and the cancelled run reads `cancelled` rather than `failure`. A cancelled run is not evidence about the
  code, so read the run that superseded it.
- A merge whose tree is byte-identical to the branch tip it merged starts the workflow and then skips its jobs
  (2026-12-16). Every workflow that runs on `main` now opens with a `tree-verified` job that reads the commit's two
  parents with git: a merge commit whose `HEAD^{tree}` equals `HEAD^2^{tree}` re-tests bytes the pull request already
  ran, and `skip=true` leaves the rest of the workflow to be skipped. A squash, a base that moved under the branch, a
  direct push, a schedule or a dispatch leaves it false and the workflow runs as before. This is a job-level decision,
  not a trigger, so the table above is unchanged; `foundation.yml` and `pr-body.yml` have no `main` run to skip.
- Two runs on `main` do **not** cancel each other (2026-12-16). Each main run is its own group, because the
  main run is the verdict on the merged tree and a cancelled one is neither green nor red. Before the change
  the group was `main`'s ref, and in the 1,000 runs of 2026-12-15T17:49Z..2026-12-16T08:57Z eleven main runs
  were cancelled by a later merge - run 49652732826 lost all five of its jobs, and 49677091270 and
  49639547609 lost the MySQL catalog job after the other five had passed.
- A push to `main` compares the tip before with the tip after, so its changed-file set is everything the
  merge brought in, not the last commit. That is why a merge can start workflows for files the merge commit
  does not itself mention. A force-push to a branch starts no push workflow at all now that pushes are
  `main`-only, which also means a force-push costs no Actions minutes on this repository.

## Reading a run

Read the run's jobs by name and their conclusions from the commit, not from the pull request tab, and read
the job log for the test names that matter rather than trusting a green tick. A workflow that never fired
has no run to read, and that is the case this page exists to make visible.

Every field below must be filled with evidence or with the literal statement named in it. An empty section, "n/a" or a general assurance does not pass.

## Task and approved scope

- Task ID and title
- Base sha and the full submitted head sha
- Requirements, decisions and gates affected, each named by id. "See description" does not pass in any section.

## Changes

- Summary and links to the changed files or the Files changed view
- The claims you most want attacked, one line each. A change with nothing to attack has not been looked at hard enough.

## Fixtures

- List every fixture, factory and seed the change adds or uses, by name or path, and say what each contains. "All synthetic" is not an answer. State that no real supplier, price, cost or stock data is used.
- If there are none: "no fixtures, because ..."

## Executed validation

- Commands, environment and results, with a link to the evidence file at the submitted sha
- Whole-suite numbers, or the name of the subset a number came from
- Every failing test, by name. For each: does it also fail on clean `main`? Give the command and the sha it was run at. "Yes" or "no" alone does not pass. If nothing fails: "no failing tests".
- Anything not run, as NOT RUN. A test that cannot run in your environment is NOT RUN, never predicted to pass. If everything ran: "nothing not run".

## Test proof

For every new or changed test:

- the test name
- the exact edit that should make it fail, with file and line
- the runner's own output line showing it failed, for example `1 failed` and the test's name

Backend tests that could not run locally are NOT RUN here, with CI as their only evidence. A mutation that still passes is listed with its test so nobody reads that clause as guarded.

If there are no new or changed tests: "no new tests, because" followed by the name of the existing test that fails if this change regresses. A reason that names no test is the same as no reason.

## CI result

- The checks that ran, their conclusions, and the full head sha they were read at. Read them from the commit, not from the PR tab.
- Accepted reds, if any: the check, why it is red, and who accepted it: the owner, or the independent reviewer by name, and never the author. Link the PR comment or quote the owner's message where the acceptance was given. A named acceptor with no link cannot be checked and does not pass. A red with no such acceptance is a blocker.
- If none: "no reds"

## Visual claims

- Attach frames at 390 and 1440 for any claim about what a screen shows, read from the pixels.
- Copy, labels, spacing and colour are UI changes. The words "no UI change" are available only when nothing rendered changed.

## Decisions made without owner approval

- List every decision you made that the owner did not approve, and where each is recorded (file, delta record or PR comment), and state plainly that the owner has not approved them.
- If there are none, write: "I checked contract rows, schema, state names, permissions and policy text and changed none." A bare "no unapproved decisions" does not pass.

## Independent review

- Items to verify, each with the file and line to look at
- Remaining blockers and known limitations
- Acceptance pending independent review

Every change goes through a pull request using this template. The flow is a task branch, a green CI run, independent review, then merge by the person the owner has authorized, at the exact head that was reviewed. Nothing is pushed to or merged into `main` without that review.

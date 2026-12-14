## Task and approved scope

- Task ID and title
- Base and submitted head SHA
- Requirements, decisions and gates affected
- Fixtures: say what is synthetic. No real supplier, price, cost or stock data.

## Changes

- Summary and links to the changed files or GitHub Files changed view

## Executed validation

- Commands, environment, results and a link to the evidence file at the submitted SHA
- Whole-suite numbers, or the name of the subset a number came from. Do not report a subset as the suite.
- Anything not run, said plainly as NOT RUN

## Test proof

- For every new or changed test, the mutation that makes it fail (remove the guard, attribute or mapping) and the result
- Any mutation that still passes, named here so nobody reads that clause as guarded

## CI result

- The checks that ran at the exact submitted head, and their conclusions
- Accepted reds, if any: the check, why it is red, and who accepted it. A red with no named acceptance is a blocker.

## Visual claims

- Frames at 390 and 1440 for any claim about what the screen shows, read from the pixels

## Independent review

- Items to verify
- Remaining blockers and known limitations
- Acceptance pending independent review

Every change goes through a pull request using this template. The flow is a task branch, a green CI run, independent review, then merge by the person the owner has authorized, at the exact head that was reviewed. Nothing is pushed to or merged into `main` without that review.

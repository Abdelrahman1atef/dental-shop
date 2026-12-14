# Definition Of Done


A feature is DONE only with approved FR/BR/operation IDs and no affected unresolved blocking gate; coherent DB/API/BE/UI scope; explicit auth/ownership/input; money/stock transactions, idempotency and concurrency where relevant; UI loading/empty/error/pending/unknown/conflict and AR/EN/RTL/a11y when relevant; actual happy/negative/boundary/contract/integration/regression tests, applicable linters/typecheck/build; reviewed diff and secret scan; updated docs/traceability and recorded evidence; descriptive commit on the task branch, recorded applicable local checks and CI disposition, and documented independent acceptance on the pull request before merge, under the [owner-approved workflow](../../../docs/governance/foundation-registers.md#controlled-override--2026-12-12--pull-request-review-workflow). A partially implemented gated slice is not full DONE. NOT RUN is not PASS; report limitations.



Authority: S05 §7 and the scoped sources listed in docs/README.md.

## Architecture acceptance requirement

Apply [architecture regression rules](10-architecture-regression.md). An affected slice cannot be independently accepted as architecture-conformant without actual relevant architecture-check evidence, or an explicit, bounded independent-review disposition for a named unavailable check. New violations are CHANGES_REQUIRED; pre-existing exceptions require source authority, narrow identifiers, rationale and a tracked resolution. NOT RUN is not PASS. An architecture pass never establishes full DONE, operational gate closure or authorization for a successor stage.

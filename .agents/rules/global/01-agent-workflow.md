# Agent Workflow


Discover existing code and applicable requirements → Analyze normal and exception paths, gates and security → Plan smallest coherent vertical slice (files/contracts/tests) → Implement authorized scope → Test actual changes → Review Git diff → Document evidence. Stop only the affected blocked work; proceed independently. Do not ask owner for routine engineering details; explicit decision required for business, scope, architecture or incompatible contract changes. A proposed correction is not evidence of execution. Never edit secrets or deploy without authorization. Use relevant skills/workflows; check their discovery in actual tool.



Authority: S05 §7 and the scoped sources listed in docs/README.md.

## Required task completion and review

1. Read the [authoritative documentation](../../../docs/README.md), the [active task](../../../docs/development/TASK_REGISTER.md), and [review findings](../../../docs/development/REVIEW_FINDINGS.md).
2. Inspect scoped source and instructions, then implement the assigned scope.
3. Execute applicable automated tests, inspect the actual Git diff and scan for secrets.
4. Update affected documentation and traceability. Record executed commands and results in [test evidence](../../../docs/development/TEST_EVIDENCE.md).
5. Commit the reviewed changes directly on main with a descriptive message. The [owner-approved workflow](../../../docs/governance/foundation-registers.md#controlled-override--2026-12-05) supersedes the original S05-D08 branch and PR requirements. Preserve existing user changes and history.
6. Push main directly after applicable local checks pass. Run manual GitHub Actions only when approved under the [Local-first Testing policy](../../../docs/governance/foundation-registers.md#controlled-override--2026-12-06). Two CI gates are authorized and checked by `scripts/architecture/verify_architecture.py`: the manual Foundation gate (`foundation.yml`, `workflow_dispatch` only) and the per-area push gates (`ci-backend.yml`, `ci-admin-web.yml`, `ci-customer-web.yml`, `ci-meta.yml`, `ci-mobile.yml`), which must satisfy the same no-bypass, no-masking and no-no-op rules. Branches and pull requests require explicit owner direction. Do not force-push or publish known failing changes. Record the previous and new SHAs and local results and the CI disposition.
7. Give the owner the [review handoff](../../../docs/development/GETTING_STARTED.md#review-handoff) in Arabic and stop for independent review. Approval and DONE require evidence of acceptance.

## Mandatory first-pass quality and delivery gate

Apply this gate before declaring any authorized task `READY_FOR_REVIEW`. The active authorization bounds the implementation: complete the whole authorized vertical slice, and do not expand scope to satisfy a test or close an unapproved business branch.

1. Before implementation, derive a traceable acceptance matrix from effective owner authority, approved requirements/contracts, architecture rules, and prior review findings. Include normal, denial, stale, failure, replay, concurrency, rollback, and recovery paths that apply.
2. Implement and verify the complete authorized slice across affected persistence, domain/service, API, authorization, client/UI, and tests. For a design-only or documentation-only authorization, complete its design/test matrix and validators without implementing runtime layers.
3. Adversarially review the actual source and full diff against invariants, authorization, API compatibility, concurrency, idempotency, atomicity/rollback, evidence boundaries, and asynchronous UI recovery. Use an independent reviewer sub-agent when available and authorized; remediate material findings and rerun affected checks.
4. Reuse accepted patterns and regression coverage. Verify real persisted effects and real transport where required; mocks are not substitutes for required integration evidence. Never weaken tests, fabricate results, or mark unexecuted cases PASS.
5. Complete all material findings within authority before submission. Do not ask the owner for routine technical choices. Stop only the dependent branch when a genuine business/authority blocker exists; document the exact boundary and continue independent work.
6. Update traceability, controlled records, and test evidence with exact commands, counts, skips, failures, and NOT RUN items. Review the staged diff and sensitive-data scan; preserve unrelated/untracked work.
7. Commit and push directly to `main` only after applicable local verification passes; confirm remote equality and provide one complete handoff with exact SHA, changed scope, evidence, and residual limitations. READY_FOR_REVIEW is a submission state, not approval, acceptance, DONE, or operational readiness.

## Architecture regression gate

Apply [architecture regression rules](10-architecture-regression.md). During discovery map each change to applicable rule IDs; run the affected architecture checks against the complete affected application dependency graph, not only changed files. Add rule-specific positive and negative regression fixtures when a new invariant or exception is introduced. Inspect violations against approved authority; do not relax checks or rewrite rules just to pass. Record architecture results separately before READY_FOR_REVIEW. Unimplemented or unavailable checks remain NOT RUN/BLOCKED and require an explicit affected-scope review disposition.

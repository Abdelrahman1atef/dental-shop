# Agent Workflow


Discover existing code and applicable requirements → Analyze normal and exception paths, gates and security → Plan smallest coherent vertical slice (files/contracts/tests) → Implement authorized scope → Test actual changes → Review Git diff → Document evidence. Stop only the affected blocked work; proceed independently. Do not ask owner for routine engineering details; explicit decision required for business, scope, architecture or incompatible contract changes. A proposed correction is not evidence of execution. Never edit secrets or deploy without authorization. Use relevant skills/workflows; check their discovery in actual tool.



Authority: S05 §7 and the scoped sources listed in docs/README.md.

## Required task completion and review

1. Read the [authoritative documentation](../../../docs/README.md), the [active task](../../../docs/development/TASK_REGISTER.md), and [review findings](../../../docs/development/REVIEW_FINDINGS.md).
2. Inspect scoped source and instructions, then implement the assigned scope.
3. Execute applicable automated tests, inspect the actual Git diff and scan for secrets.
4. Update affected documentation and traceability. Record executed commands and results in [test evidence](../../../docs/development/TEST_EVIDENCE.md).
5. Before work, fetch and compare `origin/main`; inspect open pull requests and branches and confirm no concurrent work owns the same phase. Use one task branch per phase from synchronized `main`; preserve existing user changes and history.
6. Submit every change through a pull request and wait for review before merge. Never push directly to or merge into `main`. Affected-area automatic CI remains authorized by the [2026-12-11 controlled override](../../../docs/governance/foundation-registers.md#controlled-override--2026-12-11--branch-workflow-and-affected-area-ci); Foundation, browser, provider and deployment checks remain manual/explicitly gated. Do not force-push, deploy, or publish known failing changes. Record base/new SHAs, local results, CI disposition and independent review state.
7. Give the owner the [review handoff](../../../docs/development/GETTING_STARTED.md#review-handoff) in Arabic and stop for independent business implementation review. Approval, merge/deployment authorization and DONE require their separate evidence.

## Mandatory first-pass quality and delivery gate

Apply this gate before declaring any authorized task `READY_FOR_REVIEW`. The active authorization bounds the implementation: complete the whole authorized vertical slice, and do not expand scope to satisfy a test or close an unapproved business branch.

1. Before implementation, derive a traceable acceptance matrix from effective owner authority, approved requirements/contracts, architecture rules, and prior review findings. Include normal, denial, stale, failure, replay, concurrency, rollback, and recovery paths that apply.
2. Implement and verify the complete authorized slice across affected persistence, domain/service, API, authorization, client/UI, and tests. For a design-only or documentation-only authorization, complete its design/test matrix and validators without implementing runtime layers.
3. Adversarially review the actual source and full diff against invariants, authorization, API compatibility, concurrency, idempotency, atomicity/rollback, evidence boundaries, and asynchronous UI recovery. Use an independent reviewer sub-agent when available and authorized; remediate material findings and rerun affected checks.
4. Reuse accepted patterns and regression coverage. Verify real persisted effects and real transport where required; mocks are not substitutes for required integration evidence. Never weaken tests, fabricate results, or mark unexecuted cases PASS.
5. Complete all material findings within authority before submission. Do not ask the owner for routine technical choices. Stop only the dependent branch when a genuine business/authority blocker exists; document the exact boundary and continue independent work.
6. Update traceability, controlled records, and test evidence with exact commands, counts, skips, failures, and NOT RUN items. Review the staged diff and sensitive-data scan; preserve unrelated/untracked work.
7. Keep the change on its task branch through review. Before submission, confirm local `HEAD` equals that branch's remote head and affected-area CI is green; do not merge, force-push, deploy, or publish known failing changes. Record the exact SHA, scope, evidence and residual limitations. READY_FOR_REVIEW is a submission state, not approval, acceptance, DONE, or operational readiness.

## Architecture regression gate

Apply [architecture regression rules](10-architecture-regression.md). During discovery map each change to applicable rule IDs; run the affected architecture checks against the complete affected application dependency graph, not only changed files. Add rule-specific positive and negative regression fixtures when a new invariant or exception is introduced. Inspect violations against approved authority; do not relax checks or rewrite rules just to pass. Record architecture results separately before READY_FOR_REVIEW. Unimplemented or unavailable checks remain NOT RUN/BLOCKED and require an explicit affected-scope review disposition.

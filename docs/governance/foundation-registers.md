# Decision and gate registers

- [Governance authority](authority.md) and [owner decisions](approvals/LATEST_OWNER_DECISIONS_REGISTER_2026-11-22.md) govern business scope.
- [Technical stack decisions](../Dental_Shop_Tech_Stack_v1.0.md) record TECH-001–007. [S05 §2–3](../05_Final_Technical_Review_and_Agent_Rules_APPROVED.md) records the final engineering decisions and controlled corrections.
- [Business gates](gates.md), [feature readiness](../delivery/readiness-matrix.md), [dependencies](../delivery/dependencies.md) and [S05 §6](../05_Final_Technical_Review_and_Agent_Rules_APPROVED.md) retain IDs, scope, closure evidence and stage. The technical gates inherited from S01–S04 remain in their source registers. Foundation artifacts do not close them.

## Controlled override — 2026-12-05

**Owner decision: Simplified Solo Developer Git Workflow (APPROVED).** This overrides the mandatory branch, PR and protected-main requirements in S05-D08 and their corresponding agent and review instructions. The original S05 remains historical evidence. Apply the subsequent Local-first Testing override to S05-D09.

Work on main for assigned tasks. Read approved requirements and rules, implement the assigned scope, run applicable tests, inspect the Git diff and scan for secrets, and update evidence and traceability. Create a descriptive commit, push main directly, record applicable local checks and the CI disposition, and hand off the exact SHA and actual test results for independent review. Stop before the next assigned task. Branches and pull requests require an explicit owner request. Preserve history and user changes. Force pushes, history rewrites and pushing known failing changes are prohibited.

The owner accepted FOUNDATION-03 for Flutter integration and authorized the merge of PR #1 at head `a3ee7ab1aaa0fa52b00417f321f19911c28648f0`. FA-11 through FA-14 remain open before the affected F14/F01 implementation.

## Controlled override — 2026-12-06

**Owner decision: Local-first Testing & On-demand CI (APPROVED).** This overrides
S05-D09 automatic execution and mandatory remote CI for task handoff.
Run applicable contract, unit, lint, formatting and type checks locally.
Run builds when the affected scope requires build-level evidence.
Run Flutter analysis, focused DTO tests and the existing suite for Flutter source changes.
Record why builds are required or outside scope. Preserve independent review
and applicable security and release safeguards.

All GitHub Actions workflows use manual dispatch only. Foundation scopes are
all, backend, web and contracts. Flutter verification defaults to local checks.
Optional Flutter cloud verification requires justification and owner approval.
GitHub Actions must not run during IDENTITY-01.

The owner approved FOUNDATION-04 at `c6ed9152c3778a2ad36a102fc909a46729b42fe2`.

**FOUNDATION READY FOR APPROVED IMPLEMENTATION SLICES**

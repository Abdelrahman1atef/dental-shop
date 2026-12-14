# Implementation Prompt — IDENTITY-02

> **Superseded workflow note:** this document predates the owner's 2026-12-11 and 2026-12-12 workflow decisions, see the [2026-12-12 register entry](../governance/foundation-registers.md#controlled-override--2026-12-12--pull-request-review-workflow). Its instructions to work or push directly on main, or to avoid branches and pull requests, do not apply: every change goes through a branch and a reviewed pull request. The text below is unchanged as a record of how the task was run.

Implement **IDENTITY-02 — Admin Authentication & MFA Design** from the
[final design](IDENTITY-02_DESIGN.md) after integrated design approval is
recorded. The user permits implementation and verification with isolated
synthetic data under the applicable approvals. Ship reviewable application code,
migrations and contract updates for that scope. Do not use production or
operational accounts/data, deploy, enable live identity traffic, or claim
privacy/security gates have closed. Report all owner-facing progress and the
final handoff in Arabic. Use English for technical files and identifiers.

## Authority and discovery

Read the root and scoped agent instructions, latest owner decisions, Governance
v39, [F14](../features/F14.md), FR-AUD-001/004, BR-056/057,
[PERM-21 and PERM-20](../architecture/permissions.md), effective S01 and
S02–S05, the [activation delta](../governance/foundation-registers.md#identity-02--staff-activation-controlled-change),
and [DEP-017/018](../delivery/dependencies.md#dep-017). Read the backend,
Admin Web, security, database and testing skills/workflows. Confirm approval
and inspect current Laravel routes, migrations, exception and DTO infrastructure
and Admin Web API boundary. Preserve IDENTITY-01 evidence and all unaffected
consumer behavior. Resolve routine engineering details from the approved
baseline and stop only the part affected by a genuine conflict or missing approval.

## Deliverables

1. **Contracts.** Apply the approved concrete API overlay from the design.
   Update the operation registry, OpenAPI, validator, fixtures and mappings
   for the affected operations only. Keep existing F14 IDs stable. Assign
   registry IDs to the approved new operations without collision and record
   purpose and compatibility delta. Keep the framework CSRF path outside the
   business registry. Preserve customer contracts and identity release gates.
   Specify strict requests, envelope/headers, per-operation status and codes,
   representation-bound ETags and exact security alternatives. Document
   additive projection fields and one-time code behavior on original success
   versus idempotent replay. Never put secret responses in replay records.
2. **Physical implementation and Laravel.** Apply the approved MySQL physical
   slice and FK/unique/check constraints, with test-only provisioning fixtures.
   Implement transactional interactive first-owner Artisan setup, atomic audit,
   last-owner protection and no bootstrap recovery. Implement named staff
   creation without default grants, pending activation with a hashed,
   account-bound one-use 24-hour code, cancellation/reissue and private password
   setting. Apply 15–128 character admin password policy, local blocklist,
   whole-password verification without truncation, current credential plus
   applicable MFA for change, and session invalidation. Keep forgotten-password
   recovery deferred. Implement RFC 6238 enrollment and challenge verification,
   secret encryption, attempt bounds, and single-use challenge/code plus
   cross-session step replay protection. Implement ordinary and emergency
   recovery for staff and sole owner exactly as specified in the SOP.
3. **Session and recovery safety.** Use separate named admin cookie, provider,
   server session, CSRF context and exact trusted origins. Enforce 30-minute idle
   and 8-hour absolute session windows, 60-minute MFA freshness, 5-minute
   freshness for the listed security operations and 10-minute restricted
   sessions, centrally configured on the server. Polling never renews idle and
   refresh never replays a rejected mutation. Invalidate old sessions/proofs on
   disablement, grant/credential change and recovery, with current authorization
   checks on protected requests and idempotent replay. Preserve the scoped
   recovery handle on the atomic redemption transaction so a lost response
   cannot require reusing the consumed code. A lost or expired handle and
   missing alternate proof must fail closed. If confirmation succeeds but its
   response is lost, allow the approved authenticated rotation of recovery codes
   after fresh sign-in with the verified new factor. Do not issue reusable
   portable MFA proof, admin bearer credentials or Remember Me.
4. **Permissions, Admin Web and audit.** Enforce PERM-21 and approved audit
   access on the server. Use only the reviewed effective bootstrap projection
   in Admin Web, with no owner wildcard, role-name inference, or unapproved grant
   mappings. Use the existing client for sign-in, onboarding, enrollment,
   challenges, recovery, password change and applicable audit views. Handle
   restricted/error/loading/denied and revoked states. Prevent protected
   cache display and stale callbacks after expiry/revocation. Redact all
   credentials and session data from logs/telemetry/cache. Apply approved
   retention classifications, holds, authorized disposal, backup/restore
   consideration and auditable restricted access. Only synthetic data may
   exercise disposal, key and recovery procedures until operational approval.
5. **Scope boundaries.** No F01/customer changes, Flutter work, real-data activation,
   new business grants, financial transactions, paid messaging providers, or
   IDENTITY-03. Keep DEP-017 open for actual legal/privacy acceptance and keep
   applicable deployment/session/MFA/authorization gates open until verified.
   Record evidence of the exact scope exercised.

## Required local verification

Run applicable local checks and record commands, toolchains and exact outcomes.
Follow the [design acceptance cases](IDENTITY-02_DESIGN.md#acceptance-cases).

- Foundation validator, pinned OpenAPI specification validation, contract
  regression and explicit status/header/gate/producer-consumer checks. Verify
  wrong-audience credentials fail and protected DTOs omit secret-bearing fields.
- Laravel Pint, affected PHPUnit suites, independent-connection isolated
  MySQL verification of migrations, uniqueness/constraints and locking. Include
  first-owner and staff activation concurrency, session/CSRF audience
  isolation, replay races, rollback when audit fails and unsigned ID behavior
  where applicable. Do not use any store containing real accounts.
- Local Admin Web lint, formatting, typecheck and complete Vitest suites.
  Verify auth tests are discovered. Exercise user-facing recovery states and
  new CSRF/client safety paths with automated fixtures and authorized automated
  isolation tests. Do not conduct manual browser test rounds. Record any
  deployment-specific acceptance still pending. Build Admin Web only if the
  actual changed scope requires build verification; no unrelated builds.
- Freeze/inject the clock for session, MFA/challenge, activation, emergency
  authorization and retention boundaries. Exercise unrelated financial event
  exclusion, hold precedence/failure and loss of password, response and
  restricted session separately. Never report a synthetic test as real recovery,
  live access, legal compliance or deployed isolation evidence.
- Review staged diff, run whitespace and secret checks, inspect fixture
  isolation, and verify no deployment settings or unrelated apps changed.
  GitHub Actions remain manual only. Do not dispatch during the task unless
  separately authorized by the owner.

## Git and independent review

Work directly on main. Update the task register, project status, review findings,
changelog as relevant, test evidence and affected traceability. Commit and push
only the verified scoped delta after local checks. No PR, branch, force push
or deployment. Verify that remote main points to the exact submitted SHA.
Report the baseline, submitted SHA, scope, test outcomes, residual gates and
review points in Arabic. Stop for independent review before further work.

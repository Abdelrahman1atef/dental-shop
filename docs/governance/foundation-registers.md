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


## IDENTITY-02 — staff activation controlled change

**APPROVED scope, 2026-12-06.** The owner approved an account-bound one-time
activation code for F14 staff activation and controlled corrections to
F14-API-009, affected contracts and physical definitions. See the
[activation decision](../development/IDENTITY-02_DESIGN.md#initial-staff-credential-delivery--approved).
This delta is scoped to named staff under PERM-21 and DEP-018. The original
[S02](../02_API_Design_and_Rules_APPROVED.md) is retained as historical evidence.

- F14-API-009 creates the named account without a password in the creation
  request. The first successful issuance can display the activation code once
  to the authorized owner, separately from the normal AdminUser projection.
  Idempotent replay must never return the original code or create a new one.
  A lost issuance response is handled by explicit cancel/reissue for that
  account. Retain the operation ID and creation idempotency.
- The final API design must account for redemption to set the first password
  and owner-controlled cancellation/reissue. These are distinct effects from
  sign-in, account creation and password recovery. Specify their authorization,
  lifecycle, response and error semantics before registering any route or
  operation ID. Codes are never included in URLs, general DTOs or logs.
- Keep existing admin status values. Derive pending activation from absence
  of an established password credential for the staff account, separately
  from enabled/disabled status. The affected physical slice must permit a
  pending staff principal without a password hash and persist account-bound
  code hashes with expiry and consumption/revocation evidence. Reject
  sign-in for missing credentials and activation for disabled accounts.
  Serialize issue/reissue/redeem on the account so only one code is usable
  at a time. Commit password establishment and consumption together.
  The initial owner provisioning path still requires a password hash.
- Validate duplicate and expired codes, invalidated predecessors, wrong
  account, disabled account, concurrent redemption and reissue, lost issuance
  response, password establishment without session creation, absent default
  grants and redaction. Detailed SQL and route contracts are part of the
  integrated design review. No DDL or runtime route is authorized here.

## IDENTITY-02 — admin passwords and limited identity retention

**Owner-approved engineering decisions, 2026-12-06.** Apply the
[admin password policy](../development/IDENTITY-02_DESIGN.md#admin-password-policy--approved)
to the affected S02 admin credential operations. Defer forgotten-password
recovery. Apply the [limited identity retention schedule](../development/IDENTITY-02_DESIGN.md#affected-dep-017-engineering-baseline--approved)
to the affected security data only. The original S02 and S01 remain baseline
evidence. Final legal review and runtime security evidence remain required
before real-account use; DEP-017 is not fully closed.

The proposed [concrete API overlay](../development/IDENTITY-02_DESIGN.md#concrete-api-contracts-for-final-review)
and [physical definitions](../development/IDENTITY-02_DESIGN.md#physical-definitions-for-the-affected-migration-slice)
were approved at `9c27afea225e99b1d1566111f474d0019cd352c7` for synthetic
implementation only. The controlled registry extension assigns
F14-API-025 through F14-API-033 in design order, preserving the 274 extracted
S02 baseline operations and existing IDs. Do not register the isolated
framework CSRF endpoint as a business operation. F14-API-013 remains gated
where staff grant mappings are unresolved.

## IDENTITY-03 — customer Firebase identity controlled change

**APPROVED, 2026-12-06, synthetic implementation only.** Owner decision
`DR-CUSTOMER-AUTH-001` selects Firebase Authentication as the only customer
credential provider, verified mandatory email, mandatory Egyptian mobile for
operational contact, Email/Password and Google providers, native Firebase
verification/reset/linking, Firebase Web Session Cookies behind isolated
Laravel customer sessions, and Firebase ID Tokens for Flutter. Laravel/MySQL
continue to own local customer mapping, status, authorization, and commercial
ownership. `DR-C02-CONTACT-001` is partially superseded only for email
optionality; its contact and no-marketing-consent rules remain. The SMS-first
IDENTITY-03 proposal is historical and superseded.

Synthetic implementation does not close DEP-022 runtime/provider configuration,
DEP-017 privacy/legal/processor evidence, DEP-016 recovery evidence, DEP-018
admin operational evidence, DG-06, S03-G03/S04-G03 topology, S04-G01/F14-API-013,
Google OAuth, email delivery, or deployment/launch gates. Production Firebase,
real customer data, paid billing, deployment, and GitHub Actions remain outside
the authorization.


## IDENTITY-03 — synthetic progression accepted 2026-12-07

Owner accepted `c1c3a4e5fdd60f4ffce2865665c579571a68eec2` for synthetic progression after independent source review; see [acceptance record](../development/REVIEW_FINDINGS.md#identity-03--owner-acceptance-for-synthetic-progression-2026-12-07). The owner authorized F02 draft catalog design only. No production readiness, operational gate closure, new grant, provider configuration or implementation authorization is implied.

## Controlled override — 2026-12-11 — branch workflow and affected-area CI

The owner authorized a branch-based workflow with affected-area automatic CI while preserving manual-only Foundation verification, local-first testing, independent business implementation review, and explicit deployment authorization. This controlled override supersedes only the 2026-12-05 direct-main workflow and 2026-12-06 manual-only CI instructions for future authorized work. It does not authorize merging, deployment, browser/provider execution, automatic Foundation checks, or unrelated application builds. CI must be path-scoped and run only the affected application's checks; architecture-meta changes run the meta suite. Keep historical override records intact. The exact owner authorization is recorded in [OWNER_DECISIONS_2026-12-11_F06_STAGE_3_IMPLEMENTATION_AND_WORKFLOW](approvals/OWNER_DECISIONS_2026-12-11_F06_STAGE_3_IMPLEMENTATION_AND_WORKFLOW.md).

## Controlled override — 2026-12-12 — pull-request review workflow

The owner directed the working rules that follow, verbatim in substance and carried in full. He did not authorize merging without review at any point: the 2026-12-11 record preserves independent business implementation review and its Phase E stops at READY_FOR_REVIEW without self-approval. An earlier repository summary that read the 2026-12-11 authorization as merge-after-CI-without-review contradicted that record and is withdrawn; this direction states the branch, merge and review steps plainly.

1. One phase at a time, and one branch per phase.
2. Before any work, fetch and inspect the open pull requests and branches, and confirm nobody else is working on the same thing.
3. No merge and no direct push to `main`. All work through a pull request, and review before merge.
4. Any product decision - payment gateway, policy, schema - goes to the project owner; do not build on a guess.
5. Work inside `dental-shop` only; `Almasader-Flutter` is neither touched nor read.
6. What is worth keeping from a retired branch moves to a new branch off `main` as its own pull request, saying it came from the old branch; the old branch and its pull request are left alone.

The 2026-12-11 affected-area automatic CI authorization remains effective. Foundation, browser, provider, deployment, and operational checks remain gated. Do not begin a successor phase without the owner's explicit instruction. The exact instruction is preserved in [the 2026-12-12 owner decision](approvals/OWNER_DECISIONS_2026-12-12_F06_STAGE_3_BRANCH_SELECTION.md).

## WEB-00 controlled update - 2026-12-17

Owner instruction in this session approves Revision 2.0 discovery only. For the two React apps, light and dark selection supersedes the S04 section 16 switcher exclusion for planned presentation scope. Retain current density, Arabic and English, RTL and LTR. Verify preference isolation, first paint, contrast and regression before acceptance. No runtime, permission, API, DB, backend or mobile change. Owner directs local main only for this task, superseding branch and automatic CI directions here. No push, PR, Actions, browser, screenshots or deployment. The [WEB-00 handoff](../development/web-ui-rebuild/README.md) records remaining gates.

## Web rebuild progression · 17 December 2026

The owner directed use of Cairo for Arabic and English and authorized all remaining KelanCare web rebuild phases through WEB-22 without waiting for additional phase approvals. This supersedes earlier WEB-00 and WEB-01 progression holds for the two React applications. Preserve local main, no push, PR, merge, CI, browser, screenshots or deployment. Business, API, database, audit, security, mobile and independent verification requirements remain in force. [Delivery record](../development/web-ui-rebuild/WEB_DELIVERY.md).

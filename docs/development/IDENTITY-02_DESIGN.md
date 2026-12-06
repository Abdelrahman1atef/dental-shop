# IDENTITY-02 — Admin Authentication & MFA Design

Design in progress. Implementation requires approval of the integrated design
and closure of the affected gates.

## First owner provisioning — APPROVED

Owner decision, 2026-12-06. Create the first named owner through a secure,
interactive, one-time Laravel Artisan CLI command in an authorized operating
environment. Accept the password through a hidden prompt. Public admin
registration and default passwords are prohibited.

Commit first-owner provisioning and its durable Audit Log record atomically.
Prevent concurrent duplicate provisioning at the database transaction boundary.
The operation must fail closed after provisioning and must not create another
owner or produce an authenticated or MFA-verified session. It cannot serve as
account recovery or bypass either authentication factor. Audit attribution and
outcome must be recorded without passwords, seeds, codes or tokens.

Staff provisioning and role assignments remain subject to the approved
[PERM-21 matrix](../architecture/permissions.md) and
[F14 requirements](../features/F14.md). This decision adds no web route or
business permission.

Acceptance design must cover initial success, refusal on repeat and concurrent
attempts, atomic rollback when the audit record cannot be written, secret-free
audit output and absence of a session or MFA bypass. No execution evidence yet.

## MFA factor — APPROVED

Owner decision, 2026-12-06. Use [RFC 6238 TOTP](https://www.rfc-editor.org/rfc/rfc6238)
via an authenticator app as the pilot admin second factor. Require it for the
owner and every admin with access to financial data or operations under the
approved policy. Encrypt TOTP secrets, reject reuse of accepted codes, throttle
attempts, and bind MFA proof to the current session. SMS and email OTP and paid
external providers are excluded.

This settles factor choice under [DEP-018](../delivery/dependencies.md#dep-018).
See the separate enrollment and recovery decisions below. No runtime capability
or implementation evidence is authorized by this record.

## Enrollment and lost-phone recovery — APPROVED

Owner decision, 2026-12-06. Restrict the first password-authenticated session
to MFA enrollment until the account proves a valid TOTP from its pending
factor. Activate the factor only upon successful verification. Generate a
high-entropy random recovery code, display it once, and store only its hash.
A previously enrolled account cannot replace its factor with a password alone.

For a lost phone, verify the current password and unused recovery code. Consume
the code atomically and prevent replay. Revoke the old factor and previous
sessions on recovery. Limit the recovery session to replacement enrollment.
Restore protected access only after binding and verifying the replacement
factor and signing in again. Issue a new recovery code and invalidate the
previous code. Audit enrollment and recovery without secrets. The original
owner provisioning command must never bypass MFA or recover the account.

If both the phone and ordinary recovery code are unavailable, apply the
separately approved emergency recovery policy below once implemented.

## Emergency recovery for loss of both proofs — APPROVED

Owner decision, 2026-12-06.

- Staff: Under PERM-21, the named owner may issue an emergency authorization
  after verifying the employee's identity and presenting fresh MFA proof.
  The authorization is account-bound, expiring, single-use and revocable.
  It cannot change grants or replace the employee's password. On redemption,
  revoke previous sessions, the previous factor and recovery codes.
- Sole owner: Issue a separate high-entropy, single-use emergency code, show it
  once, and keep it offline in a secure location separate from the phone and
  ordinary recovery code. Store only its hash. Require the owner password and
  consume the emergency code atomically. Revoke previous sessions, the previous
  factor, and previous recovery codes. Issue new ordinary and emergency codes
  after verified replacement. The Artisan bootstrap command cannot recover
  access or bypass MFA.

Restrict both paths to replacement enrollment. Protected access resumes only
after verifying the new factor and signing in again. Audit each operation
without secrets. Notify the account holder through an established trusted
channel, with no new provider assumed and no paid external service. Missing
required recovery proofs leave the account blocked.

## Session lifetime, MFA freshness and revocation — APPROVED

Owner decision, 2026-12-06.

| Control | Approved limit |
| --- | --- |
| Admin session idle timeout | 30 minutes |
| Admin session absolute lifetime | 8 hours from sign-in |
| MFA verification lifetime | 60 minutes from successful verification |
| Restricted enrollment or recovery session lifetime | 10 minutes |
| Fresh MFA for highly sensitive security operations | Successful verification within the last 5 minutes |

Enforce expiry on the server. Background activity does not renew the idle
window. Bind MFA proof to the current admin session and authorization
version. Activity does not extend proof. Require fresh sign-in after session
expiry. If only MFA proof expires, require fresh verification for protected
access without automatically replaying a rejected command. Do not rely on
browser timers as enforcement. Keep the limits centrally configurable on the
server without an admin settings screen. No admin Remember Me in the pilot.

Logout revokes the current admin session, MFA proof and CSRF context.
Disablement, grant changes, credential changes and recovery invalidate admin
sessions and proofs through current server-side authorization state and
version checks. Check protected requests and replays; recheck sensitive
mutations under the approved locking boundary. Isolate admin sessions from
customer sessions. Admin Web hides and clears affected protected data on MFA
expiry or detected invalidation and revalidates on focus, reconnect and
protected entry.

## Initial staff credential delivery — APPROVED

Owner decision, 2026-12-06. Under PERM-21 the owner creates a named staff
account with no default grants. The employee sets their own password.
Generate a strong random activation code bound to that account, valid for
24 hours. Show it once through a trusted handoff, store only its hash, and
consume it atomically. An authorized owner may cancel or replace the code
against the same account. Invalidate the old code immediately on replacement.
Keep sign-in blocked until activation completes and require MFA before
protected access wherever the approved policy requires it. Audit creation,
activation, revocation and reissue without secrets. Paid SMS and email
delivery are excluded.

See the [controlled contract and physical-design delta](../governance/foundation-registers.md#identity-02--staff-activation-controlled-change).
The new operation shapes and migration design remain gated pending integrated
design approval.

## Admin password policy — PROPOSED

Use a 15-character minimum for all admin passwords and retain the S02
128-character maximum. Permit passphrases, spaces, paste and password managers.
Use a local common and known-compromised password blocklist. Do not impose
mandatory character classes or periodic rotation. Require a change on evidence
of compromise. Apply the same policy to owner provisioning, employee activation
and later password changes. Customer passwords are outside this decision.

## Remaining decisions and delivery gates

1. **Admin password policy and forgotten-password boundary.** Confirm the
   proposed password rules above as one policy. A user who knows their current
   password may change it after reauthentication. An existing TOTP factor or
   either type of recovery code alone does not authorize password replacement.
   Propose deferring forgotten-password reset for this slice. A locked-out
   employee stays blocked and may be disabled through the existing controlled
   owner operation. Loss of the sole owner's password stays blocked pending
   an approved identity-proofing procedure. No bootstrap, operator or database
   reset path is included.
2. **Affected DEP-017 records decision.** Legal/Privacy, Security and Finance
   must approve the minimum auth and recovery audit fields, readers, retention
   and disposal or hold rules for this slice. This is an existing pre-build
   dependency for durable identifiable audit storage; isolated synthetic tests and other unaffected work can be assessed separately.
   Use no real-account pilot data before the applicable approval. No new
   financial retention policy, legal assertion or duration is proposed here.

The integrated design still requires explicit approval. DEP-018 also requires
the threat model, chosen factor and recovery SOP below. Existing validation
gates retain their evidence requirements. Do not close S03-G03 or S04-G03
without isolated session/CSRF evidence. For S04-G01, use only an explicitly
reviewed projection of the existing owner security operations; do not expose
business menus from role names or implement finance roles in this slice.
Unrelated financial role mapping, customer authentication, general retention
and notification-provider selection remain outside the slice.

## Integrated technical design — DRAFT FOR REVIEW

### Scope and authority

Primary requirements: [F14](../features/F14.md), FR-AUD-001/004,
BR-056/057 and [PERM-21](../architecture/permissions.md), with the effective
S01 definitions and S02–S05. Only named owner administration, named staff
onboarding, password sign-in, required MFA, session isolation, revocation and
recovery are in scope. Maker-checker protection remains structural: staff
cannot turn credential or role management into authorization of an owner-only
finance action. Apply the approved permissions on the server, deny by default
and never use an owner wildcard. Leave unapproved grant assignments disabled.

### Threat model

| Threat or failure | Control and verification |
| --- | --- |
| Online guessing, credential stuffing and account enumeration | One generic login denial for wrong, unknown, disabled or pending accounts. Apply S02 login throttling per identity/IP and aggregate IP. Separate bounded attempt controls for activation, MFA and recovery. Exercise the same response shape and throttling for unknown identities. |
| Forged or replayed activation, TOTP and recovery proof | Bind proofs to purpose, account, and session/authorization version where applicable. Server-side expiry, single-use transitions and transactional locking. Reject TOTP reuse across sessions for the same factor, even if a new challenge is created. |
| Stolen session, fixation or cross-app credential confusion | Rotate the session ID at sign-in and privilege transitions. Scope admin provider, session and CSRF cookies independently; check active state, authorization version and permission server-side. No admin bearer or persistent browser token. |
| TOTP phishing, secret disclosure or insider misuse | TOTP remains susceptible to real-time phishing. Encrypt unique factor secrets with application-managed keys, protect enrollment channels, require recent MFA for owner security mutations, redact logs and prevent credentials in URLs or replay stores. Separate code custody from ordinary login. Audit and notify on recovery. |
| Concurrent first-owner setup, privilege escalation and stale grants | Database-enforced singleton bootstrap marker, transactional audit, last-owner guard, explicit grants and protected state rechecks. Test concurrent provisioning, reissue, redemption and grant change against stale sessions. |
| Lost credentials, audit outage and key loss | Recovery SOP below. Roll back security mutations when the required audit write fails. Keep runtime secrets and encryption keys out of the repository and test backups/restores with synthetic material. A lost key or missing proof leaves protected access blocked. |

### Database and transactional boundaries

| Record | Candidate physical design and invariant |
| --- | --- |
| Admin users and grants | Extend the effective S01 identity tables. Keep named account IDs and public Admin DTO identifiers as lossless decimal strings. Admin staff pending activation has nullable password hash under the approved controlled delta; a bootstrapped owner must have a hash. Keep status vocabulary and independent `version` and `auth_version`. Maintain FK restrictions, active-assignment uniqueness and last-owner invariant. |
| Owner bootstrap marker | One fixed primary-key row, created in the transaction with the owner, authorized assignment and audit event. Use database uniqueness to serialize concurrent first creation even when no accounts exist. An existing marker blocks any repeat. |
| TOTP factor | Account FK, encrypted secret, pending/active lifecycle timestamps and last accepted time-step. One active factor per account and tightly scoped pending factor; consume a time-step with a locked conditional write. Destroy unusable secret material under the approved lifecycle. |
| Admin security proofs | Account FK, explicit purpose, hash for secret-bearing proofs, issued/expiry/consumed/revoked timestamps, session and authorization-version bindings where applicable. Index account/purpose and expiry. Serialize issuance, reissue and consumption per account. Only one current activation code; distinct purpose for regular and owner emergency recovery. Never store raw activation/recovery proofs. |
| Admin session and MFA proof | Isolated server-side store. Record account, version, issue time, last qualifying activity and MFA verification time. Use approved limits and purge transient expired data through the reviewed lifecycle. MFA proof is session state, never returned as a portable credential. |
| Audit event | Stable actor/subject references, action, UTC time, outcome, safe reason and request correlation as needed. Exclude passwords, codes, factor secrets and raw session material. Successful security mutations and audit writes commit together. Failed attempts use bounded, secret-free logging. Durable retention and access follow the affected DEP-017 approval. |

Add indexes and named foreign keys with effective S01 casing/collation and key
types. Use the admin account as the serialization boundary for competing
security operations. Revalidate actor permission and relevant proof before
effects. Verify constraints and rollback on isolated MySQL before submission.

### API and Admin Web

| Contract | Draft design |
| --- | --- |
| F14-API-001 login | `{username,password}` through the isolated admin cookie and CSRF flow. Return the approved AdminSession projection. Pending activation or invalid credentials return a generic `401 UNAUTHENTICATED`. A password-verified session gains no privileges requiring MFA. |
| F14-API-002 / 003 logout and bootstrap | Retain current-session isolation and AdminSession projection. Logout clears only admin session/MFA/CSRF. Add reviewed session-stage metadata only if needed to distinguish enrollment-required, verification-required and recovery-only UI without exposing secrets. |
| F14-API-004 / 005 challenge and verify | Issue a short-lived single-use challenge for the current account, session and auth version. Submit TOTP as a string to preserve leading zeros. Verification binds proof server-side; use canonical safe 401/403/429 responses according to failed precondition. No bearer, implicit business grant or reusable proof. |
| F14-API-006 enrollment and confirmation | A restricted enrollment state can read a short-lived provisioning value through a non-cacheable response, then confirm using TOTP. Specify the initiation operation separately from confirmation because it creates a pending secret and has a different response. Display recovery material once after confirmation. No route ID or OpenAPI registration until the controlled contract is approved. |
| F14-API-009 staff creation and activation | Apply the recorded controlled change. Initial successful creation returns one-time activation material outside the normal AdminUser projection. Authorized idempotent replay returns only the safe recorded creation result. Add separately justified redeem and cancel/reissue operations to the design. Redeem makes the first password effective without issuing a session. |
| Emergency recovery and password change | Separate operation purposes: authorize/revoke staff recovery, redeem a recovery proof, and change a known password. Staff authorization requires current owner permission and MFA within five minutes. Recovery verifies the password and appropriate independent proof and returns only a restricted enrollment session. Password change verifies current credentials, applies the password policy and invalidates sessions. No self-service forgotten-password route in this draft. |

Use S02 success/error envelopes and correlation headers, strict request schemas
and allowlisted response projections. Mark any secret-bearing response
non-cacheable. Retain required version/idempotency semantics for applicable
management commands, never replay secrets and reject stale credentials before
process or replay. Document final paths, shapes and status/code cases before
any registry change. Use same-origin proxy routing in Admin Web, independent
host-scoped admin cookies and separate scoped CSRF bootstrap and credential
names from Customer Web. Validate concrete origins per environment from
deployment configuration. The client renders restrictive enrollment/recovery
states from verified session state, clears protected data on expiry or denial
and does not silently replay blocked mutations.

### Recovery SOP

1. Verify the current password and the correct purpose-specific recovery
   proof. For an employee who lost both proofs, the named owner verifies identity
   over the established channel and authorizes the staff recovery with fresh
   MFA. An undisputed identity check and current MFA are prerequisites.
2. Consume the proof and revoke the old factor, codes and sessions atomically.
   Record the event with no secrets and notify through the established channel.
   Return a short-lived enrollment-only session. If it expires before
   completion, keep protected access blocked. For staff, issue a new
   authorization after repeating the owner checks. For the sole owner, a
   browser interruption can resume only with the same still-valid restricted
   session. Preserve the one-use rule and withhold new recovery codes until
   successful replacement. Test interrupted sole-owner recovery explicitly.
3. Confirm possession of the replacement with a valid TOTP, issue new recovery
   material and require a fresh sign-in before protected access. Keep unavailable,
   expired, replayed or mismatched proof cases blocked. The initial bootstrap
   and direct database edits are never recovery procedures.

If the sole owner's restricted session is lost or expires after consuming the
last usable proof, access stays blocked. This follows the already-approved
one-use and fail-closed policy. Include that outcome in operator instructions
before initiating recovery.

### Acceptance cases

- Bootstrap succeeds once with an atomic audit event. Duplicate/concurrent
  attempts, existing owner, audit write failure and unavailable secret input
  fail without account/session creation.
- Authorized staff creation has no grants. Activation succeeds once and
  establishes only the credential; wrong-account, expired, canceled, disabled,
  concurrently submitted and replayed codes fail. Reissuing invalidates the
  predecessor. Creation replay cannot disclose a code.
- Correct login, generic wrong/unknown/pending/disabled cases, rate limiting,
  CSRF mismatch, session fixation and admin/customer coexistence. Verify
  independent sign-out and stale callback handling.
- First TOTP enrollment, valid and invalid code, leading zero, expiry/window
  boundary, cross-account/session proof rejection, replay across two sessions,
  simultaneous verification, expired MFA and five-minute freshness boundaries.
- Recovery with each approved proof, password and owner authority failure,
  missing or stale MFA, expiry, revoked token, repeat recovery, interrupted
  enrollment, audit rollback, prior session revocation and no pre-verification
  protected access. Verify replacement codes and no bootstrap bypass.
- Server-controlled idle/absolute expiry and non-renewal by polling. Revoke on
  disable, grant/credential change and logout. Stale or in-flight protected
  commands must reauthorize; verify no replay after MFA refresh.
- Positive and negative PERM-21 tests and maker-checker denial for staff.
  Preserve audit attribution without showing credential data.
- Run local contract validation, Laravel isolated MySQL and feature suites,
  Admin Web unit/type/lint checks and automated isolated session acceptance
  consistent with the project test policy. Evidence from synthetic fixtures
  is distinct from deployment and actual recovery acceptance. GitHub Actions
  remain manual and are not needed for this design update.

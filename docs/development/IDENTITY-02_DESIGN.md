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
The concrete operation shapes and migration design are submitted below for integrated approval.

## Admin password policy — APPROVED

Owner decision, 2026-12-06. Use 15–128 characters. Accept passphrases,
spaces, paste and password managers. Reject common and known-compromised
passwords with a local blocklist. Do not impose composition or periodic
rotation rules. Verify the current credential and applicable MFA before a
password change and invalidate prior sessions. Apply these rules to owner
provisioning, staff activation and password changes. Preserve all approved
MFA recovery rules. Forgotten-password recovery is deferred.

## Affected DEP-017 engineering baseline — APPROVED

Keep authentication and MFA attempt events for 180 days; account lifecycle,
credential change and recovery events for 12 calendar months; and role and
permission change records for at least 12 calendar months, subject to applicable
legal and financial requirements. Purge transient sessions/proofs when no
longer required for the approved security purpose. Classify events by security
purpose. A documented hold takes precedence. Do not apply these defaults to
financial records or unrelated store data. Set limits centrally with no new
admin settings screen.

Minimize audit data to actor and subject IDs where known, event type, UTC time,
outcome, safe reason code, request correlation ID and justified minimal context.
Unknown accounts have no fabricated identifiers. No passwords, raw session
data, codes or factor secrets. Owner and expressly authorized readers only.
Runtime users cannot edit audit records. Retention workers must use narrow
authorization, honor holds, and perform controlled disposal including backup
expiry/restore handling and approved privacy-rights requests. Revalidate holds
before deletion; when hold state is uncertain, suspend disposal. Never cascade
audit deletion from an account record.

These durations are engineering defaults for synthetic implementation. Legal
review, actual backup/disposal procedures and applicable privacy/security
acceptance remain prerequisites to using operational data. DEP-017 is not
fully closed.

## Integrated technical design — APPROVED FOR IMPLEMENTATION (SYNTHETIC ONLY)

The owner approved design commit `9c27afea225e99b1d1566111f474d0019cd352c7`, including the two-minute TOTP challenge and 24-hour staff recovery authorization. The recorded functional and engineering decisions support synthetic
implementation under the applicable approvals. Deployments and real-account
use require affected privacy and security gates to close with evidence. Do not
close DEP-018, S03-G03, S04-G03 or S04-G01 on the basis of this document alone.
Use an explicitly reviewed projection limited to existing owner security
operations. Finance roles and workflows, customer authentication, general
retention and notification-provider selection remain outside this slice.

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

### Physical definitions for the affected migration slice

These are the target MySQL definitions for the synthetic implementation.
Use InnoDB and the effective S01 conventions. `id` below is
`BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY` unless another PK is specified.
`t` means UTC `DATETIME(6)`. Required fields below are NOT NULL with no
implicit default. Nullable fields default to NULL. Identity FKs use
`ON DELETE RESTRICT`. Apply the physical changes only in the implementation
slice, preserving the baseline [four tables](../architecture/effective-database.md#identity-01-physical-definitions)
except for the recorded activation delta and additions here.

| Table | Columns, keys and constraints |
| --- | --- |
| `admin_users` overlay | `password_hash VARCHAR(255) NULL`; `mfa_initialized_at t NULL` is a durable enrollment marker set on first verification, retained after revocation so an account cannot enter first-time enrollment after recovery. Preserve unique username, timestamps, status, default version/auth_version, and existing checks. Pending staff activation is derived from lack of a password, not a new status. |
| `admin_roles`, `admin_role_assignments` | Use the effective four-table definitions, including generated active marker, restricted FKs, and one active assignment per pair. No additional business role seed. The bootstrap transaction assigns the approved owner designation only. |
| `admin_owner_bootstrap` | `marker TINYINT UNSIGNED PRIMARY KEY CHECK (marker = 1)`, `owner_id BIGINT UNSIGNED UNIQUE` FK to admin, `created_at t`. Reject a conflicting authoritative owner even if the marker is missing. Never delete the marker through runtime. |
| `auth_factors` overlay | S01 `id`, `created_at t`, `updated_at t`, `admin_user_id BIGINT UNSIGNED` FK, `factor_type VARCHAR(40) CHECK = 'totp'`, `enrollment_state VARCHAR(30) CHECK IN ('pending','active','revoked')`, `verified_at t NULL`, `revoked_at t NULL`. Replace the unused secret reference in this slice with `secret_ciphertext TEXT NULL`; require ciphertext while pending/active and clear it on revocation. Add `enrollment_binding BINARY(32) NULL` and `enrollment_expires_at t NULL` required while pending, plus `last_accepted_step BIGINT UNSIGNED NULL` required when active. Generated nullable `active_marker TINYINT` and `pending_marker TINYINT` give unique `(admin_user_id, active_marker)` and `(admin_user_id, pending_marker)`. Index pending expiry and account/state. |
| `admin_security_proofs` | `id`, account FK, `purpose VARCHAR(32)` constrained to `activation`, `totp_challenge`, `recovery_code`, `owner_emergency`, `staff_recovery`; `secret_hash BINARY(32) NULL` (HMAC digest for uniformly random secret-bearing proofs, absent for challenges); `issued_by BIGINT UNSIGNED NULL` admin FK, `reason_code VARCHAR(80) NULL`, `auth_version INT UNSIGNED NULL`, `session_binding BINARY(32) NULL`, `issued_at t`, `expires_at t NULL`, `consumed_at t NULL`, `revoked_at t NULL`. Require expiry for activation, challenge and staff authorization; require session/version binding for challenge. Generated nullable current marker from unconsumed/unrevoked state, unique `(admin_user_id,purpose,current_marker)`. Revoke expired predecessors before reissue. Index `(purpose,expires_at)` and `(admin_user_id,purpose,issued_at)`. Recovery codes persist until replacement, redemption, disablement or revocation under policy. |
| `admin_sessions` | `handle_hash BINARY(32) PRIMARY KEY`, `admin_user_id BIGINT UNSIGNED NULL` FK, `auth_version INT UNSIGNED NULL`, `stage VARCHAR(32)` constrained to `transport`, `active`, `enrollment_required`, `mfa_required`, `recovery_enrollment`, `issued_at t`, `last_activity_at t`, `absolute_expires_at t`, `mfa_verified_at t NULL`, `revoked_at t NULL`, `csrf_state TEXT` encrypted when persisted. Require account and version in all non-transport stages; no MFA proof in restricted stages. Index account/revocation and absolute expiry. Framework session storage may hold serialized state via an adapter if it preserves these enforceable fields and atomic recovery transition. |
| `admin_identity_replays` | `actor_id BIGINT UNSIGNED` FK, `operation VARCHAR(96)`, `request_key CHAR(36) ASCII`, `request_hash CHAR(64) ASCII`, `safe_result JSON`, `created_at t`; composite PK over actor/operation/key. Serialize on actor. Store only safe IDs and non-secret outcome fields for replay; reconstruct the current allowlisted user projection after authorization. Durable replay record lifecycle remains subject to affected DEP-017 acceptance. |
| `audit_events` | Use S01 physical columns and indexes. For these event classes use `safe_metadata` with a strict allowlist containing outcome, safe reason code and justified minimal context; no generic input dumps. Correlation and event identifiers are never proof material. Add `(occurred_at,id)` if needed for bounded purge. No cascade deletion. |
| `identity_audit_holds` | `id`, `audit_event_id BIGINT UNSIGNED` FK to audit event, `reason_reference VARCHAR(120)`, `placed_at t`, `released_at t NULL`. Unique event/reference; index event/released time. No normal admin mutation route. The controlled retention service must check and lock relevant records before deleting eligible released holds/events in the same transaction. The operational hold authority and schedule require acceptance before real use. |

Use a shared versioned application key scheme for purpose-separated code/handle
digests and authenticated encryption for TOTP secrets. Do not retain a plaintext
session token in the auth tables or audit events. Never write code strings into
idempotency state. Enforce lock order on actor and subject roots by ascending
ID before changing grants/factors/proofs; bootstrap serializes on the marker.
In the recovery transition preserve only the transport handle that authorized
the specific operation, as restricted state under the new version. All former
access sessions are invalidated. Test clean install, upgrade where a prior
baseline exists, MySQL CHECK and FK enforcement, uniqueness on nullable
generated markers, concurrent redemption and rollback with real isolated MySQL.

### Admin Web boundaries

Use S02 success/error envelopes and correlation headers, strict request schemas
and allowlisted response projections. Mark any secret-bearing response
non-cacheable. Retain required version/idempotency semantics for applicable
management commands, never replay secrets and reject stale credentials before
process or replay. Document final paths, shapes and status/code cases before
any registry change. Use same-origin proxy routing in Admin Web, independent
host-scoped admin cookies and separate scoped CSRF bootstrap and credential
names from Customer Web. Validate concrete origins per environment from
deployment configuration. The proxy admits only corresponding admin paths
and strips any untrusted upstream identity headers; customer transport cannot
bootstrap or accept the admin cookie and CSRF context. The client renders restrictive enrollment/recovery
states from verified session state, clears protected data on expiry or denial
and does not silently replay blocked mutations.

### Concrete API contracts for final review

All business paths below use the `/api/v1` prefix. This contract overlay is submitted for final approval. Deployed OpenAPI still follows the prior baseline. Existing F14 IDs remain
stable. New operations named here need registry IDs assigned in the controlled
contract update; this document reserves no IDs. Return canonical S02 envelopes
with `X-Request-ID`; strict JSON inputs, case-correct opaque decimal ID strings
and exact origin/CSRF checks. `204` is used only for the isolated framework
CSRF bootstrap, without JSON. Define 422 `VALIDATION_ERROR` for typed input
errors, 401 `UNAUTHENTICATED` for invalid credentials/proofs, 403
`FORBIDDEN` or `MFA_REQUIRED` or `CSRF_FAILED` as applicable, 409 for an approved state/idempotency conflict, 429
`RATE_LIMIT_EXCEEDED` with `Retry-After`, and canonical 412/428 on versioned
management commands. Use the approved 404 scope behavior and generic proof
failure messages. Never expose which credential failed.

Shared response fields: `AdminSession` retains its published fields and adds
required `stage` with the four non-transport session stages above, for safe UI
routing. `OwnerSecurityAccess` is a reviewed additive AdminSession projection
of booleans for staff onboarding, staff recovery and scoped staff-security
management computed from current PERM-21 checks. Return false when proof is
insufficient; it grants no client-side authority. These proposed additions apply only to the reviewed bootstrap scope. All code-bearing responses use
`Cache-Control: no-store`. `TOTP` is exactly six ASCII digits as a string;
use RFC 6238 authenticator-compatible 30-second steps and bounded ±1 step
acceptance, enforcing a monotonic accepted step per factor.

| Operation | Request → success data | Effect and authorization |
| --- | --- | --- |
| `GET /sanctum/admin/csrf-cookie` (framework, outside /api/v1) | Empty → 204 | Scoped admin transport and CSRF bootstrap for login, activation and recovery. Exact origin. Separate cookie names from Customer Web. Reuse a valid context without clearing authenticated or restricted recovery state. This path is required because the customer bootstrap must never create/administer the admin context. |
| F14-API-001 `POST /admin/auth/login` | `{username,password}` → 200 AdminSession | Establish named password-authenticated session, rotate session ID and select stage. Generic failure for missing/disabled/pending accounts. |
| F14-API-002 `POST /admin/auth/logout` | Empty → 200 `{revoked:bool}` | Revoke current admin session/proof and CSRF context, including restricted session. |
| F14-API-003 `GET /admin/me` | Empty → 200 AdminSession | Current admin only; never return auth proof, sessions or factor secrets. Restricted stages return bootstrap data only. Admin cookie only, preserve existing 401/403 mapping. |
| F14-API-004 `POST /admin/auth/mfa/challenges` | Empty → 200 `{challenge_id,expires_at,method:"totp"}` | Active factor and a valid admin session; issue for at most 2 minutes capped by session expiry. |
| F14-API-005 `POST /admin/auth/mfa/challenges/{id}/verify` | `{proof:TOTP}` → 200 `{mfa_verified:true}` | Same account, authorization version and session as the challenge. Consume challenge and accepted step together; rotate session on elevation. |
| `POST /admin/auth/mfa/enrollment/start` | Empty → 200 `{provisioning_uri,expires_at}` | Initial or recovery enrollment stage only. Provision the encrypted pending factor. Separate initiation because it changes pending state and returns a secret. Never extend the parent deadline. |
| F14-API-006 `POST /admin/auth/mfa/enrollment` | `{proof:TOTP}` → 200 `{mfa_verified:false,recovery_code,emergency_code:null|string}` | Atomically verify and bind pending factor; issue initial/replacement codes once. False indicates no reusable session MFA proof on this completion. End restricted session and require fresh login. Owner alone receives emergency code. Do not redisplay codes on repeat. If the success response is lost, sign in with the verified new factor and rotate codes through the explicit operation below. |
| F14-API-009 `POST /admin/users` | `{username,display_name}` → 201 `{user:AdminUser,activation_code:null|string,expires_at:null|datetime}` | Current owner PERM-21 and fresh MFA; require Idempotency-Key. Code only on original creation. Return null code/expiry on replay, retaining original status. |
| `POST /admin/users/{id}/activation-code`, `DELETE /admin/users/{id}/activation-code` | POST empty → 200 `{activation_code:null|string,expires_at:null|datetime}`; DELETE empty → 200 `{revoked:bool}` | Owner PERM-21 and fresh MFA; pending staff only; basic staff version precondition and idempotency for POST issuance. POST replaces existing proof atomically; DELETE cancels without disabling the account. Needed to recover lost delivery and revoke compromised codes. |
| `POST /admin/auth/activate` | `{username,activation_code,password}` → 200 `{activated:true}` | Admin transport only. Only sets first password and consumes code atomically; no authenticated session. Required because employee chooses private credential. |
| `POST /admin/users/{id}/recovery-authorizations`, `DELETE /admin/users/{id}/recovery-authorizations/current` | POST `{reason_code}` → 200 `{recovery_code:null|string,expires_at:null|datetime}`; DELETE empty → 200 `{revoked:bool}` | Named owner PERM-21, MFA within five minutes, version precondition; require idempotency for issuance. Expiring at 24 hours, one active authorization, trusted handoff, never redisplay on replay. Needed for owner-authorized staff emergency recovery and explicit revocation. |
| `POST /admin/auth/recovery` | `{username,password,method,code}`, method enum `recovery_code,owner_emergency,staff_recovery` → 200 `{stage:"recovery_enrollment",expires_at}` | Pre-established admin recovery transport and CSRF context. Proof purpose/account verified. Consume proof and revoke old access atomically. Required because recovery grants enrollment only. If response is lost, GET /admin/me on the same cookie discovers the committed restricted state and permits continuation within deadline. |
| `POST /admin/auth/recovery-codes/rotate` | `{current_password}` → 200 `{recovery_code:null|string,emergency_code:null|string}` | Account holder only, valid active factor, MFA within five minutes, Idempotency-Key. Explicit replacement invalidates predecessors atomically; replay returns the committed outcome with both code fields null. Needed when a one-time code display after successful enrollment is lost. This operation is unavailable to restricted sessions. |
| `POST /admin/auth/password/change` | `{current_password,new_password}` → 200 `{changed:true}` | Active account, current password, fresh applicable MFA. No forgotten-password reset. Invalidate old sessions including the calling one. Needed for compromise handling and legitimate rotation. |
| F14-API-007/008, 011, 013 | Keep S02 disable and assignment shapes/headers. Staff list/detail add `activation_pending:bool` to their scoped projection only | Only existing approved PERM-21 security scope. Disable/revoke tests include last-owner guard. Role assignment effects limited to approved mappings; keep F14-API-013 disabled for unresolved grants. No role CRUD. |
| F14-API-014/015 | Keep S02 audit query/projection | Only non-financial identity/audit events and expressly authorized viewers (owner plus approved PERM-20 mappings). No new grant. Broader audit UI and security reviews remain out of scope. |

### The contract, in the form the gate reads

The nine operations this design adds, with the request and the success data stated above
compacted into cells. Nothing here is new: each row is the operation table's own line, and
the index rows that said "see the approved IDENTITY-02 overlay" now carry these strings, so
the overlay is checked instead of cited.

| Operation | Method | Path | Request | Response |
|---|---|---|---|---|
| `F14-API-025` | POST | /admin/auth/mfa/enrollment/start | `{}` | `{provisioning_uri,expires_at}` — 200 |
| `F14-API-026` | POST | /admin/users/{id}/activation-code | `{}` | `{activation_code:null\|string,expires_at:null\|datetime}` — 200 |
| `F14-API-027` | DELETE | /admin/users/{id}/activation-code | `{}` | `{revoked:bool}` — 200 |
| `F14-API-028` | POST | /admin/auth/activate | `{username,activation_code,password}` | `{activated:true}` — 200 |
| `F14-API-029` | POST | /admin/users/{id}/recovery-authorizations | `{reason_code}` | `{recovery_code:null\|string,expires_at:null\|datetime}` — 200 |
| `F14-API-030` | DELETE | /admin/users/{id}/recovery-authorizations/current | `{}` | `{revoked:bool}` — 200 |
| `F14-API-031` | POST | /admin/auth/recovery | `{username,password,method,code}`, method enum `recovery_code,owner_emergency,staff_recovery` | `{stage:recovery_enrollment,expires_at}` — 200 |
| `F14-API-032` | POST | /admin/auth/recovery-codes/rotate | `{current_password}` | `{recovery_code:null\|string,emergency_code:null\|string}` — 200 |
| `F14-API-033` | POST | /admin/auth/password/change | `{current_password,new_password}` | `{changed:true}` — 200 |

In the slice, highly sensitive security operations include staff onboarding,
activation-code issuance/revocation, emergency recovery authorization/revocation,
disablement, grant changes, and password changes on accounts subject to MFA.
Retain strong representation-bound ETags for versioned operations and no
mutation replay after step-up. Set Secure/HttpOnly admin session cookie with
host-only scope and reviewed SameSite policy; use separate admin anti-CSRF
cookie/header, no credentialed wildcard CORS and no raw token in browser storage.
Route security checks must handle shared browsers even when both app cookies are
present. No synthetic fixture or local check is proof of deployed isolation.

### Recovery SOP

1. Before redeeming any proof, obtain and confirm the restricted recovery
   transport cookie and CSRF context. Verify the current password and the
   correct purpose-specific recovery proof. For an employee who lost both proofs, the named owner verifies identity
   over the established channel and authorizes the staff recovery with fresh
   MFA. An undisputed identity check and current MFA are prerequisites.
2. Consume the proof and revoke the old factor, codes and sessions atomically.
   Commit the event without secrets, then notify through the established channel. A notification failure must not roll back revocation or disclose credentials.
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

**Last-proof and lost-response handling.** Before proof redemption, establish
and verify a round-trip of the restricted, HttpOnly recovery-transport cookie
and CSRF context. This cookie carries no auth grant. In one DB transaction
validate the bound attempt and password/proof, consume the proof, revoke the
old factor, codes and sessions, and attach the enrollment-only state and
10-minute absolute deadline to the existing recovery handle. Commit the audit
event with these changes. If the response is lost after commit, the same
pre-established cookie can retrieve the non-secret recovery stage and continue
within the original deadline. It does not redeem the proof again. An interrupted
rotation must never require a new cookie delivered in the redemption response
to resume. Bind the handle server-side to the account and current auth version;
a normal authenticated cookie cannot act as that handle. Enforce single-use on
completion and invalidate the handle. Pending setup can be regenerated inside
the same valid restricted session without extending its deadline.

If the recovery handle is also lost or the deadline passes after consumption
of the last proof, access stays blocked. The SOP requires a prepared replacement
authenticator, stable browser and trusted connection before redemption. Loss of
the sole owner's password always stays blocked, even when recovery codes are
available. Recommend keeping the password in a managed password vault separate
from separately secured offline codes. Never mint a replacement code, reuse
bootstrap or modify the database to bypass the approved policy.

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
  protected access. Verify replacement codes, loss of redemption response with the same cookie, expiry/loss of that cookie, lost confirmation response with fresh sign-in and code rotation, and no bootstrap bypass.
- Server-controlled idle/absolute expiry and non-renewal by polling. Revoke on
  disable, grant/credential change and logout. Stale or in-flight protected
  commands must reauthorize; verify no replay after MFA refresh.
- Positive and negative PERM-21 tests and maker-checker denial for staff.
  Preserve audit attribution without showing credential data.
- Retention with a controlled clock: 180-day, 12-calendar-month and role-record
  lower-bound boundaries; legal hold takes precedence over expiry; hold-store
  failure suspends disposal; financial events remain untouched. Verify
  backup restore re-applies dispositions before data are served. Verify that
  audit readers lack write/delete capability and secrets never appear in
  failure logs, middleware dumps, idempotency rows or audit metadata.
- Password tests include 14/15/128/129 character boundaries, Unicode and
  spaces without truncation, local blocklist rejection, required current
  password/MFA, and revocation of all old sessions. Cover forgotten owner
  password even with valid recovery proof. Verify audit rollback and a
  stable bootstrap marker after restart.
- Run local contract validation, Laravel isolated MySQL and feature suites,
  Admin Web unit/type/lint checks and automated isolated session acceptance
  consistent with the project test policy. Evidence from synthetic fixtures
  is distinct from deployment and actual recovery acceptance. GitHub Actions
  remain manual and are not needed for this design update.

## Implementation handoff

[Single English implementation prompt](IDENTITY-02_IMPLEMENTATION_PROMPT.md).

### Independent-review compatibility corrections

AdminSession adds an opaque, non-authenticating session context marker and
server-derived expiry timestamps. They support same-session polling and
client-side disposal. Only the server determines access and timestamps cannot
renew the underlying clocks. The staff-detail projection exposes non-secret
booleans for a currently usable activation code and staff recovery authorization,
so the owner can verify cancellation through an authorized read.

An issuance replay returns only the redacted original receipt and its issuance
ETag. It does not attach a later aggregate ETag to the historical receipt.
A replay that returns an entity instead projects current authorized state
and derives the ETag from that same aggregate view. The original successful
status and logical outcome are retained. The client keeps safe intent and
precondition in memory until an explicit resolution, and never redraws codes
from an outcome-resolution request. The original request inputs and version
precondition are sent only after explicit owner action with
`X-Idempotency-Recovery: 1`. The authorized lookup returns the recorded
redacted receipt or 404 if absent, and cannot initiate an effect. Code
replacement or rotation remains explicit.

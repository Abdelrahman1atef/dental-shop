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

## Session lifetime, MFA freshness and revocation — PROPOSED

- Admin sessions: 15 minutes of inactivity, with an absolute 8-hour lifetime
  from sign-in. Background polling does not renew inactivity. Either expiry
  requires a fresh sign-in.
- MFA proof: 15 minutes from successful TOTP verification, bound to the
  current admin session and authorization version. Activity does not extend
  proof. If the session remains valid, require fresh TOTP for affected
  protected access. Do not automatically replay the blocked command.
- Restricted enrollment and recovery sessions: 10-minute absolute lifetime
  with no protected access.
- Logout revokes the current admin session, MFA proof and CSRF context.
  Disablement, grant changes, password changes and factor changes or recovery
  invalidate existing admin sessions and proof through a server-side
  authorization version check. Protected requests and replays check current
  state. Sensitive mutations recheck under the approved locking boundary.
  Customer sessions are isolated. Admin Web hides and clears affected protected
  data when proof expires or invalidation is detected, and revalidates on
  focus/reconnect and protected entry.

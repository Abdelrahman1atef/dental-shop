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

If both the phone and recovery code are unavailable, access remains blocked
pending approval and implementation of the emergency policy below.

## Emergency recovery for loss of both proofs — PROPOSED

- Staff: The named owner with current MFA verifies the employee in person or
  through a pre-established trusted contact and records a reason. Propose an
  account-specific, expiring authorization for one replacement enrollment.
  The employee must also prove the account password. Revoke the old factor,
  sessions and recovery code. Preserve the same named account, audit history
  and approved grants. An emergency reset capability requires explicit design
  approval under DEP-018; PERM-21 alone does not authorize it.
- Sole owner: After successful MFA setup, issue a separate high-entropy
  single-use emergency code for offline custody away from both the phone and
  ordinary recovery code. Reuse the restricted recovery flow with the existing
  owner password and this code. Store its hash, consume it atomically and revoke
  the old factor, sessions and ordinary recovery code. Reissue emergency and
  ordinary recovery codes after verified replacement and fresh sign-in. Keep
  access blocked if the emergency proof or password is unavailable. No CLI,
  operator or database override is part of this proposal.

Both paths limit access to factor enrollment until the replacement is verified
and the user signs in again. Audit the actor, account, reason and outcome without
secrets; define a notification procedure using a trusted channel without
sending credentials. These paths do not restore a forgotten password.

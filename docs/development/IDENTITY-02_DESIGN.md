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
Enrollment, recovery and session decisions remain open. No runtime capability
or implementation evidence is authorized by this record.

## Enrollment and lost-phone recovery — PROPOSED

First-time enrollment uses a restricted session after password verification,
activates the pending factor only after successful TOTP confirmation, and
displays a one-time recovery code for secure offline storage. A previously
enrolled account cannot initiate replacement with a password alone.

Proposed lost-phone flow: verify the current password and an unused recovery
code held by the user. Store the code as a hash and consume it atomically.
Invalidate the lost factor and previous sessions, record the event without
secrets, and allow only enrollment of the replacement factor. Restore protected
access after proving TOTP from the new factor and signing in again. Issue a new
recovery code after successful enrollment. If both the factor and recovery
code are unavailable, keep access blocked pending a separately approved recovery
procedure. The Artisan bootstrap command cannot recover access.

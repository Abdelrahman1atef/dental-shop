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

## MFA factor — PROPOSED

Consider RFC 6238 TOTP through a compatible authenticator app for the pilot.
This selection is pending owner approval. Enrollment, recovery and session
policy remain separate decisions under [DEP-018](../delivery/dependencies.md#dep-018).

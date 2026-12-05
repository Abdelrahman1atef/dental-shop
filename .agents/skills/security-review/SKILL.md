---
name: security-review
description: "Auth/permissions/privacy or release."
---

# Security Review

Trigger: Auth/permissions/privacy or release. Required reading: global/02-security-and-permissions.

Steps: Enumerate affected routes/grants/ownership and projections; test foreign resource, revocation/replay, MFA/CSRF, uploads, redacted logs; record findings.

Deliverable: Block high/critical issues; no role expansion or owner bypass.

## Inputs

Use the affected requirement IDs, source contracts, current diff and gate evidence.

## Validation

- Verify the expected deliverable against its required reading.
- Record executed checks and remaining gates.

## Prohibited practices

Apply global/06-forbidden-practices and any stricter scoped rules.

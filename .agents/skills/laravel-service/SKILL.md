---
name: laravel-service
description: "Non-trivial business command."
---

# Laravel Service

Trigger: Non-trivial business command. Required reading: laravel/01-business-services.

Steps: Locate aggregate/lock group; current-state guards, approval hash, idempotency; short atomic writes with audit; external I/O after commit; test rollback and race.

Deliverable: Service and state/lock tests; no HTTP globals or blind provider retry.

## Inputs

Use the affected requirement IDs, source contracts, current diff and gate evidence.

## Validation

- Verify the expected deliverable against its required reading.
- Record executed checks and remaining gates.

## Prohibited practices

Apply global/06-forbidden-practices and any stricter scoped rules.

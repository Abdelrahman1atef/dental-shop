---
name: finance-safety
description: "Payment/refund/settlement/financial report."
---

# Finance Safety

Trigger: Payment/refund/settlement/financial report. Required reading: laravel/01-business-services.

Steps: Map canonical liability and sources; verify MFA/approval; exact decimal and net caps; immutable entries, verified provider evidence; test duplicate/unknown/variance.

Deliverable: No duplicate or unsupported posting, no fake zero; DG-05/07 gates respected.

## Inputs

Use the affected requirement IDs, source contracts, current diff and gate evidence.

## Validation

- Verify the expected deliverable against its required reading.
- Record executed checks and remaining gates.

## Prohibited practices

Apply global/06-forbidden-practices and any stricter scoped rules.

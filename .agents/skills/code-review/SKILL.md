---
name: code-review
description: "Review the commit and diff."
---

# Code Review

Trigger: Review the commit and diff. Required reading: global/07-definition-of-done.

Steps: Inspect actual diff, scope, contract, permissions, locks, financial/stock invariants, UI states and tests; classify findings; block unresolved high/critical.

Deliverable: File/line evidence and suggested fix; no automatic approval of own code.

## Inputs

Use the affected requirement IDs, source contracts, current diff and gate evidence.

## Validation

- Verify the expected deliverable against its required reading.
- Record executed checks and remaining gates.

## Prohibited practices

Apply global/06-forbidden-practices and any stricter scoped rules.

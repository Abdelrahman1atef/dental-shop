---
name: feature-implementation
description: "Approved vertical slice."
---

# Feature Implementation

Trigger: Approved vertical slice. Required reading: global/01-agent-workflow.

Steps: Verify authority, plan DB/API/BE/Web/test changes; implement only unaffected scope; run regression and review diff; update traceability.

Deliverable: review-ready slice with the exact commit SHA; actual evidence, remaining gates; no full DONE if blocked.

## Inputs

Use the affected requirement IDs, source contracts, current diff and gate evidence.

## Validation

- Verify the expected deliverable against its required reading.
- Record executed checks and remaining gates.

## Prohibited practices

Apply global/06-forbidden-practices and any stricter scoped rules.

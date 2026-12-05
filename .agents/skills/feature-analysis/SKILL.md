---
name: feature-analysis
description: "New or changed feature."
---

# Feature Analysis

Trigger: New or changed feature. Required reading: global/09-real-business-scenarios.

Steps: Extract FR/BR and source TC; map operation IDs, DB roots, service and web owner; inspect normal/negative scenarios; classify each unresolved decision.

Deliverable: Trace matrix and smallest feasible vertical slice; no gate closure without evidence.

## Inputs

Use the affected requirement IDs, source contracts, current diff and gate evidence.

## Validation

- Verify the expected deliverable against its required reading.
- Record executed checks and remaining gates.

## Prohibited practices

Apply global/06-forbidden-practices and any stricter scoped rules.

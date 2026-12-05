---
name: react-api-integration
description: "Call approved API."
---

# React Api Integration

Trigger: Call approved API. Required reading: react/02-state-networking.

Steps: Locate operation ID; create typed service/DTO parser and scope keys; preserve headers; handle errors/empty/pending; invalidate relevant cache; verify fixture.

Deliverable: Exact contract and client tests; no raw Axios in component, new endpoint or persisted secrets.

## Inputs

Use the affected requirement IDs, source contracts, current diff and gate evidence.

## Validation

- Verify the expected deliverable against its required reading.
- Record executed checks and remaining gates.

## Prohibited practices

Apply global/06-forbidden-practices and any stricter scoped rules.

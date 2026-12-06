---
name: release-review
description: "Release candidate."
---

# Release Review

Trigger: Release candidate. Required reading: global/07-definition-of-done.

Steps: Check gate register, independent review, local evidence and the CI disposition for the exact commit under the active Git workflow, pinned build, migration/backup/restore, staging smoke/E2E, approved provider and security evidence; plan rollback/forward fix.

Deliverable: Explicit authorized release decision; no launch if gates or tests missing.

## Inputs

Use the affected requirement IDs, source contracts, current diff and gate evidence.

## Validation

- Verify the expected deliverable against its required reading.
- Record executed checks and remaining gates.

## Prohibited practices

Apply global/06-forbidden-practices and any stricter scoped rules.

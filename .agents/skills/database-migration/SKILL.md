---
name: database-migration
description: "Schema change."
---

# Database Migration

Trigger: Schema change. Required reading: database/00-physical-schema.

Steps: Compare effective S01 and delta; inspect data, FKs/indexes and null/type changes; plan safe ordering, reversible app compatibility; test fresh and upgrade real MySQL.

Deliverable: Migration and constraints evidence; no destructive history or unapproved schema.

## Inputs

Use the affected requirement IDs, source contracts, current diff and gate evidence.

## Validation

- Verify the expected deliverable against its required reading.
- Record executed checks and remaining gates.

## Prohibited practices

Apply global/06-forbidden-practices and any stricter scoped rules.

---
name: inventory-safety
description: "Stock/receipt/QC/reserve/pick."
---

# Inventory Safety

Trigger: Stock/receipt/QC/reserve/pick. Required reading: database/00-physical-schema.

Steps: Check SKU/lot eligibility, physical buckets, reserve subset and FEFO; lock numeric IDs; append movement, verify independent checker and evidence; race two connections.

Deliverable: No oversell/QC bypass/false lot; prove rollback and protected exception.

## Inputs

Use the affected requirement IDs, source contracts, current diff and gate evidence.

## Validation

- Verify the expected deliverable against its required reading.
- Record executed checks and remaining gates.

## Prohibited practices

Apply global/06-forbidden-practices and any stricter scoped rules.

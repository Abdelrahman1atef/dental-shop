# Owner authorization — bounded synthetic F06 Stage 2

**Date:** 2026-12-10 (Africa/Cairo)
**Reviewed design commit:** `92d574a028b6426449d8c966d245e5b0e841b68d`

## Owner statement

> I approve the bounded Stage 2 Receiving & QC design at reviewed commit `92d574a028b6426449d8c966d245e5b0e841b68d`, subject to the mandatory technical corrections and scope restrictions stated in my authorization.

This records authorization for the bounded synthetic implementation described in [F06 Stage 2 prerequisites](../../development/F06_STAGE_02_PREREQUISITES_PROPOSED.md), after applying the six mandatory corrections there. The independent design review at the reviewed commit is recorded as the design basis; implementation review remains pending.

## Authorized implementation

- F06-API-001/002 inventory lot reads; F06-API-004/005 receipt reads; F06-API-023 nonfinancial committed PO lookup.
- F06-API-006 partial/full physical receipt and quarantine intake.
- F06-API-007 authorized QC rejection, quantity block and systemic consignment protection.
- F06-API-008 authorized source-linked protective lot hold.
- Required typed F14 evidence extensions, canonical inventory tables, immutable movements, QC records, hold history and balance projections.
- Corresponding Super Admin receiving, QC and lot-management interfaces.
- Complete applicable F06-DES-01..08 acceptance evidence and controlled contract, registry, OpenAPI, traceability and development-record updates.

## Mandatory corrections

1. Preserve opaque SKU public IDs in all API projections and filters; numeric SKU IDs remain database-only.
2. Use an exact compatible unique referenced key and constrained block-action discriminator for the `lot_active_holds` composite FK; verify ordered columns, matching types, indexes and enforced MySQL constraints.
3. Preserve all six accepted F14 evidence permission mappings. `po_commitment` requires PERM-06 **or** PERM-07 within the same active role.
4. Preserve canonical Receipt fields including `source_document_id`; authorized evidence identifiers do not grant private metadata or content access.
5. Preserve F14-035 actor/session/expiry semantics; expired handles are unreadable.
6. Reconcile affected DTOs, version rules, permission matrices and acceptance statements without adding business policy.

## Explicit exclusions and gates

F06-003, F06-009, live QC release, reinspection, unauthorized evidence access and unapproved permission branches remain fail-closed. Synthetic release behavior is limited to approved isolated policy fixtures. Do not implement F03 reservations, F06-010..022, F07-005/018/019, F09 returns, costing, alerts or later stages. Preserve all six controlled delta IDs.

No unrelated application changes, owner database use, browser testing, CI, deployment or untracked storage changes are authorized. Do not change Flutter source, dependencies, rules or configuration.

## Delivery boundary

Commit and push directly to `main` after local checks. Report exact local results, limitations and commit SHA. Stop at `READY_FOR_REVIEW` for independent implementation review. Stage 3 is not authorized by this decision.

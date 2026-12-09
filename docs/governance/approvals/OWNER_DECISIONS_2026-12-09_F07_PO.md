# Owner decision — F07 Purchase Orders & Approvals controlled delta v2

**Decision ID:** DR-F07-PO-001

**Date:** 2026-12-09 (Africa/Cairo)

**Approved baseline:** `aaa2830f3a7071f1faa1f5e7baca85369d2d777d`
**Status:** Approved for bounded synthetic implementation only

## Owner statement

> I explicitly approve the corrected F07 PO controlled delta v2 at main SHA aaa2830f3a7071f1faa1f5e7baca85369d2d777d, including all controlled deltas and source-conformance corrections specified in the attached implementation prompt, for bounded synthetic implementation only.
>
> Record my approval and proceed with implementation without further confirmation. Preserve all operational gates, dependencies, and scope exclusions. Stop at READY_FOR_REVIEW after local verification.

## Accepted scope

This decision accepts only the corrected v2 package in [F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md](../../development/F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md):

- Canonical S01 `approvals`, `purchase_orders`, and `purchase_order_lines`; immutable `purchase_order_revisions`; monotonic `owner_authored`; typed immutable `purchase_order_line_evidence_history`; nullable approval evidence and PO commitment evidence fields.
- F07-API-010..017 with their exact S02 DTOs, flags, ETags, idempotency, status guards, and type-specific same-role capability/source-permission/current-MFA checks.
- PO-only overlays on existing F14-016/017, and the three additional PO evidence types on existing F14-034/035/036; no general approval browsing or generic attachment operation.
- Version-2 immutable approval content, line evidence history through replacement/rejection/resubmission, off-platform commitment recording only, and the approved lock graph.
- Synthetic Admin Web journeys only where exact capabilities are projected. No production role assignments or permission seeds.

## Limits and open gates

DEP-004/014/017/033 and all operational gates remain OPEN. Owner-authored PO approval remains denied until DEP-014 supplies an accepted independent-review path. Quote-only PO submission remains denied until source-approved unit equivalence exists. No F07-005, real supplier data, external supplier communication/commitment, operational retention or deletion, F06, F07-018/019, production grants, deployment, CI, or later stage is authorized. CAT-B02 remains NOT RUN; F02-API-015/022/023 remain policy-blocked. This is not F07 DONE or operational acceptance.

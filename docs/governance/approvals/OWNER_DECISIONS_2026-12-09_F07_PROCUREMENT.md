# Owner decision — bounded synthetic procurement evidence and quotations

**Decision ID:** DR-F07-PROC-001
**Date:** 2026-12-09 (Africa/Cairo)
**Reviewed baseline:** `b6fa79b8ee2443521bc4538762309f30123950c1`
**Status:** Approved for bounded synthetic implementation only

## Owner statement

> I explicitly approve the corrected D-F14-PROC-01, D-F14-PROC-02, and D-F07-03 for bounded synthetic implementation only.
>
> DEP-017, DEP-033, and all operational gates remain open. Production grants, operational retention/deletion, F07-005, and subsequent PO stages remain excluded.
>
> Record this approval, implement, test locally, commit to main, and stop for independent review.

## Approved scope

This decision accepts the corrected, finite technical deltas D-F14-PROC-01, D-F14-PROC-02, and D-F07-03 for synthetic implementation against the existing approved source contracts:

- F14-API-034 `POST /admin/procurement-evidence/staging` (class F, I).
- F14-API-035 `GET /admin/procurement-evidence/staging/{opaque_handle}` (class F).
- F14-API-036 `GET /admin/procurement-evidence/{evidence_id}/content` (class F).
- F07-API-006..009 quote list, detail, append-only create, and comparison projection. F07-009 alone receives the accepted additive `comparison_status` and nullable `comparison_reason` fields; until DEP-033 criteria are approved, rows report `unknown / criteria_unapproved`.
- Exact synthetic operation capabilities combined with PERM-05, current session/grant checks, and applicable finance MFA. No production grant assignment or grant seed is authorized.
- Canonical `distributor_quotes` plus the narrowly scoped `procurement_evidence_staging` association, private synthetic files, typed initial evidence binding, and no physical expiry deletion or cleanup worker.

The accepted package preserves the F07-008 request DTO and F14 catalog-only authority (F14-API-022/023/024). F07-005 remains absent/default-deny. Quote recording does not approve or change distributor status. Evidence types are limited to distributor terms, quote terms, and quote quality. No supplier identity, live file, external provider, real supplier data, or external commitment is approved.

## Explicit exclusions

DEP-017, DEP-033 and all operational gates remain OPEN. This decision does not approve production grants, operational retention/deletion, physical cleanup, PO submission/approval/commitment, F07-005, F07-010..019, F06, later stages, automatic supplier ranking/selection, or launch readiness. The approval is not F07 DONE and does not replace independent review of implementation evidence.

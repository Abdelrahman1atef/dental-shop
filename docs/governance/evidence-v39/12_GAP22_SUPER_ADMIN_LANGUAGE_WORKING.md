# 12 — GAP-22 Q1 / Super Admin Language — APPROVED (Option C)

| Field | Value |
|---|---|
| Document ID / version | `GAP22-ADMIN-LANGUAGE-2026-11-22.02` |
| Date | 2026-11-22 |
| Status | `ACTIVE / OWNER APPROVED (Q1/C)` for the **business language policy only** |
| Owner evidence | User explicit message: «GAP-22 Q1: أختار C — واجهة Super Admin بالعربي والإنجليزي من أول إصدار، مع إمكانية التبديل بين اللغتين.» |
| Change summary | Replaced unanswered A/B/C/D choice in v01 with owner-approved C; preserved all prior business rules and legal/launch dependencies |
| Next action | Draft Super Admin localization FR/UAT and evidence checklist; one separate unanswered customer-catalogue visibility candidate GAP23-Q1 |

## Approved business rule — Q1/C

- Super Admin provides **Arabic and English** UI languages **from the first Pilot release**. Admin users can **switch between Arabic and English**.
- GAP18 already approved AR+EN customer Web + Mobile. Together these decisions cover the **three existing apps** only (Web/Mobile/Super Admin); no supplier dashboard or 3P feature is added.
- Owner has **not** approved a specific i18n framework, translation vendor, auto-translated medical labels, retention setting, localization SLA, or extra languages.

## Derived, testable functional requirements (implementation work, not added owner policy)

1. Present administrative navigation, relevant labels, buttons, error/success messages, and key workflow screens in the selected AR/EN language.
2. Apply RTL where appropriate for Arabic and LTR for English; keep numeric units, currencies, stock quantities, prices, medical/manufacturer/product IDs, and permissions correct in both languages.
3. Enable language switching without losing a current procurement, QC, inventory, order, return, or finance operation or changing entered business values. Exact persistence/switching UX is a design detail to evaluate.
4. Validate administrative flows in both languages: create/approve purchase order; receiving/QC and lot/expiry; stock controls; fulfillment and returns; financial approval and reconciliation; role-sensitive actions; audit trail legibility.
5. Product/legal content and safety/warnings translated only with appropriate domain review; do not silently revise manufacturer labels or regulatory meaning.

## Closure and owner controls

| Dimension | State | Evidence needed |
|---|---|---|
| Decision | `APPROVED` | Explicit owner option C and decision register `01` |
| Implementation | `NOT_STARTED*` (no documented build evidence) | UI samples, translation catalogue, AR/EN RTL/LTR UAT, defect closure and sign-off |
| Launch | `CONDITIONAL` for this feature | Verified admin use and training in both languages; all other legal/operational gates still enforced |

**Do not re-ask Q1** unless the owner explicitly requests scope revision.

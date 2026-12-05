# 23 — GAP-33 / Low-stock and replenishment alerts — OWNER APPROVED

| Control | Value |
|---|---|
| Version / date | `GAP33-LOW-STOCK-ALERT-SCOPE-2026-11-22.02` / 2026-11-22 |
| Status | `APPROVED / C` for Pilot feature scope; threshold/trigger `DEFERRED`; implementation unverified |
| Change summary | Owner selected C: visible warning plus proactive alerts in Super Admin for low available inventory, no auto PO |
| Next action | Prepare approved-threshold evidence per SKU after SKU/purchasing study and traceable FR/UAT; ask no repeat of GAP33 scope |

## Exact owner approval

«GAP-33 Q1: أختار C — إضافة علامات تحذير مرئية وتنبيهات استباقية داخل Super Admin عند انخفاض المخزون، مع بقاء حدود التنبيه وتوقيته للدراسة، ودون إنشاء أوامر شراء تلقائيًا. سجّل الاختيار حسب حالته، وحدّث سجل القرارات والبنود المفتوحة ومصفوفة GAP والإصدارات والأرشيف ونقطة الاستئناف، ثم انتقل لسؤال أعمال واحد جديد فقط إذا كان غير محسوم وغير مكرر، دون افتراض قرارات إضافية.»

## Confirmed business scope

- Show visible low-available-stock warnings in Super Admin inventory screens.
- Proactively alert authorized operational employees **inside Super Admin** to review replenishment need.
- Human review and explicitly owner-approved procurement remain in force; **do not automatically create/approve/publish purchase orders**, purchase stock or change inventory.
- Distinct from `GAP-29` on lot/expiry approaching expiration and `GAP-14` on real Available/Reserved/Quarantine, FEFO, stock counts and reservation; do not collapse alert logic into expiry.
- Proposal `ADM-SS13` in BA `PROPOSED` P1/P2 is promoted **only as to this selected low-stock alert feature**; does not approve the entire proposal.

## Deferred decisions and implementation tasks

- **DEFERRED / evidence to unlock:** exact trigger quantity and reorder point per SKU, how to use sales/lead time and availability, trigger timing and repeat/frequency, notification routing and permission model as relevant. Research with actual products, costs, sales and suppliers; no generic number should be treated as approved.
- **IMPLEMENTATION TASK / candidate acceptance criteria, not yet verified:** populate test fixtures for above/below threshold with available vs reserved inventory, render correct AR/EN warning, surface separate proactive in-app alert to appropriately authorized user, keep audit log, avoid duplicates, never create an automatic purchase order, maintain FEFO and expiry logic. Complete UAT before launch.
- **Implementation:** `NOT_STARTED*` indicates no verified source evidence. **Launch:** `CONDITIONAL` on actual rules and tests; existing core `BLOCKING` gates remain.
- **Roles:** Owner/PO decision and PO approval; Inventory/Purchasing evidence; Tech/UX/QA implementation and UAT; Finance review of procurement-related assumptions.

**Do not re-ask GAP33 scope.** Latest decision register `.35` overrides historical `UNANSWERED` state in archives.

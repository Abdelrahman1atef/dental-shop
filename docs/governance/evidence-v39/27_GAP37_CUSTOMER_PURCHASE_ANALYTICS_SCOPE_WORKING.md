# 27 — GAP-37 / Customer personal purchase analytics — OWNER APPROVED A / OUT OF PILOT

| Control | Value |
|---|---|
| Date / version | `2026-11-22 / GAP37-CUSTOMER-PURCHASE-ANALYTICS.02` |
| Decision baseline | `PILOT-DECISIONS-2026-11-22.39` |
| Status | `ACTIVE / APPROVED A — OUT OF INITIAL PILOT` |
| Change summary | Owner excluded a separate personal purchase analytics/dashboard from Customer Web first Pilot; retained approved order history and Reorder |
| Next action | Mark statistical part of `WEB-SS09` out of Pilot, preserve order history and Reorder tests; no new owner question |

## Source and previous approvals

- `Reference/Dental_Marketplace_Single_Seller_Pilot_BA_Proposed.zip` → `tables/requirements.csv` → `WEB-SS09`, `P2 / P3 لاحق`: proposes «إحصاءات مشتريات العميل والفروع». **PROPOSED**, not owner-approved Pilot P0.
- Buyer account required to purchase under GAP21. Normal order history/status from current approved customer workflow, Reorder explicitly approved by GAP26/B. Saved addresses and multi-branch account management explicitly excluded by GAP30/A. Admin SKU/category profit analytics in GAP32 and delivery-region analytics in GAP31 do not imply a customer personal analytics dashboard.

## GAP37 Q1 — explicit owner answer A (2026-11-22)

> GAP-37 Q1: أختار A — الاكتفاء بسجل الطلبات وخاصية إعادة الطلب المعتمدين خلال الـPilot، واستبعاد لوحة إحصاءات مشتريات العميل الشخصية من الإصدار الأول. سجّل القرار أو التأجيل حسب حالته، وحدّث سجل القرارات والبنود المفتوحة ومصفوفة GAP ونقطة الاستئناف والإصدارات والأرشيف، ثم انتقل إلى سؤال أعمال جديد واحد فقط إذا كان غير محسوم وغير مكرر، دون افتراض قرارات إضافية.

**Approved business rule:** Customer Web Pilot does **not** include a separate personal purchasing statistics/aggregate spend analytics dashboard. The client may view their order history and use approved Reorder, with normal privacy/access restrictions; nothing in this decision removes these existing workflows. The decision applies to the scoped **Customer Web feature**; no Mobile analytics approval is inferred.

**Not approved:** customer purchase summary totals, visualizations, periods, spend metrics, per-branch insights, post-Pilot release date, permissions for assistants, additional apps, automatic reordering/payment or new data-retention rules.

## Decision/implementation/launch

| Dimension | Status and closure criterion |
|---|---|
| Decision | `APPROVED / A` — first Pilot scope exclusion is closed, not `UNANSWERED` or evidence-dependent `DEFERRED` |
| Implementation | No separate statistics feature to implement in Pilot. Tests of **existing** order history and Reorder must still be performed and documented; no evidence of implementation supplied |
| Launch | `NON_BLOCKING` for the excluded analytics feature; preexisting approved customer flow tests and core regulatory/commercial gates remain as before |
| Owner/roles | Owner/PO authorized exclusion; BA/Product update backlog and matrix; Tech/UX/QA verify excluded scope and retained flows |
| Next action | Reconcile current approved/deferred rules with proposed P0 requirements and manual process variants; surface only real missing answerable business decisions |

**Precedence:** Historical GAP37 candidate `UNANSWERED` text is retained byte-for-byte under `Archive/`, but has been superseded by the Owner's explicit A. No `GAP38` is created without identified scope evidence.

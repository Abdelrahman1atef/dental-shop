# F06 Stage 4 — landed cost capture (prerequisite design)

## 1. Scope and authority

The owner's mandate is to complete the remaining sequences, not only Stage 3. Stage 4 is the landed-cost and alerts stage. This document covers the landed-cost half only; alerts are excluded because they need the owner's consent and privacy choices first (section 9).

Two recorded gates bound this stage:

- **DEP-013 landed-cost allocation and tax** is PRE-BUILD DECISION REQUIRED and conditional. It blocks the governed allocation formula, the tax treatment and financial posting. It explicitly permits: capturing the source document, drafting an `UNKNOWN` cost, testing deny behaviour and unposted evidence, with no derived landed cost, no finance posting, no margin and no price effect.
- **DG-05** is the calculation gate for landed cost, margin and cost-dependent calculations.

So this stage splits cleanly. Everything in sections 3 to 8 is buildable now without a new decision, because none of it derives, posts or prices anything. Section 9 is the owner's decision, and the build stops at it.

## 2. What exists to build on

- `F07-API-018 GET /admin/landed-costs` and `F07-API-019 POST /admin/landed-costs` are in the S02 contract (docs/02_API_Design_and_Rules_APPROVED.md lines 409-410) with the `LandedCost` DTO already defined in the integrated design.
- `document_evidence`, `goods_receipts`, `receipt_lines`, `idempotency_records`, `audit_events` and `approvals` exist from F07 Stage 1 and F06 Stage 2.
- The typed-evidence pattern (`F14-API-034/035/036` plus a type list per operation) already binds evidence to a subject with a parent scope. The staging type list is a closed CHECK (`distributor_terms`, `quote_terms`, `quote_quality`, `po_line_source`, `po_owner_decision`, `po_commitment`), extended by the same ALTER pattern used in `2026_12_09_000002_extend_procurement_evidence_for_po.php`.

## 3. Schema (proposed)

```
landed_cost_allocations
  id BIGINT UNSIGNED PK
  created_at, updated_at DATETIME(6)
  receipt_line_id BIGINT UNSIGNED NOT NULL      FK receipt_lines RESTRICT
  original_allocation_id BIGINT UNSIGNED NULL   FK landed_cost_allocations RESTRICT
  cost_type VARCHAR(40) NOT NULL                CHECK in ('freight','customs','handling','insurance','other')
  amount DECIMAL(18,6) NOT NULL                 CHECK amount <> 0
  currency CHAR(3) NOT NULL                     CHECK currency = 'EGP'
  allocation_basis VARCHAR(120) NOT NULL        CHECK allocation_basis <> ''
  cost_status VARCHAR(20) NOT NULL              CHECK in ('unknown','documented')
  evidence_id BIGINT UNSIGNED NOT NULL          FK document_evidence RESTRICT
  created_by BIGINT UNSIGNED NOT NULL           FK admin_users RESTRICT
  operation_key VARCHAR(120) NOT NULL UNIQUE
  UNIQUE KEY landed_cost_original_unique (original_allocation_id)
  KEY landed_cost_line_status (receipt_line_id, cost_status, id)
```

Rules:

- One correction per original: `UNIQUE(original_allocation_id)` makes a second correction of the same row impossible at the database, not in the service.
- `cost_status` is the whole point of the DEP-013 boundary. `documented` means the amount is transcribed from a document the evidence row points at. `unknown` means the document exists but the amount is not yet approved as a landed cost; the row carries no derived figure and is never summed into anything.
- No column can hold a computed allocation. A later approved formula adds its own table; this one only records what a human transcribed and the document behind it.
- `amount <> 0` matches the integrated design's "never create a null or zero row".

## 4. Evidence type

A landed-cost row must point at a document, so the staging type list needs one new value: `landed_cost_document`. It is added exactly the way `po_commitment` was, by an ALTER that rewrites the staging CHECK, with the parent-scope rule that the evidence must have been staged by the same actor and session and bound to the same receipt. Without this the operation would accept any procurement evidence as a cost document.

## 5. Operations

| Operation | Contract | Grants |
| --- | --- | --- |
| F07-API-018 | `GET /admin/landed-costs`, filters `{receipt_line_id?, sort_by?}`, `L(LandedCost)` 200 | proposed `PERM-F07-LANDED-COST-READ` plus the operation capability in the same active role and current finance MFA |
| F07-API-019 | `POST /admin/landed-costs`, body `{receipt_line_id, cost_type, amount, allocation_basis, evidence_id, original_allocation_id?}`, `LandedCost` 201, replay 200 | proposed `PERM-F07-LANDED-COST-WRITE` plus the operation capability in the same active role and current finance MFA; evidence parent must be the same receipt |


Why a new permission rather than an existing one: the permission register has no row that covers landed cost. `PERM-05` is "Prepare distributor quote comparison" with Finance denied, and `PERM-06`/`PERM-07` are PO drafting and approval. Reusing any of them would grant landed-cost capture to a role the register never intended, so this package proposes two narrow permissions, the same way the Stage 3 package proposed `PERM-F06-COUNT-READ`. They are proposals: no grant seed, role assignment or route activation follows from this document.

Deny paths:

- Any request that would derive an amount from a formula, post to finance, or feed a margin or price returns `409 POLICY_NOT_APPROVED`. There is no such request in this slice, so the test is that the operation refuses a `derived: true` style field as `422` and that no route exists for allocation runs.
- Evidence of the wrong type or the wrong parent receipt is `422` with no row.
- A correction whose `original_allocation_id` belongs to another receipt line is `422`.

## 6. Projection

`LandedCost{id, receipt_line_id, cost_type, amount, currency, allocation_basis, cost_status, evidence_id, original_allocation_id?, created_at}`.

Per D-F07-04, a receipt line with no landed cost at all projects `cost_status: unknown` and `amount: null` in the receipt-line cost summary rather than a zero. The list operation only returns rows that exist.

## 7. Admin Web

A landed-cost section inside the existing procurement workspace, gated on the finance operations the session carries: list by receipt line, capture a row with its evidence, and show the unknown state as "cost not yet documented" rather than as zero. No allocation control, no posting control, no margin or price display.

## 8. Test plan

- Unit: the `LandedCost` projection, the cost-status rules, the correction-link rule.
- MySQL integration: capture with evidence, idempotent replay, wrong-parent evidence, wrong-type evidence, correction of an original, a second correction refused by the unique key, a zero amount refused by the CHECK, a foreign-currency amount refused, and the projection of an unknown-cost receipt line.
- Smoke: one pass capture then read then correct, asserting the persisted rows.
- Admin Web: the section hidden without the grant, the capture call shape, the unknown state rendered honestly.

## 9. What needs the owner, and is not built

One grouped question, asked once:

1. The allocation basis and formula: by quantity, by value, by weight, or manual transcription only. Which cost types exist.
2. Tax: whether tax is part of landed cost, and how it is recorded.
3. Currency and precision: is EGP with six decimals the only currency, or is a conversion rate captured.
4. Who may post an allocation, and whether the owner approves each one.
5. Whether margin or price may ever consume landed cost, and under which gate.

Alerts are a separate question and need the consent and privacy decisions before any channel, recipient or data field is chosen. Nothing about notifications is designed here.

## 10. Explicitly excluded

F08, F09, F10, costing formulas, finance posting, margin, price, returns, reservations, and every operational gate. DEP-014 and DEP-013 remain open and this slice closes neither.

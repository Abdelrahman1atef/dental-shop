# F06 Stage 4 — landed cost capture (prerequisite design)

## 1. Scope and authority

The owner's mandate is to complete the remaining sequences, not only Stage 3. Stage 4 is the landed-cost and alerts stage. This document covers the landed-cost half only; alerts are excluded because they need the owner's consent and privacy choices first (section 9).

Two recorded gates bound this stage:

- **DEP-013 landed-cost allocation and tax.** The register row reads PRE-BUILD DECISION REQUIRED, so at a glance it looks blocking. Its own text is narrower, and this stage is built inside the narrow reading. `docs/development/F07_F06_INTEGRATED_DESIGN_PROPOSED.md` line 247: *"PRE-BUILD DECISION REQUIRED; CONDITIONAL; blocks only governed allocation/tax formulas and financial posting. Permitted: Capture source document and draft `UNKNOWN`; test deny behavior and unposted evidence. No derived landed cost, finance posting, margin or price effect."*
- **DG-05** is the calculation gate for landed cost, margin and cost-dependent calculations.

So the split is: capture of a document-backed cost is permitted now; every derived figure, every tax treatment, every posting, and any margin or price effect is the owner's decision and is not built (section 9).

## 2. What exists to build on

- `F07-API-018 GET /admin/landed-costs` and `F07-API-019 POST /admin/landed-costs` are in the S02 contract (`docs/02_API_Design_and_Rules_APPROVED.md` lines 409-410), with the canonical `LandedCost` DTO at `docs/development/F07_F06_INTEGRATED_DESIGN_PROPOSED.md` line 124.
- `document_evidence`, `goods_receipts`, `receipt_lines`, `idempotency_records` and `audit_events` exist from F07 Stage 1 and F06 Stage 2.
- The typed-evidence pattern (`F14-API-034/035/036` plus a type list per operation) binds evidence to a subject with a parent scope. The staging type list is a closed CHECK (`distributor_terms`, `quote_terms`, `quote_quality`, `po_line_source`, `po_owner_decision`, `po_commitment`), extended by the ALTER pattern in `backend/database/migrations/2026_12_09_000002_extend_procurement_evidence_for_po.php`.

Two things this package deliberately does not do, both because they are deltas to an approved contract:

- The canonical `LandedCost` DTO is unchanged: `{id, receipt_line_id, cost_type, amount, currency, allocation_basis, evidence_id, original_allocation_id?}`. No status and no timestamp are added to it here.
- **D-F07-04** (integrated design line 112) is the unknown-cost projection: an additive F07-API-018 row for the receipt/SKU cost summary that exposes `cost_status: unknown|documented` and a nullable amount, and it states its own requirement of controlled S02, OpenAPI and consumer review. That review has not happened, so the projection is not built and no column anticipates it (section 6).

## 3. Schema (proposed)

```
landed_cost_allocations
  id BIGINT UNSIGNED PK
  created_at DATETIME(6) NOT NULL                    -- rows are immutable; no updated_at
  receipt_line_id BIGINT UNSIGNED NOT NULL           FK receipt_lines RESTRICT
  original_allocation_id BIGINT UNSIGNED NULL        FK landed_cost_allocations RESTRICT
  cost_type VARCHAR(40) NOT NULL                     CHECK in ('freight','customs','handling','insurance','other')
  amount DECIMAL(18,6) NOT NULL                      CHECK amount <> 0
  currency CHAR(3) NOT NULL                          CHECK currency = 'EGP'
  allocation_basis VARCHAR(120) NOT NULL             CHECK allocation_basis <> ''
  evidence_id BIGINT UNSIGNED NOT NULL               FK document_evidence RESTRICT
  created_by BIGINT UNSIGNED NOT NULL                FK admin_users RESTRICT
  operation_key VARCHAR(120) NOT NULL                UNIQUE
  UNIQUE KEY landed_cost_original_unique (original_allocation_id)
  UNIQUE KEY landed_cost_id_line (id, receipt_line_id)
  FOREIGN KEY (original_allocation_id, receipt_line_id)
    REFERENCES landed_cost_allocations (id, receipt_line_id)
  KEY landed_cost_line (receipt_line_id, id)
```

Rules, each enforced by the database rather than by the service:

- **One correction per original**, and **a correction may only target a row on the same receipt line.** The first is `UNIQUE(original_allocation_id)`. The second is the composite foreign key on `(original_allocation_id, receipt_line_id)`, which can only resolve to a parent carrying that same line, so a cross-line correction is impossible rather than merely refused. The service checks both first to return a readable error; the keys are the authority.
- **No status column.** Every row records an amount a human transcribed from a document. The `unknown` state belongs to the D-F07-04 projection, not to storage, so a `cost_status` column would be a value nothing can ever set: the operation's body has no status field and requires evidence plus a nonzero amount. Rather than ship a dead value, the column is absent.
- **No column can hold a computed allocation.** A later approved formula adds its own table; this one records what was transcribed and the document behind it.
- `amount <> 0` follows the integrated design's "never create a null or zero row", and `currency = 'EGP'` follows D-F07-04's fixed EGP amount.

## 4. Evidence type

A landed-cost row must point at a document, so the staging type list gains one value, `landed_cost_document`, added the way `po_commitment` was: an ALTER that rewrites the staging CHECK after asserting the current clause.

The binding this makes possible is exactly the binding the tables can enforce: the evidence must have been staged by the same actor, in the same session, under this type, and the stage must still be live when the cost is captured. It cannot enforce a receipt-level parent, because neither `procurement_evidence_staging` nor `document_evidence` carries a parent column. So this document does not claim a receipt binding: the tie between a cost and a receipt is the row's `receipt_line_id`, and the tie between a cost and its document is the actor/session/type/expiry binding on the stage. A receipt-level evidence binding would be new schema work, and it is not part of this package.

## 5. Operations

| Operation | Contract | Grants |
| --- | --- | --- |
| F07-API-018 | `GET /admin/landed-costs`; filters `{receipt_line_id?, sort_by?}`; paged `LandedCost`, 200 | proposed `PERM-F07-LANDED-COST-READ` plus the exact operation capability in the same active role, with current finance MFA |
| F07-API-019 | `POST /admin/landed-costs`; body `{receipt_line_id, cost_type, amount, allocation_basis, evidence_id, original_allocation_id?}`; `LandedCost`, 201; idempotent replay | proposed `PERM-F07-LANDED-COST-WRITE` plus the exact operation capability in the same active role, with current finance MFA |

Why new permissions instead of an existing one. The register has no row that covers landed cost. The nearest rows and why each does not fit: `PERM-05` is *Prepare distributor quote comparison* with Finance denied, so reusing it would grant cost capture to a role the register never intended and deny it to Finance; `PERM-06`/`PERM-07` are PO drafting and owner approval, which are commitments rather than cost records; `PERM-16` is *Prepare daily reconciliation and suspense*, `PERM-17` is *Approve weekly reconciliation* and `PERM-18` is *Approve refund/chargeback loss/writeoff* — all three are reconciliation and approval duties held by Finance, and each would either hand transcription to an approver or require the approver's own permission for a clerk's task. So this package proposes two narrow permissions, the way the Stage 3 package proposed `PERM-F06-COUNT-READ`. They are proposals: no grant seed, role assignment or route activation follows from this document.

Separation of duties. Capture is transcription of a document that already exists, not a valuation and not an approval, so one write permission is right for this slice. Two-person control belongs to the allocation and posting operation the owner has not approved; when it is designed, the second person belongs there, not here.

Deny paths, one story:

- Field-level refusals are `422` and write nothing: an unknown field, a body carrying a derived field (an allocated share, a landed unit cost, tax, margin, price or a posting marker), evidence of the wrong type, a non-EGP amount, a zero amount, a correction pointing at another line, and a second correction of the same original.
- `409 POLICY_NOT_APPROVED` is defined in the S02 contract for an unapproved formula or proof. This slice has no derivation path at all, so it never reaches that response; the future allocation operation is where it lives. The doc no longer describes both outcomes for the same request.

## 6. Projection

The list returns the canonical `LandedCost` DTO unchanged:

`LandedCost{id, receipt_line_id, cost_type, amount, currency, allocation_basis, evidence_id, original_allocation_id?}`

No `cost_status`, no `created_at`. A receipt line with no landed-cost row projects nothing here, because the unknown-cost summary row is the D-F07-04 delta that still needs its controlled review. That is the whole treatment of unknown in this package: absent from storage, absent from this projection, and named as the review it needs rather than assumed.

## 7. Admin Web

A landed-cost section inside the existing procurement workspace, gated on the two operations the session carries: list by receipt line, capture a row with its evidence, and show nothing where no row exists rather than a zero. No allocation control, no posting control, no margin or price display, and no invented "unknown" badge before D-F07-04 is reviewed.

## 8. Test plan

- Unit: the `LandedCost` projection, the amount formatting, the correction-link rules.
- MySQL integration: capture with evidence; idempotent replay; a body carrying a derived field refused; wrong-type evidence; evidence staged under another session; an expired stage; a correction of an original; a second correction refused by the unique key; a cross-line correction refused by the composite key; a zero amount refused by the CHECK; a non-EGP amount refused; the list scoped by permission and filtered by line.
- Smoke: one pass stage, capture, correct and list, asserting the persisted rows.
- Admin Web: the section hidden without the grant, the capture call shape, and no zero shown where no row exists.

## 9. What needs the owner, and is not built

One grouped question, asked once. Cost types and EGP are not on this list because the integrated design already fixes them (five types, EGP only, nonzero), and a question the document has answered is a decision taken on his behalf.

1. The allocation basis and formula: by quantity, by value, by weight, or manual transcription only.
2. Tax: whether tax is part of landed cost, and how it is recorded.
3. Foreign-currency documents: EGP is fixed, so the open part is whether a conversion rate is captured, by whom, and how it is evidenced.
4. Who may run an allocation and who may post it, and whether he approves each one.
5. Whether margin or price may ever consume landed cost, and under which gate.

Alerts are a separate question and need the consent and privacy decisions before any channel, recipient or data field is chosen. Nothing about notifications is designed here.

## 10. Explicitly excluded

F08, F09, F10, costing formulas, tax treatment, finance posting, margin, price, returns, reservations, the D-F07-04 unknown-cost projection, and every operational gate. DEP-014 and DEP-013 remain open and this slice closes neither.

# Controlled delta: the two cost screens (F11-API-005 to F11-API-008)

**Status:** proposed, implemented.
**Authority:** the four operation rows in `docs/02_API_Design_and_Rules_APPROVED.md` (lines 539 to 542) and the API slice
already merged (`docs/development/F11_COSTS_AND_EXPENSES_CONTROLLED_DELTA_PROPOSED.md`). This document records the
console slice, the session projection it needs, the receipt it had to make stageable, and the places a document-type
name is copied.

## 1. What it adds

- `admin-web/src/features/costs/`: `ShipmentCostsPanel` (list + record), `OperatingExpensesPanel` (list + record) and
  `costsApi`, the typed client for the four operations.
- `reporting_access` in `AdminIdentity::purchasingProjection`, mirrored in the `identityApi` session schema and mounted
  in `IdentityPanel` beside the shipment read screens.
- `F11-API-005` and `007` in `PURCHASING_READ`; all four operations in `PURCHASING_SOURCE_PERMISSIONS` behind `PERM-19`
  and in the two finance lists (`PurchasingAuthorization` and the projection's own).
- `AdminIdentity::EXPENSE_EVIDENCE`, one name for the receipt type, used by the staging endpoint's list, the session's
  offered list, `CostController::assertEvidence` and the test that binds them.
- `expense_evidence` in `admin-web/src/core/api/evidenceTypes.ts` and in `admin-web/src/test/adminSessionInventory.json`.
- `docs/development/F11_COST_SCREENS_CONTROLLED_DELTA_PROPOSED.md` (this file).

## 2. Decisions

| Decision | Why |
|---|---|
| A new `reporting_access` key rather than only the top-level read/write lists | Every other grouped surface (receiving, count, landed cost, bundle, tax) has its own key, and a panel that read the flat list would offer itself for any operation the role happens to hold. |
| The four operations are finance-class in both lists | Every F11 row carries the S02 `F` flag, the same as the landed-cost pair, so the MFA proof requirement has to come from the list rather than from the account's own flag. `F07LandedCostMySqlTest` states the same rule for `F07-API-018`/`019`. |
| An unknown amount prints as **Unknown**, never as `0.00` | `F11-API-006`'s null is a fact: "we do not know what this delivery cost" is not a spend. A zero on this screen would be counted as money the shop spent. |
| The expense form starts at `unclassified` | The screen does not decide that rent is fixed. `unclassified` is a declared value of the contract and the honest default. |
| The expense date defaults to and is capped at the **server's** today (`serverClock`) | The write refuses a day after today, and a laptop clock a few minutes fast would otherwise be refused at midnight. |
| The record forms take an `evidence_id` as a number | The sibling landed-costs form does the same, and it is the shape the contract describes (`evidence_id:evidence`). |

### 2.1 Who the finance-class change affects, precisely

The projection skips a finance-class operation unless the session carries a live MFA proof, and
`PurchasingAuthorization::authorize` refuses it with `MFA_REQUIRED`. That requirement is raised by the finance list **or**
by the account: `($finance || mfa_initialized_at !== null || owner)`.

So the narrowing is: a **non-owner staff account** that holds the reporting codes and has **no MFA initialized** could
read and record costs before this change and cannot now. An **owner** session without a live proof is refused on these
four operations exactly as it already is on `F07` and `F10`; his sign-in mints a proof, so nothing visible changes for
him, and the panels re-prompt through `onAuthorizationFailure` on a `403`. This is a narrowing, not a widening, and it
is pinned by `test_both_cost_operations_demand_a_current_mfa_proof`, which runs as a non-owner staff account with
`mfa_initialized_at` null so that the requirement can only come from the list.

## 3. The receipt a cost needs, and why it was missing

Both writes require a `document_evidence` row of type `expense_evidence` **provided by the same admin**.
`CostController::assertEvidence` compares `document_type` and `provided_by_admin_id`; it never reads
`procurement_evidence_staging`, so a cost's receipt is a document row and **no stage has to be spent or consumed**, unlike `PickCommandService::assertHandoverEvidence`, which consumes the handover stage it names.

When this branch first went up, no route could produce that document row: the type was in neither
`ProcurementEvidenceController::TYPES` nor `AdminIdentity::PROCUREMENT_EVIDENCE_TYPES` / `EVIDENCE_GRANT_RULES`, and
`authorizeType` had no arm for it. The record forms were complete against the contract and could not be completed from
the console.

That is closed here, and nothing else in that module changed:

- `expense_evidence` added to `ProcurementEvidenceController::TYPES`.
- `expense_evidence` added to `AdminIdentity::PROCUREMENT_EVIDENCE_TYPES` and to `EVIDENCE_GRANT_RULES`, with a staging
  rule only, `[F14-API-034, [PERM-19], []]`. No screen reads the document today, so `F14-API-035` and `036` are
  absent and the type is never offered for either. A preview would need `036` and a parent binding in
  `authorizeContentScope`, which is a later change with its own decision; until then the screens show the figure and
  the document id and nothing else.
- One `authorizeType` arm, `AdminIdentity::EXPENSE_EVIDENCE => ['PERM-19']`, so staging is authorized by the same
  permission that authorizes recording a cost.
- No new route, no new operation id, no contract change.

**Why the gap never showed.** `F11CostExpenseMySqlTest` inserts the `document_evidence` row directly, so every API test
passed while the console had no way to obtain that id. The assertion that catches it is
`test_the_receipt_a_cost_needs_is_a_type_the_console_can_stage`: the type the two writes demand must be a type the
staging endpoint accepts and the session offers, and its grant rule must be staging only. The existing
`F03StorefrontTextMySqlTest` loop (every declared type reaches authentication, not the unhandled-type 404) and
`AdminSessionInventoryTest` (the rule table and the offered list agree, in the same order) now cover this type too,
because both read the lists rather than naming their members.

## 4. Every copy of a document-type name, and what binds it

A new type touches seven places. Each one is now held by something that fails when it drifts:

| Copy | Bound by |
|---|---|
| `AdminIdentity::EXPENSE_EVIDENCE`, the one constant | `CostController::assertEvidence`, `ProcurementEvidenceController::TYPES`, `PROCUREMENT_EVIDENCE_TYPES`, the `authorizeType` arm at `ProcurementEvidenceController.php:305`, and the assertions in `F11CostExpenseMySqlTest` all read it. |
| the `EVIDENCE_GRANT_RULES` key | `AdminSessionInventoryTest::test_every_evidence_type_has_a_grant_rule_in_the_same_order` compares the keys to `PROCUREMENT_EVIDENCE_TYPES`, in order. |
| `ProcurementEvidenceController::TYPES` | `AdminSessionInventoryTest::test_every_evidence_type_the_session_offers_is_one_the_staging_endpoint_stages`, and `F03StorefrontTextMySqlTest`'s loop over every declared type. |
| `admin-web/src/test/adminSessionInventory.json` | `AdminSessionInventoryTest::test_the_committed_inventory_matches_the_projection`. The file is the output of `backend/tests/Support/export_session_inventory.php`, which prints `JSON_PRETTY_PRINT` and therefore four spaces; it is excluded from Prettier in `admin-web/.prettierignore` so the documented command does not produce a diff on every run. This branch took that one-time reindent. |
| `admin-web/src/core/api/evidenceTypes.ts` | `identity.test.ts`'s "offers only the evidence types the picker knows" asserts `knownEvidenceTypes(inventory.evidence_types)` equals the inventory. |
| the literal in a consumer's `document_type` comparison | this change binds the one consumer it touches; the rest are below, and nothing binds them. |

### 4.1 Still unbound

Eleven files compare a document-type name against a literal, twenty-three comparisons in all; two more copy a name into a
constant, which makes thirteen files. `ProcurementEvidenceController.php:184` shows the shape to spread,
`in_array($evidence->document_type, self::TYPES, true)`, because a gate that reads the declared list cannot go stale the
way a gate that names one type can.

| File | Lines | Type | Shape |
|---|---|---|---|
| `Picking/PickCommandService.php` | 570, 580 | `dispatch_handover` | `!==` |
| `Inventory/LandedCostService.php` | 68, 69 | `landed_cost_document` | `===` |
| `Inventory/ReceivingCommandService.php` | 91, 92 | `receipt_source_document` | `===` |
| `Inventory/ReceivingCommandService.php` | 276, 277, 524, 525 | `qc_inspection_record` | `===` |
| `Purchasing/PurchaseOrderController.php` | 518, 522, 542, 543 | `po_line_source` | `===` |
| `Purchasing/DistributorController.php` | 239, 244 | `distributor_terms` | `===` |
| `Purchasing/PurchaseOrderSubmissionService.php` | 24 | `po_line_source` | `===` |
| `Purchasing/PurchaseOrderRevisionService.php` | 18 | `distributor_terms` | `===` |
| `Purchasing/PurchaseOrderRevisionService.php` | 31 | `po_line_source` | `===` |
| `Payments/CodCollectionController.php` | 118 | `cod_collection_receipt` | `!==` |
| `Settings/StorefrontTextProjection.php` | 349 | `payment_qr` | SQL `->where('document_type', …)` |
| `Settings/StorefrontTextService.php` | 45 | `payment_qr` | SQL `->where('document_type', …)` |
| `Purchasing/ProcurementEvidenceController.php` | 236 | `po_line_source` | SQL `->where('evidence.document_type', …)` |
| `Picking/ShipmentReadProjection.php` | 18 (used at 68) | `dispatch_handover` | `public const HANDOVER_TYPE` |
| `Catalog/CatalogEvidenceController.php` | 23 (read at 33, 47, 60, 82, 93, 131, 597) | `catalog_product_evidence` | private const `EVIDENCE_TYPE` |

Two of those values have **no declared home** anywhere: `cod_collection_receipt` is in neither `TYPES` nor
`PROCUREMENT_EVIDENCE_TYPES` (its only other appearance is a private `TYPE` constant inside the migration that added
it), and `catalog_product_evidence` lives only in the catalogue controller's private constant. One constant per type
needs a declared home for those two before it can bind anything.

The scanner has to match both shapes, because a search written for `===` misses the second: PHP comparisons against a
literal, and SQL predicates on `document_type`.

Out of scope, and why: comparisons against a `$type` parameter or a row against a row
(`ProcurementEvidenceController.php:164`, `:207`; `DistributorQuoteController.php:179`, `:182`;
`PurchaseOrderWorkflowService.php:108`, `:139`, `:171`, `:213`, `:218`) and the `$fingerprint` comparisons in
`ReceivingCommandService.php:722`, `:761`, `:768`. Those are bound to whatever arrived, and the loops already cover the
declared side.

## 5. Not built

- No allocation and no tax (`DEP-013`): the screens show and record, they do not compute a share of a cost.
- No correction action. Both records are append-only and a correction is another row, but no F11 operation exists for
  entering one, so the screen offers none rather than inventing a route.
- No report (`F11-API-001` to `004`): their inputs are still missing, as the API delta records.
- No document preview for a receipt: see §3.

## 6. Tests

- admin-web, 18 added: `ShipmentCostsPanel` (9) and `OperatingExpensesPanel` (6) cover the read gate, the read-only
  control set, the filters actually sent, the next page, the null amount, the receipt gate, the `409` duplicate and the
  `403` revalidation; `costsApi` (3) pins the null amount, a drifted row and the idempotency key. The inventory and the
  picker list are covered by the existing `identity.test.ts` assertions named in §4.
- backend, 3 added in `F11CostExpenseMySqlTest`: the receipt type the two writes need being one the console can stage,
  the projection's read/write split, and the MFA requirement on a non-owner staff account holding the reporting codes
  with no MFA initialized.
- **The three backend tests have never been executed.** PHP and MySQL are not available in the container this branch was
  written in, so the CI Backend job is their first run, and they are checked by name rather than by the job's colour.
  If one fails it is fixed on this branch before merge.

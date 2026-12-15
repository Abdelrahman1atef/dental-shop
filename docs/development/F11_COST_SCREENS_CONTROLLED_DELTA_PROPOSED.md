# Controlled delta — the two cost screens (F11-API-005 to F11-API-008)

**Status:** proposed, implemented.
**Authority:** the four operation rows in `docs/02_API_Design_and_Rules_APPROVED.md` (lines 539 to 542) and the API slice
already merged (`docs/development/F11_COSTS_AND_EXPENSES_CONTROLLED_DELTA_PROPOSED.md`). This document records the
console slice only: what the admin sees, the session projection it needs, and the one dependency it could not close.

## 1. What it adds

- `admin-web/src/features/costs/`: `ShipmentCostsPanel` (list + record), `OperatingExpensesPanel` (list + record) and
  `costsApi`, which is the typed client for the four operations.
- `reporting_access` in `AdminIdentity::purchasingProjection`, mirrored in the `identityApi` session schema and mounted
  in `IdentityPanel` next to the shipment read screens.
- `F11-API-005` and `007` in `PURCHASING_READ`; all four operations in `PURCHASING_SOURCE_PERMISSIONS` behind `PERM-19`
  and in the two finance lists (`PurchasingAuthorization` and the projection's own).

## 2. Decisions

| Decision | Why |
|---|---|
| A new `reporting_access` key rather than only the top-level read/write lists | Every other grouped surface (receiving, count, landed cost, bundle, tax) has its own key, and a panel that read the flat list would offer itself for any operation the role happens to hold. |
| The four operations are finance-class in both lists | Every F11 row carries the S02 `F` flag, the same as the landed-cost pair, so the MFA proof requirement has to come from the list rather than from the account's own flag. `F07LandedCostMySqlTest` states the same rule for `F07-API-018`/`019`. |
| An unknown amount prints as **Unknown**, never as `0.00` | `F11-API-006`'s null is a fact: "we do not know what this delivery cost" is not a spend. A zero on this screen would be counted as money the shop spent. |
| The expense form starts at `unclassified` | The screen does not decide that rent is fixed. `unclassified` is a declared value of the contract and the honest default. |
| The expense date defaults to and is capped at the **server's** today (`serverClock`) | The write refuses a day after today, and a laptop clock a few minutes fast would otherwise be refused at midnight. |
| The record forms take an `evidence_id` as a number | The sibling landed-costs form does the same, and it is the shape the contract describes (`evidence_id:evidence`). |

## 3. The receipt a cost needs, and why it was missing

Both writes require a `document_evidence` row of type `expense_evidence` staged by the same admin
(`CostController::assertEvidence`). When this branch first went up, **no route could produce one**: the type was in
neither `ProcurementEvidenceController::TYPES` nor `AdminIdentity::PROCUREMENT_EVIDENCE_TYPES` / `EVIDENCE_GRANT_RULES`,
and `authorizeType` had no arm for it. The record forms were complete against the contract and could not be completed
from the console.

That is closed here, and nothing else changed in that module:

- `expense_evidence` added to `ProcurementEvidenceController::TYPES`.
- `expense_evidence` added to `AdminIdentity::PROCUREMENT_EVIDENCE_TYPES` and to `EVIDENCE_GRANT_RULES`, with a staging
  rule only — `[F14-API-034, [PERM-19], []]`. The cost screens show the figure and the document id, never the document,
  so `F14-API-035` and `036` are deliberately absent and the type is never offered for either.
- One `authorizeType` arm, `'expense_evidence' => ['PERM-19']`, so staging is authorized by the same permission that
  authorizes recording a cost.
- No new route, no new operation id, no contract change.

**Why the gap never showed.** `F11CostExpenseMySqlTest` inserts the `document_evidence` row directly, so every API test
passed while the console had no way to obtain that id. The assertion that catches it is now
`test_the_receipt_a_cost_needs_is_a_type_the_console_can_stage`: the type the two writes demand must be a type the
staging endpoint accepts and the session offers, and its grant rule must be staging only. The existing
`F03StorefrontTextMySqlTest` loop (every declared type reaches authentication, not the unhandled-type 404) and
`AdminSessionInventoryTest` (the rule table and the offered list agree, in the same order) now cover this type too,
because both read the lists rather than naming their members.

## 4. Not built

- No allocation and no tax (`DEP-013`): the screens show and record, they do not compute a share of a cost.
- No correction action. Both records are append-only and a correction is another row, but no F11 operation exists for
  entering one, so the screen offers none rather than inventing a route.
- No report (`F11-API-001` to `004`): their inputs are still missing, as the API delta records.

## 5. Tests

- admin-web, 18: `ShipmentCostsPanel` (9) and `OperatingExpensesPanel` (6) cover the read gate, the read-only control
  set, the filters actually sent, the next page, the null amount, the receipt gate, the `409` duplicate and the `403`
  revalidation; `costsApi` (3) pins the null amount, a drifted row and the idempotency key.
- backend, 3 in `F11CostExpenseMySqlTest`: the projection's read/write split, the MFA requirement on a non-owner staff
  account that holds the reporting codes with no MFA initialized, and the receipt type the writes need being one the
  console can stage.

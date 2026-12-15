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

## 3. The gap this slice does not close: nothing stages `expense_evidence`

Both writes require a `document_evidence` row of type `expense_evidence` staged by the same admin
(`CostController::assertEvidence`). No route can produce one:

- `ProcurementEvidenceController::TYPES` (the endpoint that accepts a document) does not list `expense_evidence`.
- `AdminIdentity::PROCUREMENT_EVIDENCE_TYPES` and `EVIDENCE_GRANT_RULES` do not list it either, so the session does not
  offer it and `authorizeType` has no arm for it.
- `F11CostExpenseMySqlTest` creates the row by inserting into the table directly, which is why the API tests pass.

So the two record forms can be filled in but not completed from the console: the admin has no way to obtain the receipt
id they ask for. This is not a business rule and not a decision this slice may take — a second staging route would be a
new operation id and a contract change. The fix is one value in the three lists above plus one `authorizeType` arm and
the assertions `F05PickGrantMySqlTest` already makes about offered types. It belongs to the procurement evidence module,
which this slice was instructed not to touch while another branch owns it, so it is reported rather than implemented.

Until it lands, the screens are complete against the contract and the write path is blocked on that one arm.

## 4. Not built

- No allocation and no tax (`DEP-013`): the screens show and record, they do not compute a share of a cost.
- No correction action. Both records are append-only and a correction is another row, but no F11 operation exists for
  entering one, so the screen offers none rather than inventing a route.
- No report (`F11-API-001` to `004`): their inputs are still missing, as the API delta records.

## 5. Tests

- admin-web, 18: `ShipmentCostsPanel` (9) and `OperatingExpensesPanel` (6) cover the read gate, the read-only control
  set, the filters actually sent, the next page, the null amount, the receipt gate, the `409` duplicate and the `403`
  revalidation; `costsApi` (3) pins the null amount, a drifted row and the idempotency key.
- backend, 2 in `F11CostExpenseMySqlTest`: the projection's read/write split, and the MFA requirement on a non-owner
  staff account that holds the reporting codes with no MFA initialized.

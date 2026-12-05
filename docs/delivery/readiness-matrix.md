# Open decisions and design readiness

Candidate business baseline v1.0; independent review and owner acceptance pending. No implementation or launch readiness is claimed. A blocker applies to the named behavior and stage; it does not prohibit unaffected design work. Operational supplier, premises, capital, staffing and partner choices need evidence at their actual stage, not before unrelated UX work.

## Feature readiness for the new UX/UI phase

| Feature | Design may start | Affected final signoff / later-stage gate |
|---|---|---|
| [F01](../features/F01.md) | Account/contact and sign-in journeys | DG-06 restricted eligibility; DG-07 security/privacy final behavior |
| [F02](../features/F02.md) | Browse/search, pack/variant, OOS and interest draft | DG-01 publication permissions; DG-06 eligibility; DEP-023 consent |
| [F03](../features/F03.md) | Cart, price assent, per-order address, one-step COD, online exception visibility | DG-03 coverage failure; DG-04 promotions; DG-06 eligibility |
| [F04](../features/F04.md) | History, cancel boundary, amendment assent and fresh-cart reorder | DG-02 short-pick/nonresponse final outcome |
| [F05](../features/F05.md) | Complete pick, one dispatch, attempt evidence, notice prerequisite | DG-02 missing lines; DG-03 coverage; notice channel integration later |
| [F06](../features/F06.md) | Receipt/QC, quantities, independent stock correction, configurable alerts | DG-01 only where publication consumed; thresholds block affected build algorithms |
| [F07](../features/F07.md) | Quotes, PO approvals, receiving/cost evidence and human comparison | No blanket design block; DG-05 final cost calculation remains build gate |
| [F08](../features/F08.md) | Distinct money/custody/reconciliation, suspense and approvals | DG-07 final invoice/privacy/finance/security contracts |
| [F09](../features/F09.md) | Return intake/quarantine/QC and actual refund/claim status | DG-07 sensitive finance/privacy; DEP-010 product-specific eligibility decisions |
| [F10](../features/F10.md) | Draft prices, bundles, campaigns and owner approvals | DG-04 final stacking/composition/partial-return behavior |
| [F11](../features/F11.md) | Report purpose, lineage, cost completeness, distinct profit levels | No blanket design block; DG-05 and metric formulae block final algorithms |
| [F12](../features/F12.md) | Case intake, reference/date, own-case tracking, cancellation/return links | CS-01 final complaint permissions/resolution/escalation; DG-02 inherited order exception |
| [F13](../features/F13.md) | Bilingual behavior, status truth, optional push consent and failure | No blanket design block; C-14/provider/channel evidence blocks integration |
| [F14](../features/F14.md) | Named accounts, financial 2FA need, approvals and audit/recovery evidence | DG-07 final sensitive permission/privacy/recovery controls; Q21 does not block unrelated UX |

## Decision impact

The [machine-readable decisions](open-decisions.json) retain all 40 dependency owners, evidence, original stages and current impact. [Original detailed dependencies](dependencies.md) remain unchanged. Gates DG-01–07 and C-14 retain [their approved detailed scope](../architecture/supporting/Design_Gates_After_C02_2026-11-22.md).

| Class | Remaining decisions and effect |
|---|---|
| DESIGN-BLOCKING | DG-01 publication grants, DG-02 shortage/nonresponse outcome, DG-03 coverage validation, DG-04 promotion exceptions, DG-06 eligibility, DG-07 final sensitive contracts; CS-01 complaint resolution/permission policy. Block final affected flows only. |
| BUILD-BLOCKING | Shelf-life, alert triggers/cadence, landed-cost/tax/metric algorithms, return matrix, comparability and recovery/retention architecture. Technical auth/recovery designs; no invented values. DG-05 is calculation/build impact. |
| INTEGRATION-BLOCKING | PSP charge/refund/chargeback, COD/remittance, courier/second-attempt C-14 notice evidence, payout/amendment capability, push provider/consent adapter, settlement samples and failed-delivery fee contract. |
| LAUNCH-BLOCKING | Legal entity/tax/product evidence, actual assortment/storage/capital, named staff/checker, lawful customer terms/translations, operating SOPs, verified security/restore/retention and actual acceptance evidence. |
| DOCUMENTATION-FIX | Independent semantic review/owner acceptance of this candidate, confirmation of source interpretations and candidate API/schema/state naming. Corrected historical aliases are recorded, not new APIs/business approvals. |
| HOLD / POST-PILOT | Marketplace/supplier self-service/commissions/split seller payments, assistant delegation, saved address/branch profiles, standalone buyer analytics and unapproved trade credit. No automatic future authorization. |

## Sequence and dependencies

F13 localization and F14 security/audit apply from the first slice. Establish access and data contracts, then F01, F07/F06 and F02, then F10/F03/F04, followed by F08/F05/F09/F12 and F11. Parallel design is permitted on unaffected work. Cross-feature upstream/downstream and scenario ownership remain in [the JSON matrix](readiness-matrix.json); arrows indicate contract consumption, not business approval.

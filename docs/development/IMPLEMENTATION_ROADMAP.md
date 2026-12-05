# Implementation roadmap

Use S05-D24 and the [cross-layer traceability index](../architecture/cross-layer-traceability.md). Each slice starts with its Fxx source requirements and the [operation registry](../architecture/api-operation-index.json). Use S05 Appendix C to identify DB entities, backend owner, web owner, scenarios and tests for the affected IDs. Check the [gate register](../governance/foundation-registers.md) before scheduling implementation. Record exact IDs and validation evidence in the slice PR.

| Sequence | Slice | Dependencies to reconcile |
| --- | --- | --- |
| 1 | Foundation | Runtime, contracts, local isolation and validation |
| 2 | F14/F01 Identity and Security | Principal separation, scoped authorization, verification, recovery, MFA and consumer evidence |
| 3 | F02 Draft Catalog | Approved administration permissions and draft product contracts |
| 4 | F07/F06 Purchasing, Receiving, QC and Inventory | Draft SKU identifiers, inventory integrity and concurrency |
| 5 | F10/F02 Pricing and Publication | Approved pricing authority, eligibility and publication gates |
| 6 | F03/F04/F08 Cart, Checkout, Orders and Payment Foundations | Inventory and price snapshots, reservations, idempotency and PSP guards |
| 7 | F05/F08 Fulfillment and Finance | Verified handover, payment state, approvals and reconciliation |
| 8 | F09/F12 Returns and Customer Service | Historical order evidence, return decisions and refund controls |
| 9 | F13/F11 Notifications and Reports | Approved events, provider and reporting scope |
| 10 | Integrated acceptance | Actual end-to-end evidence and applicable launch gates |

F14/F01 is the first implementation slice after foundation blockers are addressed and the owner authorizes business implementation. Apply localization and security from the start.

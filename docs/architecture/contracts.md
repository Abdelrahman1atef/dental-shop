# Shared functional and technical contracts

Candidate v1.0 for independent review and owner acceptance. Business approvals follow [authority](../governance/authority.md); schema names, state labels and transport remain proposed technical contracts. Domain behavior is owned by the 14 features, not a visual design. Imported reference fields in FR/BR/scenario records are frozen traceability aliases; use the corrections below for maintained contracts.

## Ownership

| Content | Maintained owner |
|---|---|
| Requirements, data fields, functional UI, workflows and guarded transitions | Owning feature; shared lifecycle below is consumed explicitly |
| API routes, request/event conventions, adapters | [API specification](supporting/08_API_Integration_Specs.md); technical lead coordinates, domain owner specifies effects |
| Entity relationships | [Relationship records](relationships.json); domain owners review FK/cardinality with technical lead |
| Authorization | [Permissions](permissions.md); conditional grants need DG-01/DG-07 review |
| NFR | [Nine NFR](non-functional.md); F13/F14 and affected domain owners |
| Detailed governance/approvals | [Business rules](../governance/business-rules.md); immutable owner evidence controls |
| Dependencies and stage impact | [Readiness matrix](../delivery/readiness-matrix.md) and [dependency evidence](../delivery/dependencies.md) |

Original XLSX/model, workflow drawio/PDF and ERD are frozen functional evidence. They cannot independently amend maintained behavior. [Source provenance](../source-provenance.json) and [requirement traceability](../audit/requirements-traceability.json) identify original cells/clauses. No generic resource route grants authorization.

## Domain invariants


1. **Single Seller:** one seller of record, company-owned available stock only; distributor quotes and supplier claims are internal procurement records, never third-party customer offers.
2. **Identity & eligibility:** customer must sign in before checkout; buyer eligibility is checked at order time against per-SKU regulatory matrix; all three UIs bilingual AR/EN. No assistant delegation, address book or branches.
3. **Inventory arithmetic:** `available_to_sell = QC_released_eligible_on_hand - active_held - committed - blocked/quarantined`, subject to data-model review; prevent negative quantity under concurrent requests, expiry/quality/lifetime requirements and SKU unit-of-measure checks. Formula is candidate and must be reconciled with physical ledger; **do not** store it as an unreviewed single source of truth.
4. **Order:** successful checkout snapshots line SKU/variant/pack, price, discount, tax basis when legally defined, delivery address and method. It never silently changes on catalog price updates. Manual amendments require a new logged decision + buyer consent + financial adjustment controls.
5. **Finance:** payment status, fulfillment status, cash **held by carrier**, cash **received by company** and owner-reviewed **reconciliation** are separate; customer refund and distributor claim distinct; original financial records corrected by new entries, not deletion.
6. **Promotions:** campaign/bundle admin drafts can be designed before rules are final, but cannot affect live checkout until owner-approved pricing, composition, allocation, eligibility, returns, and no-below-cost checks are supported by acceptance tests.
7. **Reports:** no invented unit cost, fee, return period or supplier agreement; unknown financial fields are `UNKNOWN`, excluded from misleading totals or included with visible incompleteness.


## Shared lifecycle axes


To avoid conflating unrelated events, **do not implement a single flat order status as the sole financial truth**. Persist monotonic, separate state axes with event/audit history. Candidate names below are `TECHNICAL DESIGN TBD`; guards are grounded in approved rules.

| Aggregate | Candidate states | Key guards / authority |
|---|---|---|
| Customer order | `CREATED → AWAITING_PAYMENT (online) / CONFIRMED (COD at successful Checkout) → PICKING → PACKED → HANDED_TO_CARRIER → DELIVERED` with `CANCELLED`, `RETURN_TO_SENDER`, `RETURN_IN_PROGRESS`, `CLOSED` as outcomes | Account/eligible SKU/price consent; confirmed order snapshot; no partial dispatch; cancel self <=30m, after via support; actual state after delivery carrier evidence |
| Electronic payment attempt | `INITIATED → PENDING → SUCCEEDED / FAILED / UNKNOWN`; potential `UNAPPLIED/ORPHANED` receipt | 15m hold; immediate charge; webhook verification/idempotency; no order reconstructed without buyer consent if paid orphan |
| COD Checkout | `CHECKOUT_SUBMITTED → ORDER_CONFIRMED` (one buyer action; technical event labels provisional) | COD stock reserved and price locked on successful Checkout; no second buyer confirmation and no 24h auto-expiry for its absence; actual COD collection is separate |
| Inventory reservation | `HELD → COMMITTED → CONSUMED / RELEASED / EXCEPTION` | Provider state checked before release; no oversell; charged-after-expiry separate recovery |
| Shipment | `PACKING → READY → HANDED_OVER → ATTEMPT_1 → ATTEMPT_2 → DELIVERED / RTS` | At most 2 attempts and **notify before** attempt 2; one consolidated handover per order |
| Customer return case | `REQUESTED → ELIGIBILITY_REVIEW → APPROVED/REJECTED → ARRIVED_QUARANTINE → QC_PENDING → QC_DISPOSITION → CLOSED` | Eligibility legal matrix TBD; QC within 3 business days from return arrival; stock never available before release |
| Refund | `PROPOSED → OWNER_APPROVED → SUBMITTED → PENDING/UNKNOWN/FAILED → CONFIRMED_COMPLETED` | Original payment reference and refund idempotency; unknown attempt checked before retry; actual documentary proof required |
| Distributor claim | `DRAFT → SUBMITTED → ACKNOWLEDGED/DISPUTED → CREDIT_OR_RETURN_PENDING → VERIFIED_CREDIT/CLOSED` | Distinct from customer refund and physically returned inventory; agreement-specific rules TBD |
| Finance variance | `OPEN → INVESTIGATING → ESCALATED → EVIDENCE_RESOLVED/OWNER_APPROVED_WRITEOFF → CLOSED` | Any unresolved after 2 **business** days escalated; no silent writeoff |
| Price/campaign/PO | `DRAFT → SUBMITTED → OWNER_APPROVED → ACTIVATED/COMMITTED` | Owner approval **every PO and every price/discount**, including campaign discounts; code cannot infer loss budget |

**Transitions requiring compensation:** successful charge/no order; charge success arriving after 15-minute hold; duplicated callbacks; unknown refund; returned item with pending COD remittance; rejected supplier credit; inventory discrepancy; cancelled order after courier handover. Every path must be idempotent with historical events and named responsibility. No automatic inventory or finance action is implied by an alert.


The arrows express candidate paths, not unrestricted state updates. Domain transition tables below each feature define the trigger, authorization, guard, effect and exception. Correction: a rejected stock adjustment never posts; only APPROVED → POSTED is valid. Order cancellation does not mark a refund complete. Delivered does not prove company receipt. RTS does not release stock without return/QC evidence. Event handlers must reject invalid prior state, unauthorized actor, stale version and duplicate execution with side effects.

## Complete workflow contracts


| Workflow | Start → exit | Core steps | Manual/provisional path | Failure evidence |
|---|---|---|---|---|
| WF-01 Discover/account | Browse → eligible cart | Search, product variant/pack, OOS interest, authentication, SKU permission check | Legal SKU matrix must exist prior to enabling restricted purchase | Restricted SKU, invalid pack, zero stock, missing consent |
| WF-02 Checkout/order/reorder | Authenticated cart → confirmed or exception | Address per order, pricing, 15m online hold or COD, buyer accepts changes, confirm, self cancel 30m, fresh-cart reorder | Provider sandbox simulation permitted for design; **not live trading** | Paid/no order, late callback, duplicate post, cancelled COD with legitimate reason, invalid address |
| WF-03 Pick/dispatch/delivery | Confirmed → delivered/RTS | FEFO, pick/pack, complete one dispatch, carrier handover, 2 attempts + prior notice | Dated manual courier evidence may be recorded | Out of stock, invalid lot, post-handover amendment, failed delivery/COD refusal |
| WF-04 Distributor purchase/GRN/stock | Distributor offer → saleable lot | Source docs, compare quotes, PO owner approval, off-platform supplier contact, partial GRN, QC, landed cost, weekly count | **ADM-SS01 manual PO** only with dated owner signoff + source docs; never after supplier commitment | Excess invoice, rejected/partial lot, missing independent checker, near-expiry/low-stock alerts |
| WF-05 Cash/reconciliation | Payment event → verified settlement or open variance | Verify PSP/COD gross/fees/net, staff daily, weekly owner signoff, chargeback, uncertain receipts | **ADM-SS09 manual reconciliation** with bank/PSP/courier evidence and independent approval | Unidentified deposits, mismatch >2 days, failed refund/duplicate payment |
| WF-06 Customer RMA / distributor claim | Request → QC and financial resolution | Eligibility, quarantine, 3-day QC, owner refund, money proof; supplier claim separate | Manual inspection/claim evidence allowed if secure and auditable | Unsupported return, unreceived refund, claimed-but-uncredited vendor return |
| WF-07 Campaign/bundle | Draft → approved ACTIVE or blocked | Compose draft, owner price/discount approval, verify eligibility/stock/return treatment | Draft-only until approved policy and finance/legal checks | Discount stacking, below cost, partial bundle return |
| WF-08 Analytics & pilot learning | Event ledger → owner-reviewed report | Order contribution / fixed costs separately, delivery regions, SKU margins, 6-week targets | **ADM-SS12 manual learning ledger** may supplement reports, not replace audit ledger | Missing cost, unreconciled COD, duplicate return, partial expense |
| WF-09 Security/DR | New role or suspicious event → review/recovery proof | Unique admin, financial 2FA, instant revocation, daily sensitive-event inspection, owner escalation, DR design | No shared password or unlogged manual financial override | Lost second factor, unauthorized attempt, restore integrity failure |


| WF-10 Account/contact | Browse → authenticated eligible buyer | Firebase Email/Password or Google identity with verified mandatory email; collect required normalized Egyptian mobile in the Laravel commercial profile; evaluate SKU eligibility separately | Approved IDENTITY-03 (`DR-CUSTOMER-AUTH-001`); no SMS OTP, phone login, marketing consent, or contact-based recovery; operational privacy/provider/session gates remain open | Missing/invalid mobile, unverified email, duplicate identity, disabled customer, identity conflict and unauthorized ownership access |
| WF-11 COD one-step | Eligible cart → confirmed COD or rejected Checkout | Validate price/address/stock; one successful action atomically creates one order, reserves and freezes price; start 30-minute self-cancel clock | Existing legitimate cancellation/support controls remain | Retried/concurrent Checkout; 30:00/30:01 boundaries; no second confirmation/24h non-confirmation release |

## Contract aliases and reference corrections

| Imported alias | Maintained interpretation / owner |
|---|---|
| FR-CMP-001 / TC-FR-CMP-001 | Campaign/bundle behavior: FR-PRC-003/004, F10; preserve original test identity as evidence |
| FR-PUR-005 / TC-FR-PUR-005 | Distributor claims: FR-PUR-003, F09 |
| FR-SEC-001 / TC-FR-SEC-001 | Named financial access/roles: FR-AUD-001/004, F14 |
| StockHold | Reservation, F03; hold axis distinct from Order |
| CODReceivable | CODCollection and its outstanding carrier balance, F08; not proof of company receipt |
| BuyerFlag | CODReviewCase, F05; no automated restriction |
| RMA | ReturnCase, F09 |
| POST /admin/pos | POST /admin/purchase-orders, then owner approval before commitment; F07 |
| POST /reconciliation, /reconciliations, /admin/reconciliation | POST /admin/reconciliations, F08 |
| POST /payments/verify | Server/provider verification operation under payment adapter; no customer assertion of success; F08 |
| POST /orders/{id}/delivery | Staff/carrier evidence via POST /admin/shipments/{id}/attempts; F05 |
| POST /admin/shipments | Dispatch via POST /admin/orders/{id}/dispatch; F05 |
| POST /admin/returns/qc | POST /admin/returns/{id}/qc; F09 |
| POST /refunds, /admin/refunds | Proposed refund preparation via POST /admin/refunds; distinct owner approval and verified execution, F09 |
| POST /admin/{resource} | Placeholder only. Resolve by requirement semantics to API inventory, never implement a catch-all endpoint |
| TC-X006 source FR-OUT-003 | Correct to FR-OUT-002, F11 (customer analytics exclusion); marketplace exclusion FR-OUT-003 remains F07 |
| WF-07 / SOD-03 / EX-10 promotion DEP-027 | Correct to DEP-015/032/040; DEP-027 is expiry alert cadence |
| EX-04 amendment DEP-014 | DEP-024; before-handover buyer-assented amendment, F04 |
| EX-06 / SOD-01 / SOD-05 independent checker DEP-012 | DEP-014 for named checker; DEP-012 continues to govern shelf-life, not staffing |
| SOD-02 PO approval DEP-013 | DEP-014 reviewer and DEP-004 source; DEP-013 only landed-cost allocation |
| F12 catalog APIs and generic SKU/cart entities | SupportCase draft contract in F12 and API §9; linked order/return data consumed from F04/F09 |

No alias adds scope or a business approval. Candidate technical names can be refined in the later build architecture review; a field missing from the frozen source model is explicitly a documented extension, not a silently approved entity.

## F02-DRAFT-01 — Stage A runtime and technical contracts (2026-12-07)

The controlled registry and OpenAPI draft define F02-API-007..014 for category and draft SKU list/detail/create/patch. Stage B adds synthetic catalog-only private evidence operations F14-API-022/023/024, pending draft evidence attachment F02-API-018, private media upload/unlink F02-API-020/021, and the already registered protected F02-API-026 preview. Evidence scope is exactly `catalog_product_evidence`; these routes do not provide general evidence access. Media uses private storage, JPEG/PNG decode/re-encode and fail-closed scanner fixtures. Unlink preserves the private file pending retention policy. Parent mutations use SKU ETags and canonical idempotency receipts. AdminSession projects only explicit implemented operation IDs; missing capabilities deny access. These routes are synthetic-only and do not close operational gates.

Runtime registration is available only under the isolated synthetic admin identity gate. The Stage B registrations apply solely to the approved operation scopes listed above. No production or public routes are implied, and operational gates remain open.

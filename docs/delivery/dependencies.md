# Unresolved dependencies

Source stage classifications preserved; later design gates govern stage-specific interpretation.

## DEP-001

- **id:** DEP-001
- **source:** GAP-01
- **name:** Entity/registration/invoicing regime
- **owner:** Owner + Legal/Tax
- **evidence:** Legal entity, tax registration, licensed sales and invoice template
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** Trading, invoices and checkout legal copy
- **baseline:** Not provided
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-002

- **id:** DEP-002
- **source:** GAP-03/GAP-06
- **name:** SKU×buyer-class sale legality & proof
- **owner:** Regulatory + Legal + Owner
- **evidence:** Per-SKU classification and permitted buyer/evidence matrix
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Eligibility schema, gating and product publication
- **baseline:** No SKU matrix supplied
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-003

- **id:** DEP-003
- **source:** GAP-02
- **name:** Physical storage and quality model
- **owner:** Owner + Ops + Regulatory
- **evidence:** Premises and environmental evidence, QC/SOP
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** Receiving/stock operating readiness
- **baseline:** No site selected
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-004

- **id:** DEP-004
- **source:** GAP-03/GAP-05
- **name:** Real pilot assortment and distributor provenance
- **owner:** Purchasing + Quality + Owner
- **evidence:** 20–40 SKUs with invoices, source and legal status
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** Catalog / landed costs / safety
- **baseline:** No approved assortment
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-005

- **id:** DEP-005
- **source:** GAP-04/GAP-08/GAP-30
- **name:** Delivery zones and address validation policy
- **owner:** Ops + Courier + Privacy
- **evidence:** Coverage/rate/field examples and proof procedure
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Checkout validation and region analytics key
- **baseline:** Region unselected
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-006

- **id:** DEP-006
- **source:** GAP-07
- **name:** Electronic payment provider and collection behavior
- **owner:** Owner + PSP + Tech + Finance
- **evidence:** PSP contract, one-charge lifecycle, auth/capture/refund documentation
- **stage:** PRE-INTEGRATION DECISION REQUIRED
- **impact:** Online charge, idempotency and refunds
- **baseline:** Provider not selected
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-007

- **id:** DEP-007
- **source:** GAP-07/GAP-17
- **name:** COD collector and settlement formats
- **owner:** Courier + Finance + Owner
- **evidence:** COD agreement, actual remittance times, gross/fees/net sample
- **stage:** PRE-INTEGRATION DECISION REQUIRED
- **impact:** COD state and reconciliation mapping
- **baseline:** Provider unselected
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-008

- **id:** DEP-008
- **source:** GAP-08/GAP-12/GAP-25
- **name:** Courier dispatch/returns and 2-attempt evidence
- **owner:** Ops + Courier + Owner
- **evidence:** Contract, rate card, handover/POD and second-attempt notice path
- **stage:** PRE-INTEGRATION DECISION REQUIRED
- **impact:** Fulfillment, attempted delivery and notifications
- **baseline:** No contract
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-009

- **id:** DEP-009
- **source:** GAP-09/GAP-16
- **name:** Stock capital and loss/promo budget
- **owner:** Owner + Finance
- **evidence:** Approved working-capital cap and downside budget
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** Purchasing authorization and negative-margin gating
- **baseline:** No approved budget
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-010

- **id:** DEP-010
- **source:** GAP-13
- **name:** Return eligibility windows/matrix
- **owner:** Legal + Quality + Owner
- **evidence:** Product/buyer/cause/package legal matrix
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** RMA eligibility and customer-facing policy
- **baseline:** No reviewed matrix
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-011

- **id:** DEP-011
- **source:** GAP-13/GAP-17
- **name:** Refund deadline and alternate COD payout
- **owner:** Finance + PSP + Legal
- **evidence:** Per-method legal/provider timing, secure verified recipient process
- **stage:** PRE-INTEGRATION DECISION REQUIRED
- **impact:** Refund integration, follow-up alerts
- **baseline:** Deadline not approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-012

- **id:** DEP-012
- **source:** GAP-14/GAP-29
- **name:** Expiry min remaining shelf life and warning points
- **owner:** Quality + Regulatory + Ops
- **evidence:** SKU/lot rules + threshold source + example
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** FEFO validation and expiry warnings
- **baseline:** No universal threshold approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-013

- **id:** DEP-013
- **source:** GAP-15/GAP-32
- **name:** Shared landed cost allocation and tax
- **owner:** Accounting + Owner
- **evidence:** Written allocation/tax policy with sample PO + GRN
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Cost calculations/margin dashboards
- **baseline:** Allocation open
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-014

- **id:** DEP-014
- **source:** GAP-15/GAP-11
- **name:** Independent approver for owner-drafted POs and counts
- **owner:** Owner + Finance/Ops
- **evidence:** Named reviewer/exception control and recorded proof
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** SoD operating readiness
- **baseline:** Individual not named
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-015

- **id:** DEP-015
- **source:** GAP-16/GAP-35
- **name:** Price floors and campaign loss/stacking rules
- **owner:** Owner + Finance + Product
- **evidence:** Approved thresholds or blocked changes, conflict/stacking decision
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Promotion & bundle computation
- **baseline:** Only no-loss until budget is approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-016

- **id:** DEP-016
- **source:** GAP-17 Q21/NFR-SEC-DR-01
- **name:** Backups, restore, RPO, RTO
- **owner:** Tech Lead + Security + Owner
- **evidence:** Threat/BIA/hosting assessment and reviewed restore plan
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Architecture for financial/audit recoverability
- **baseline:** Q21 UNANSWERED
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-017

- **id:** DEP-017
- **source:** GAP-17 Q21/GAP-01
- **name:** Financial/PII audit retention and privacy
- **owner:** Legal/Privacy + Security + Finance
- **evidence:** Approved records schedule, data rights and disposal model
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Storage, immutable logs, data deletion
- **baseline:** Limited admin identity engineering schedule approved only for scoped design and synthetic implementation. See [IDENTITY-02 retention](../development/IDENTITY-02_DESIGN.md#affected-dep-017-engineering-baseline--approved).
- **decision status:** Limited engineering baseline approved. Legal review and operational authorization remain open; no global schedule or compliance determination.
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-018

- **id:** DEP-018
- **source:** GAP-17
- **name:** Admin auth/2FA/recovery technical route
- **owner:** Security + Tech
- **evidence:** Threat model, chosen 2FA solution and recovery SOP
- **stage:** DESIGN APPROVED; RUNTIME/OPERATIONAL INTEGRATION OPEN
- **impact:** Financial admin access and audit logging
- **baseline:** Requirement and RFC 6238 TOTP factor approved for the pilot.
- **decision status:** First-owner provisioning, TOTP, enrollment, ordinary recovery, emergency recovery and session policy approved. Staff activation and its controlled contract scope, admin password policy and the limited retention engineering baseline are approved. Integrated design and recovery SOP approved at `9c27afea225e99b1d1566111f474d0019cd352c7` for synthetic implementation only. Implementation and operational evidence remain open. See [IDENTITY-02 design](../development/IDENTITY-02_DESIGN.md).
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-019

- **id:** DEP-019
- **source:** GAP-18/GAP-22
- **name:** Bilingual clinical/catalog terminology
- **owner:** Product + Regulatory + UX
- **evidence:** Reviewed AR/EN glossary, screens and legal copy
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** Correct language and RTL behavior
- **baseline:** Translations not reviewed
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-020

- **id:** DEP-020
- **source:** GAP-19
- **name:** Manual COD restriction review & lawful notices
- **owner:** Support + Legal + Owner
- **evidence:** Documented incident checklist, owner approval and reversibility
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** COD eligibility exception operation
- **baseline:** No numeric threshold should be inserted
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-021

- **id:** DEP-021
- **source:** GAP-20
- **name:** Staffing business hours and SLA disclosures
- **owner:** Ops + Owner
- **evidence:** Published hours and checkout/help copy
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** 24/7 order intake expectations
- **baseline:** Hours unset
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-022

- **id:** DEP-022
- **source:** GAP-21
- **name:** Customer account authentication
- **owner:** Security + Tech + Privacy
- **evidence:** Auth architecture and legal personal data fields
- **stage:** TECHNICAL DESIGN TBD
- **impact:** Sign-in requirement and buyer identity
- **baseline:** Firebase Authentication is the sole customer credential and identity provider under owner decision `DR-CUSTOMER-AUTH-001` dated 2026-12-06. Email/Password and Google, mandatory verified email, and mobile as contact/delivery only are approved. SMS/OTP and parallel Laravel customer credentials are not approved.
- **decision status:** APPROVED (design only)
- **implementation status:** IN_PROGRESS; local synthetic evidence recorded in [IDENTITY-03](../development/IDENTITY-03_DESIGN.md) and [test evidence](../development/TEST_EVIDENCE.md#identity-03-implementation-evidence)
- **gate:** CONDITIONAL

### IDENTITY-03 approved design and open integration gate

The [customer authentication design](../development/IDENTITY-03_DESIGN.md) is
The design decision is approved; this does not mean DEP-022's runtime and
operational gate is closed. Finish the incomplete authorized implementation
and obtain independent review. Actual Firebase project configuration,
authorized origins, Google OAuth/platform registration, email delivery,
provider behavior, privacy/legal/processor review, session topology and
deployment authorization remain OPEN. Isolated synthetic implementation may
proceed without closing DEP-016/017 or any deployment gate. This decision does
not close DEP-016/017/018, customer Web/Mobile runtime evidence, or deployment.

## DEP-023

- **id:** DEP-023
- **source:** GAP-23
- **name:** Restock interest consent/data & notification channel
- **owner:** Privacy + Product + Owner
- **evidence:** Signed-off consent, data minimization, contact mechanism
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Interest intake and communication
- **baseline:** No channel or retention selected
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-024

- **id:** DEP-024
- **source:** GAP-24
- **name:** Post-payment amendment feasibility
- **owner:** PSP + Courier + Finance + Support
- **evidence:** Supported partial adjustments, cutoff & SOP
- **stage:** PRE-INTEGRATION DECISION REQUIRED
- **impact:** Amendment execution after money collection
- **baseline:** Provider dependent
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-025

- **id:** DEP-025
- **source:** GAP-26
- **name:** Reorder unavailable items UX
- **owner:** Product + UX + QA
- **evidence:** User-visible delta/preservation and eligibility test scenarios
- **stage:** TECHNICAL DESIGN TBD
- **impact:** Fresh-cart review behavior
- **baseline:** Design not approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-026

- **id:** DEP-026
- **source:** GAP-28
- **name:** Mobile push platform/consent/event catalogue
- **owner:** Mobile Tech + Privacy + Product
- **evidence:** Notification permission, event truth, token handling, provider
- **stage:** PRE-INTEGRATION DECISION REQUIRED
- **impact:** Push integration and privacy
- **baseline:** FCM selected for existing optional own-order mobile status push by [DR-F13-COMMS-001](../governance/approvals/OWNER_DECISIONS_2026-12-06_COMMUNICATIONS.md). Gmail API is selected for operational email direction only; event/channel mapping not implied.
- **decision status:** PARTIALLY DECIDED — provider direction approved; platform, consent, event catalogue, token handling, privacy and actual delivery evidence OPEN.
- **implementation status:** UNVERIFIED / TODO at F13; [communications plan](../development/F13_COMMUNICATIONS_PLAN.md).
- **gate:** BLOCKING for affected integration; independent work unaffected.

## DEP-027

- **id:** DEP-027
- **source:** GAP-29
- **name:** Expiry alert cadence/acknowledgement
- **owner:** Quality + Tech + Ops
- **evidence:** Approved trigger event, dedupe and owner SOP
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Proactive alert engine
- **baseline:** No default days approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-028

- **id:** DEP-028
- **source:** GAP-31
- **name:** Delivery-area report grain & formula
- **owner:** Finance + Ops + Product
- **evidence:** Actual fee/attempt/region examples and reviewed metrics
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Dashboard aggregate logic
- **baseline:** Metric design not approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-029

- **id:** DEP-029
- **source:** GAP-32
- **name:** SKU/category margin dashboard calculation
- **owner:** Accounting + Product
- **evidence:** Finance-signed metrics, cost attribution, returns/discount data
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Analytical correctness
- **baseline:** Only GAP16 three levels approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-030

- **id:** DEP-030
- **source:** GAP-33
- **name:** Low-stock alert threshold and repeat cadence
- **owner:** Inventory + Purchasing + Owner
- **evidence:** SKU trigger policy with actual demand/lead times
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Alert generation and suppression
- **baseline:** No trigger quantity approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-031

- **id:** DEP-031
- **source:** GAP-34
- **name:** Distributor credit claim documents and financial events
- **owner:** Purchasing + Finance + Legal
- **evidence:** Actual contracts, credit note/return samples, disputed status
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Claims accounting and alerts
- **baseline:** No SLA or settlement rules
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-032

- **id:** DEP-032
- **source:** GAP-35
- **name:** Bundle composition, stock/repricing/partial return
- **owner:** Product + Finance + Quality + Owner
- **evidence:** Written bundle price, stock atomicity, refunds and conflict decisions
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Basket/promotions engine
- **baseline:** Feature inclusion only approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-033

- **id:** DEP-033
- **source:** GAP-36
- **name:** Distributor offer comparable unit & quality evidence
- **owner:** Purchasing + Quality + Finance
- **evidence:** Actual quotes, comparable packs, quality documents
- **stage:** PRE-BUILD DECISION REQUIRED
- **impact:** Supplier offer comparison design
- **baseline:** No ranking/weights approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-034

- **id:** DEP-034
- **source:** GAP-17
- **name:** Provider report extracts and settlement signoff
- **owner:** Finance + Owner + PSP/Courier
- **evidence:** Real weekly recon statements with supported proof
- **stage:** PRE-INTEGRATION DECISION REQUIRED
- **impact:** Statements/cash evidence mapping
- **baseline:** Format unavailable
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-035

- **id:** DEP-035
- **source:** GAP-12
- **name:** Payer of failed-delivery fees
- **owner:** Owner + Courier + Legal
- **evidence:** Actual courier terms and lawful customer disclosure
- **stage:** PRE-INTEGRATION DECISION REQUIRED
- **impact:** Fee/refund/charge calculation
- **baseline:** Undecided
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-036

- **id:** DEP-036
- **source:** GAP-06/GAP-23
- **name:** Products visibility/privacy / ad claims
- **owner:** Regulatory + Legal + Content
- **evidence:** Per-SKU claims rights, media and publication evidence
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** Product details/notification compliance
- **baseline:** No SKU proof
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-037

- **id:** DEP-037
- **source:** GAP-10/GAP-16
- **name:** Evidence/data measurement definitions
- **owner:** PO + Finance + Analytics
- **evidence:** Distinct-paying-buyer, delivered+paid and contribution reconciliation fixtures
- **stage:** TECHNICAL DESIGN TBD
- **impact:** Pilot reporting validation
- **baseline:** Targets fixed; formulas require validation
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** CONDITIONAL

## DEP-038

- **id:** DEP-038
- **source:** GAP-17
- **name:** Daily log review & security incident response ownership
- **owner:** Owner + Security + Ops
- **evidence:** Named reviewer, immediate escalation SOP, incident test
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** Audit monitoring readiness
- **baseline:** No operational evidence
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-039

- **id:** DEP-039
- **source:** GAP-13
- **name:** Return courier method/packing/inspection SOP
- **owner:** Quality + Ops + Courier
- **evidence:** Product-class rules and evidence of QC within 3 business days
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** RMA operations
- **baseline:** Awaiting setup
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

## DEP-040

- **id:** DEP-040
- **source:** GAP-35
- **name:** Campaign offer customer-facing legal copy/consent
- **owner:** Owner + Legal + Pricing
- **evidence:** Approved terms/targeting and documented owner review
- **stage:** PRE-LAUNCH DECISION REQUIRED
- **impact:** Promotion activation
- **baseline:** No campaign approved
- **decision status:** TBD
- **implementation status:** UNVERIFIED
- **gate:** BLOCKING

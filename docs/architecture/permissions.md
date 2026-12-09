# Shared roles and permissions

Draft role design; owner-approved financial controls remain binding. Conditional cells such as REVIEW or YES if granted are not complete authorization logic. DG-01/DG-07 remain applicable. Duplicate permission sheets were verified equal and consolidated here.

## Role_Catalog

- Role ID: R-01; Role / stakeholder: Anonymous visitor; Interface: Customer Web/Mobile; Classification: EXTERNAL; Allowed scope: Browse legally public approved catalog; may record non-binding restock interest subject to consent; Restrictions / controls: No checkout, no internal data; Source: GAP-21/GAP-23; Code: PUBLIC
- Role ID: R-02; Role / stakeholder: Registered buyer; Interface: Customer Web/Mobile; Classification: EXTERNAL; Allowed scope: Authenticate; eligible catalog, checkout, cancel window, RMA, order history/reorder; Restrictions / controls: No internal purchase/finance access; Source: GAP-06/GAP-21/GAP-26; Code: BUYER
- Role ID: R-03; Role / stakeholder: Owner / Super Admin; Interface: Super Admin; Classification: INTERNAL; Allowed scope: Owner approval for POs, pricing/discount, refunds/losses, weekly reconciliation, account roles; Restrictions / controls: Must not certify own inventory correction; role assignment to actual named staff; Source: GAP-11/GAP-14/GAP-15/GAP-16/GAP-17; Code: OWNER
- Role ID: R-04; Role / stakeholder: Purchasing operator; Interface: Super Admin; Classification: INTERNAL; Allowed scope: Draft PO and comparisons, upload distributor evidence, receive approval result; Restrictions / controls: Cannot bind distributor or approve own PO; Source: GAP-15/GAP-36; Code: PURCHASING
- Role ID: R-05; Role / stakeholder: Receiving / inventory operator; Interface: Super Admin; Classification: INTERNAL; Allowed scope: Record GRN, batches, counts, pickable stock and correction request; Restrictions / controls: Cannot approve own stock corrections; Source: GAP-14/GAP-15; Code: INVENTORY
- Role ID: R-06; Role / stakeholder: Independent stock checker; Interface: Super Admin; Classification: INTERNAL; Allowed scope: Review recount evidence and authorize/reject stock adjustment after separate maker; Restrictions / controls: Must not be correction maker; named human required; Source: GAP-14; Code: STOCK_CHECKER
- Role ID: R-07; Role / stakeholder: Quality controller; Interface: Super Admin; Classification: INTERNAL; Allowed scope: Inspection evidence, quarantine/release of received/returned stock; Restrictions / controls: Approvals restricted by product compliance matrix; no fabricated product rights; Source: GAP-13/GAP-15; Code: QC
- Role ID: R-08; Role / stakeholder: Order fulfilment operator; Interface: Super Admin; Classification: INTERNAL; Allowed scope: Pick/pack one shipment; carrier handover and exception log; Restrictions / controls: No financial signoff/refunds; Source: GAP-12/GAP-25; Code: FULFILLMENT
- Role ID: R-09; Role / stakeholder: Customer support operator; Interface: Super Admin; Classification: INTERNAL; Allowed scope: Handle cancellation outside self window, buyer-approved amendments and return intake; Restrictions / controls: No unilateral refund approval; Source: GAP-12/GAP-13/GAP-24; Code: SUPPORT
- Role ID: R-10; Role / stakeholder: Finance preparer / reconciler; Interface: Super Admin; Classification: INTERNAL; Allowed scope: Daily cash review, weekly reconciliation prep, suspense and chargeback investigation; Restrictions / controls: Cannot owner-sign final writeoff or weekly certification; Source: GAP-17; Code: FINANCE
- Role ID: R-11; Role / stakeholder: Read-only reporting analyst; Interface: Super Admin; Classification: INTERNAL; Allowed scope: View authorized owner dashboards and reconciled pilot KPIs; Restrictions / controls: No mutation, PII least privilege; Source: GAP-10/GAP-31/GAP-32; Code: REPORT_VIEWER
- Role ID: R-12; Role / stakeholder: Security / DR reviewer; Interface: Super Admin; Classification: INTERNAL; Allowed scope: Daily high-risk log review, access-recovery and DR evidence; Restrictions / controls: Backup frequency and RPO/RTO TBD; no implied approval; Source: GAP-17 Q17-21/GOV-001; Code: SECURITY
- Role ID: R-13; Role / stakeholder: External distributor (offline); Interface: NO APP LOGIN; Classification: EXTERNAL; Allowed scope: Off-platform price/quote, invoice, credit-note evidence, goods delivery; Restrictions / controls: No Supplier Dashboard or 3P offer management; Source: SCOPE/GAP-15/GAP-36; Code: NO_APP
- Role ID: R-14; Role / stakeholder: Payment provider / COD carrier; Interface: INTEGRATION ADAPTER ONLY; Classification: EXTERNAL; Allowed scope: Signed status/webhooks, payout/cash remittance and proof as contracted; Restrictions / controls: Not human user and no Super Admin access; Source: GAP-07/GAP-08/GAP-17; Code: NO_APP
- Role ID: R-15; Role / stakeholder: External accountant/legal/regulatory adviser; Interface: NO APP LOGIN BY DEFAULT; Classification: EXTERNAL; Allowed scope: Professional evidence, opinions and approved document signoff off-platform; Restrictions / controls: No automatic admin account, compliance not assumed; Source: GAP-01/GAP-03/GAP-13; Code: NO_APP

## Permissions

- Permission ID: PERM-01; Action: Browse published eligible catalog; Anonymous: YES; Buyer: YES; Owner: YES; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-21/GAP-23
- Permission ID: PERM-02; Action: Checkout payment/COD order; Anonymous: NO; Buyer: YES, per-SKU; Owner: NO; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-06/GAP-07/GAP-21
- Permission ID: PERM-03; Action: Cancel own confirmed order <=30m; Anonymous: NO; Buyer: YES; Owner: NO; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-12
- Permission ID: PERM-04; Action: Submit return/RMA request; Anonymous: NO; Buyer: YES; Owner: VIEW; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: YES; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-13
- Permission ID: PERM-05; Action: Prepare distributor quote comparison; Anonymous: NO; Buyer: NO; Owner: YES; Purchasing: YES; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: VIEW; Security reviewer: NO; External partner: NO; Source: GAP-36
- Permission ID: PERM-06; Action: Draft PO and evidence; Anonymous: NO; Buyer: NO; Owner: YES; Purchasing: YES; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-15
- Permission ID: PERM-07; Action: Approve PO before commitment; Anonymous: NO; Buyer: NO; Owner: YES ONLY; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-15
- Permission ID: PERM-08; Action: Record partial GRN / batch; Anonymous: NO; Buyer: NO; Owner: REVIEW; Purchasing: NO; Inventory: YES; Stock checker: NO; QC: YES; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-15
- Permission ID: PERM-09; Action: Approve QC release/return inspection; Anonymous: NO; Buyer: NO; Owner: REVIEW; Purchasing: NO; Inventory: RECORD; Stock checker: NO; QC: YES; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-13/GAP-15
- Permission ID: PERM-10; Action: Request stock adjustment; Anonymous: NO; Buyer: NO; Owner: REVIEW; Purchasing: NO; Inventory: YES; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-14
- Permission ID: PERM-11; Action: Second-person approve stock correction; Anonymous: NO; Buyer: NO; Owner: NO if maker; Purchasing: NO; Inventory: NO if maker; Stock checker: YES unless maker; QC: NO if maker; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-14
- Permission ID: PERM-12; Action: Approve price/promotion/bundle activation; Anonymous: NO; Buyer: NO; Owner: YES ONLY; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-16/GAP-35
- Permission ID: PERM-13; Action: Process picks/ship single dispatch; Anonymous: NO; Buyer: NO; Owner: REVIEW; Purchasing: NO; Inventory: YES if authorized; Stock checker: NO; QC: NO; Fulfilment: YES; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-25
- Permission ID: PERM-14; Action: Handle buyer-requested amendment; Anonymous: NO; Buyer: REQUEST; Owner: APPROVE when required; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: YES with assent; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-24
- Permission ID: PERM-15; Action: Record COD delivery/remittance evidence; Anonymous: NO; Buyer: NO; Owner: REVIEW; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: YES delivery; Support: NO; Finance: YES cash; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-17
- Permission ID: PERM-16; Action: Prepare daily reconciliation and suspense; Anonymous: NO; Buyer: NO; Owner: APPROVE; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: YES; Report viewer: VIEW; Security reviewer: NO; External partner: NO; Source: GAP-17 Q1-8
- Permission ID: PERM-17; Action: Approve weekly reconciliation; Anonymous: NO; Buyer: NO; Owner: YES ONLY; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: PREPARE; Report viewer: VIEW; Security reviewer: NO; External partner: NO; Source: GAP-17 Q2
- Permission ID: PERM-18; Action: Approve refund/chargeback loss/writeoff; Anonymous: NO; Buyer: NO; Owner: YES ONLY; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: PREPARE; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-13/GAP-17
- Permission ID: PERM-19; Action: View SKU/category profit dashboards; Anonymous: NO; Buyer: NO; Owner: YES; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: RESTRICTED; Report viewer: YES if granted; Security reviewer: NO; External partner: NO; Source: GAP-31/GAP-32
- Permission ID: PERM-20; Action: Inspect sensitive audit/finance access logs; Anonymous: NO; Buyer: NO; Owner: YES; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: RESTRICTED; Report viewer: NO; Security reviewer: YES; External partner: NO; Source: GAP-17 Q17-20
- Permission ID: PERM-21; Action: Grant/revoke named admin rights; Anonymous: NO; Buyer: NO; Owner: YES controlled; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: REVIEW; External partner: NO; Source: GAP-17
- Permission ID: PERM-22; Action: Customer purchase analytics page; Anonymous: NO; Buyer: NO; Owner: EXCLUDED; Purchasing: NO; Inventory: NO; Stock checker: NO; QC: NO; Fulfilment: NO; Support: NO; Finance: NO; Report viewer: NO; Security reviewer: NO; External partner: NO; Source: GAP-37

## RACI

- ID: RACI-01; Decision / process: Legal/tax sale readiness; Owner: A; Purchasing: C; Inventory: -; Independent checker: -; Quality: -; Finance: C; Support: -; External party: External counsel/accountant; Critical gate: PRE-LAUNCH
- ID: RACI-02; Decision / process: Product permit × buyer eligibility; Owner: A; Purchasing: C; Inventory: C; Independent checker: -; Quality: R; Finance: C; Support: -; External party: Regulatory adviser; Critical gate: PRE-BUILD for policy, PRE-LAUNCH for evidence
- ID: RACI-03; Decision / process: Distributor quotation and PO; Owner: A; Purchasing: R; Inventory: C; Independent checker: -; Quality: C; Finance: C; Support: -; External party: Distributor offline; Critical gate: PO must preapprove
- ID: RACI-04; Decision / process: GRN and stock release; Owner: A; Purchasing: C; Inventory: R; Independent checker: -; Quality: R; Finance: C; Support: -; External party: Distributor offline; Critical gate: Reject QC held stock
- ID: RACI-05; Decision / process: Stock correction; Owner: A (not maker); Purchasing: -; Inventory: R (maker); Independent checker: A/R separate checker; Quality: C; Finance: -; Support: -; External party: -; Critical gate: Second human required
- ID: RACI-06; Decision / process: Order dispatch/returns; Owner: A; Purchasing: -; Inventory: C; Independent checker: -; Quality: R for returns QC; Finance: -; Support: R support; External party: Carrier; Critical gate: One shipment
- ID: RACI-07; Decision / process: Daily/weekly reconciliation; Owner: A weekly; Purchasing: -; Inventory: -; Independent checker: -; Quality: -; Finance: R daily/weekly prep; Support: -; External party: PSP/carrier evidence; Critical gate: Owner signoff
- ID: RACI-08; Decision / process: Refund and losses; Owner: A only; Purchasing: -; Inventory: -; Independent checker: -; Quality: C; Finance: R prepare; Support: R intake; External party: Payment provider; Critical gate: Owner signoff
- ID: RACI-09; Decision / process: Security/restore check; Owner: A; Purchasing: -; Inventory: -; Independent checker: -; Quality: -; Finance: C; Support: -; External party: Third-party hosting TBD; Critical gate: GAP17 Q21 TBD
- ID: RACI-10; Decision / process: Pilot contribution and KPIs; Owner: A; Purchasing: C; Inventory: C; Independent checker: -; Quality: C; Finance: R finance; Support: C; External party: Accountant; Critical gate: Fixed-cost separate

## SoD_Controls

- Control ID: SOD-01; Activity: Inventory stock adjustments; Preparer: Inventory maker; Approval / verifier: Independent checker OTHER HUMAN; Nonnegotiable evidence: No self-certification even small-value corrections; Source: GAP-14; Timing: PRE-LAUNCH DECISION REQUIRED; Dependency: DEP-014
- Control ID: SOD-02; Activity: Purchase orders; Preparer: Purchasing/owner drafts; Approval / verifier: Owner approves before commitment; Nonnegotiable evidence: Owner-authored PO still needs approval record and review of data; Source: GAP-15; Timing: PRE-BUILD DECISION REQUIRED; Dependency: DEP-014 / DEP-004 (cost allocation separately DEP-013)
- Control ID: SOD-03; Activity: Pricing and campaigns; Preparer: Operator drafts; Approval / verifier: Owner approves; Nonnegotiable evidence: Approval before live price/discount/bundle; Source: GAP-16/GAP-35; Timing: PRE-BUILD DECISION REQUIRED; Dependency: DEP-015 / DEP-032 / DEP-040
- Control ID: SOD-04; Activity: Refunds / writeoff; Preparer: Support/finance prepare; Approval / verifier: Owner approves; Nonnegotiable evidence: Settlement proof and no duplicate pay; Source: GAP-17; Timing: PRE-INTEGRATION DECISION REQUIRED; Dependency: DEP-006
- Control ID: SOD-05; Activity: Daily vs weekly reconciliation; Preparer: Finance prepares daily & weekly; Approval / verifier: Owner weekly verifies; Nonnegotiable evidence: Independent cash access when practical; Source: GAP-17 Q1-3; Timing: PRE-LAUNCH DECISION REQUIRED; Dependency: DEP-014
- Control ID: SOD-06; Activity: Security logs and access; Preparer: Authorized human; Approval / verifier: Owner/security reviewer; Nonnegotiable evidence: 2FA all finance access, daily sensitive access log review; Source: GAP-17 Q17-20; Timing: TECHNICAL DESIGN TBD; Dependency: DEP-017
- Control ID: SOD-07; Activity: Distributors; Preparer: No internal account; Approval / verifier: Evidence uploaded by team; Nonnegotiable evidence: Never create Supplier Dashboard or 3P payout ledger; Source: SCOPE; Timing: CAN BE DEFERRED; Dependency: -

## App_Access

- App / service: Customer Web; Role: Guest / signed-in buyer; Mode: PUBLIC + BUYER; Authentication rule: Authenticated before checkout; Implementation gate: SKU-specific eligibility policy needed; Source: GAP-21/GAP-06
- App / service: Customer Mobile; Role: Guest / signed-in buyer; Mode: PUBLIC + BUYER; Authentication rule: Authenticated before checkout; optional push preferences; Implementation gate: Push integration TBD; Source: GAP-21/GAP-28
- App / service: Super Admin; Role: Named internal owner + 2–3 staff functional hats; Mode: INTERNAL; Authentication rule: Named user + 2FA for all finance access; least privilege; Implementation gate: Owner-approved role mapping; Source: GAP-11/GAP-17
- App / service: Distributor/PSP/courier; Role: External evidence or adapter; Mode: NO APPLICATION LOGIN; Authentication rule: Contract-based API auth / documents; Implementation gate: Partner selection required; Source: SCOPE/GAP-07/GAP-08

## Complaint permission boundary

F12's minimum intake/tracking contract requires customer ownership checks and explicitly granted staff access; the existing SUPPORT role does not imply final complaint assignment, closure, reopening or escalation powers. These remain CS-01. No complaint transition grants cancellation, refund, QC release, writeoff or approval rights. Those actions use the existing domain permissions. Corrected SOD dependency references above supersede source-sheet mislinks; original cells remain preserved in the frozen permission workbook.

## F07 Stage 1 synthetic procurement capabilities (DR-F07-PROC-001)

The capability projection enumerates F07-006/007/008/009 and F14-034/035/036 individually. Each operation requires its exact operation capability and source `PERM-05`; every F-class request also requires current session finance MFA. No role-name or owner wildcard applies, and no production assignment or grant seed is authorized. Quote reads return cost only to the authorized F projection. Evidence staging/content additionally checks the exact bound parent and its F07-002 or F07-007 read capability; unbound or foreign evidence returns no content. Supplying initial typed terms/quality evidence on the existing distributor/quote commands additionally requires the evidence operation capability and current finance MFA; the existing null-evidence distributor A-class path remains unchanged. F07-005 is absent/default-deny. Catalog F14-022/023/024 grants remain catalog-only and confer no procurement access. Named test fixture capabilities are synthetic verification only; business role assignment remains unapproved.

## IDENTITY-03 customer boundary

Firebase establishes customer identity; Laravel remains authoritative for
active status, ownership, buyer eligibility and every permission. Only an
active mapped customer with verified email and a complete local profile may
enter protected customer business flows, subject to existing checkout and
restricted-product rules. Anonymous, unverified, incomplete, disabled, stale,
revoked or provider-unverifiable identities receive no protected access.
Customer tokens/cookies never map to an AdminUser, and no admin role is inferred
from Firebase claims. PERM-21 and F14-API-013 remain unchanged/gated.


## F02 draft management — approved owner scope (2026-12-07)

[DR-F02-DRAFT-001](../governance/approvals/OWNER_DECISIONS_2026-12-07_CATALOG_DRAFT.md) authorizes only the named OWNER for F02 draft-specific operation grants 007..015, 018, 020..023 and catalog-scoped evidence operations F14-API-022..024 if their prerequisites are satisfied. No grant to staff, no wildcard, no production grant activation, no legal/document review approval or publish/unpublish/eligibility activation authority. S04-G01 implementation evidence and F14-API-013 remain open. Exact capability projection and implementation are subject to the [draft design review](../development/F02_DRAFT_CATALOG_DESIGN_PROPOSED.md).


DR-F02-DRAFT-002 approves the integrated technical mapping, including the conditional F02-API-026 private preview read grant and scoped AdminSession catalog_draft_access projection. Register the technical addition and seed only implemented, authorized synthetic operation grants. No live grant activation or F14-API-013 authorization; runtime verification remains open.

Stage B adds synthetic owner-only grants for F02-API-018/020/021/026 and scoped F14-API-022/023/024. The F14 routes only accept/read/download `catalog_product_evidence`; no generic document grant exists. The migration upgrades the owner role with current user/owner/assignment locks, increments auth_version and revokes sessions when the permission set changes. No staff or production grant is added; policy-blocked 015 and 022/023 remain absent.
## F02-DRAFT-01 — synthetic grant application

The approved synthetic owner receives explicit operation grants F02-API-007..014 through clean bootstrap and an additive upgrade seed. The capability projection enumerates exact operation IDs and does not infer wildcard access from owner role codes. No staff grant is added. Grant changes preserve the identity version/session invalidation/audit rules. Stage B operation grants are not seeded because the related functionality is deferred. This is local synthetic implementation evidence only; S04-G01 and other operational grant evidence remain OPEN.

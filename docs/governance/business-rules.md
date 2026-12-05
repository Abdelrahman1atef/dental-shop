# Detailed business governance

The feature rules are compact domain specifications. Their original approved qualifications remain binding in the [v39 decision register](evidence-v39/01_scope_and_approved_decisions.md), [financial Q1–Q20 decisions](evidence-v39/03_gap17_financial_reconciliation_and_next_question.md), and [latest owner addenda](authority.md). These are required business evidence, not visual design inputs. Read the decision sections referenced by the assigned feature. [Clause index](clause-index.json) gives stable file/line/text/hash and feature consumers so that detailed clauses are not lost behind a GAP number.

## Controlling overrides and interpretations

- GAP-14's historical second COD confirmation and 24-hour non-confirmation expiry are superseded by DR-GAP14-COD-001. Successful Checkout alone confirms, reserves, locks price and starts 30 minutes. Online holds remain 15 minutes.
- DR-C02-CONTACT-001 requires Egyptian mobile and makes email optional; it grants neither OTP/provider selection nor marketing consent. Restricted SKU evidence remains separate.
- GAP-17 Q1–Q20 remain approved in full. Q21 is unanswered; GOV-001 approves its Security/DR classification only.
- DR-CLOSE-001 fixes single seller 1P scope; DR-CLOSE-002 transfers triaged actions, without approving implementation or launch.
- The latest owner instruction supersedes every prior visual baseline, screen count, design system and generation instruction. Functional obligations survive.

## Shared approval and exception rules

The tables below retain source detail. References in imported cells are evidence aliases; [contract corrections](../architecture/contracts.md#contract-aliases-and-reference-corrections) give maintained owners. Draft role/technical wording remains draft.

## Approval Gates

- **Gate ID:** AP-01; **Operation:** PO precommit; **Approver:** Owner; **Condition:** Purchase drafts must not bind distributor before approval; **Required evidence:** PO snapshot + owner timestamp; **Source:** GAP-15; **FR:** FR-PUR-001; **Test:** TC-FR-PUR-001 (source: workbook `Approval_Gates`, row 2).
- **Gate ID:** AP-02; **Operation:** Stock correction; **Approver:** Independent human other than maker; **Condition:** All values, not only material adjustments; **Required evidence:** Count/recount; original/corrected qty; maker + second signature; **Source:** GAP-14; **FR:** FR-INV-003; **Test:** TC-FR-INV-003 (source: workbook `Approval_Gates`, row 3).
- **Gate ID:** AP-03; **Operation:** Price adjustment; **Approver:** Owner; **Condition:** New price/discount; 1P SKU only; **Required evidence:** Cost snapshot, approval, effective time; **Source:** GAP-16; **FR:** FR-PRC-001; **Test:** TC-FR-PRC-001 (source: workbook `Approval_Gates`, row 4).
- **Gate ID:** AP-04; **Operation:** Below-cost sale; **Approver:** Owner + approved numeric loss budget; **Condition:** Never automatically activated; **Required evidence:** Budget record, loss estimate, explicit signoff; **Source:** GAP-16; **FR:** FR-PRC-002; **Test:** TC-FR-PRC-002 (source: workbook `Approval_Gates`, row 5).
- **Gate ID:** AP-05; **Operation:** Refund; **Approver:** Owner; **Condition:** No refund completed without provider/transfer proof; **Required evidence:** Original order, amount, paid reference, QC decision; **Source:** GAP-13/GAP-17; **FR:** FR-PAY-003; **Test:** TC-FR-PAY-003 (source: workbook `Approval_Gates`, row 6).
- **Gate ID:** AP-06; **Operation:** Write-off / loss; **Approver:** Owner; **Condition:** Investigation before writeoff; **Required evidence:** Variance history, amount, evidence; **Source:** GAP-17 Q3; **FR:** FR-PAY-006; **Test:** TC-FR-PAY-006 (source: workbook `Approval_Gates`, row 7).
- **Gate ID:** AP-07; **Operation:** Weekly reconciliation; **Approver:** Owner; **Condition:** Staff prepares; owner reviews; **Required evidence:** Gross-fee-net matching and open variances; **Source:** GAP-17 Q1-2; **FR:** FR-PAY-006; **Test:** TC-FR-PAY-006 (source: workbook `Approval_Gates`, row 8).
- **Gate ID:** AP-08; **Operation:** Campaign/bundle activation; **Approver:** Owner after legal/finance policy; **Condition:** Activate only after composition, stacking, eligibility and returns agreed; **Required evidence:** Versioned policy; price snapshot; UAT; **Source:** GAP-35; **FR:** FR-CMP-001; **Test:** TC-FR-CMP-001 (source: workbook `Approval_Gates`, row 9).
- **Gate ID:** AP-09; **Operation:** Distributor claim credit; **Approver:** Owner/finance as required; **Condition:** Credit cannot be assumed earned until evidence; **Required evidence:** Claim/credit/debit original ref; **Source:** GAP-34; **FR:** FR-PUR-005; **Test:** TC-FR-PUR-005 (source: workbook `Approval_Gates`, row 10).
- **Gate ID:** AP-10; **Operation:** Role grants/revocation; **Approver:** Owner, logged; **Condition:** No shared admin account; **Required evidence:** Named identity, least privilege, audit; **Source:** GAP-17; **FR:** FR-SEC-001; **Test:** TC-FR-SEC-001 (source: workbook `Approval_Gates`, row 11).

## Policy Exceptions

- **ID:** EX-01; **Policy exception:** QC hold / restricted SKU; **Disallowed behavior:** Selling unknown permitted goods; **Resolution / unknown:** Legal SKU×buyer validation; **Source:** GAP-03/GAP-06; **Dependency:** DEP-002 (source: workbook `Policy_Exceptions`, row 2).
- **ID:** EX-02; **Policy exception:** Online payment late callback; **Disallowed behavior:** Auto-release paid stock / double sale; **Resolution / unknown:** Verified provider query and safe conflict resolution; **Source:** GAP-14/GAP-17; **Dependency:** DEP-006 (source: workbook `Policy_Exceptions`, row 3).
- **ID:** EX-03; **Policy exception:** Legacy second COD confirmation / 24h missing-confirmation expiry (superseded); **Disallowed behavior:** Requiring customer to confirm COD twice or expiring/releasing COD inventory after 24h solely because second confirmation absent; **Resolution / unknown:** One successful COD Checkout confirms the order; normal lawful cancellations remain separate; **Source:** DR-GAP14-COD-001/GAP-14; **Dependency:** NONE for removed 24h second-confirmation expiry (source: workbook `Policy_Exceptions`, row 4).
- **ID:** EX-04; **Policy exception:** Order amendment after handover; **Disallowed behavior:** Silent item/price/address replacement; **Resolution / unknown:** Support handling only before handover + buyer assent; **Source:** GAP-24; **Dependency:** DEP-014 (source: workbook `Policy_Exceptions`, row 5).
- **ID:** EX-05; **Policy exception:** Shipment short pick; **Disallowed behavior:** Partial shipment; **Resolution / unknown:** Block dispatch or buyer-approved order cancellation route; **Source:** GAP-25; **Dependency:** DEP-008 (source: workbook `Policy_Exceptions`, row 6).
- **ID:** EX-06; **Policy exception:** Stock correction initiated by owner; **Disallowed behavior:** Owner approves own request; **Resolution / unknown:** Named independent second person; **Source:** GAP-14; **Dependency:** DEP-012 (source: workbook `Policy_Exceptions`, row 7).
- **ID:** EX-07; **Policy exception:** Distributor quoted free freight; **Disallowed behavior:** Implied zero landed costs; **Resolution / unknown:** Cost allocation agreed with accountant; **Source:** GAP-15; **Dependency:** DEP-013 (source: workbook `Policy_Exceptions`, row 8).
- **ID:** EX-08; **Policy exception:** Lost parcel / COD refused; **Disallowed behavior:** Cash collected without evidence; **Resolution / unknown:** Courier claim vs COD receivable separate; **Source:** GAP-08/GAP-17; **Dependency:** DEP-007 (source: workbook `Policy_Exceptions`, row 9).
- **ID:** EX-09; **Policy exception:** Returned clinical/sterile item; **Disallowed behavior:** Universal restockable assumption; **Resolution / unknown:** Product-specific legal return disposition; **Source:** GAP-13; **Dependency:** DEP-010 (source: workbook `Policy_Exceptions`, row 10).
- **ID:** EX-10; **Policy exception:** Promotion below cost/stack; **Disallowed behavior:** Activate attractive but unapproved campaign; **Resolution / unknown:** Draft only until approved loss cap and stacking policy; **Source:** GAP-16/GAP-35; **Dependency:** DEP-027 (source: workbook `Policy_Exceptions`, row 11).
- **ID:** EX-11; **Policy exception:** Customer analytics report; **Disallowed behavior:** Add personal spend graph to Web; **Resolution / unknown:** Explicit excluded per GAP37; **Source:** GAP-37; **Dependency:** - (source: workbook `Policy_Exceptions`, row 12).

## Vocabulary

- **Term:** 1P; **Strict project definition:** Single company is seller/merchant of record and inventory owner; **Source:** SCOPE; **Implementation note:** Vendor sourcing is offline (source: workbook `Vocabulary`, row 2).
- **Term:** Distributor; **Strict project definition:** Upstream supplier to business, not platform seller; **Source:** GAP-15; **Implementation note:** No external portal (source: workbook `Vocabulary`, row 3).
- **Term:** Buyer; **Strict project definition:** Customer with credentials; purchase rights per SKU×category matrix; **Source:** GAP-06/GAP-21; **Implementation note:** No guest checkout (source: workbook `Vocabulary`, row 4).
- **Term:** Sold / delivered-paid order; **Strict project definition:** Order actually delivered with funds collected/verified; **Source:** GAP-10/GAP-17; **Implementation note:** Do not treat COD delivered as automatically paid (source: workbook `Vocabulary`, row 5).
- **Term:** Order contribution; **Strict project definition:** Order revenue minus variable direct/allocated costs; **Source:** GAP-16; **Implementation note:** Fixed overhead separately measured (source: workbook `Vocabulary`, row 6).
- **Term:** FEFO; **Strict project definition:** First-expiring eligible lot first, subject to minimum shelf-life; **Source:** GAP-14; **Implementation note:** Category floor TBD (source: workbook `Vocabulary`, row 7).
- **Term:** Approval; **Strict project definition:** Named authorized signoff recorded before action; **Source:** GAP-14/GAP-15; **Implementation note:** Maker/checker separation (source: workbook `Vocabulary`, row 8).
- **Term:** Restock interest; **Strict project definition:** Non-binding expression of interest; not order/preorder; **Source:** GAP-23; **Implementation note:** No reservation/payment (source: workbook `Vocabulary`, row 9).
- **Term:** Draft bundle; **Strict project definition:** Owner-managed candidate campaign bundle; **Source:** GAP-35; **Implementation note:** Terms require prebuild validation (source: workbook `Vocabulary`, row 10).

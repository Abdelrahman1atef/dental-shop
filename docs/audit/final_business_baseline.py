"""Finalize documentation only. Originals and application source remain unchanged."""
from pathlib import Path
import collections, hashlib, json, re, zipfile, xml.etree.ElementTree as ET

R = Path(__file__).resolve().parents[1]
OUT = R.parent / 'output/documentation'
OUT.mkdir(parents=True, exist_ok=True)
def read(p): return p.read_text(encoding='utf-8-sig')
def write(p, text):
    p.parent.mkdir(parents=True, exist_ok=True)
    p.write_text(text.rstrip() + '\n', encoding='utf-8')
def js(p, obj): write(p, json.dumps(obj, ensure_ascii=False, indent=2))
def sha(data): return hashlib.sha256(data).hexdigest()

model = json.loads(read(R/'architecture/supporting/model.json'))
cells = json.loads(read(R/'audit/workbook-cells.json'))
ownership = json.loads(read(R/'audit/requirement-ownership.json'))
recovery = zipfile.ZipFile(R/'archive/consolidation-recovery.zip')
srs_path = next(n for n in recovery.namelist() if '/Development_Documentation_v1_1/04_Software_' in n)
srs_bytes = recovery.read(srs_path)
srs = srs_bytes.decode('utf-8-sig')
original_srs = R/'architecture/supporting/04_Software_Requirements_Specification_SOURCE.md'
if not original_srs.exists(): original_srs.write_bytes(srs_bytes)

# Preserve the starting documentation and every available historical visual payload.
before = R/'archive/business-baseline-input-snapshot.zip'
if not before.exists():
    with zipfile.ZipFile(before, 'w', zipfile.ZIP_DEFLATED) as z:
        for p in sorted(R.rglob('*')):
            if p.is_file() and 'archive' not in p.relative_to(R).parts:
                z.write(p, 'docs/'+p.relative_to(R).as_posix())

def table_rows(source, sheet):
    rows = cells[next(k for k in cells if k.endswith(source))][sheet]
    headers = {re.sub(r'\d+$', '', k):v for k,v in rows[0].items()}
    return [(int(re.search(r'\d+$', next(iter(row))).group()),
             {headers.get(re.sub(r'\d+$','',k),k):v for k,v in row.items()}) for row in rows[1:]]

nfr_section = srs.split('## 7. Non-functional candidate requirements and security posture',1)[1].split('## 8.',1)[0]
write(R/'architecture/non-functional.md', '''# Non-functional requirements

Recovered from Development Documentation v1.1 SRS §7, preserved below without promoting draft criteria to business approvals. Applies to all 14 features; F13 owns localization behavior and F14 owns cross-cutting security/recovery coordination. Relevant domain owners retain the operational obligations.

'''+nfr_section+'''
## Verification obligations

| Requirement | Evidence needed; current result |
|---|---|
| NFR-SEC-01 | Transport, secret exposure and least-privilege checks; NOT RUN |
| NFR-SEC-02 | Financial-access 2FA denial, individual attribution and recovery tests; NOT RUN |
| NFR-SEC-03 | Correction linkage, daily review and immediate escalation records; NOT RUN |
| NFR-SEC-DR-01 | Threat/BIA assessment SEC-DR-E01–E06 and representative ledger/audit restore evidence; NOT VERIFIED |
| NFR-REL-01 | Retry, duplicate, race, out-of-order and unknown-result contract tests; NOT RUN |
| NFR-LOC-01 | AR/EN parity, RTL/LTR, product units, error and accessibility review; NOT RUN |
| NFR-PERF-01 | Workload/capacity study before measurable acceptance targets; TBD |
| NFR-DATA-01 | Data map, courier disclosures, rights/retention/region review; NOT VERIFIED |
| NFR-OPS-01 | Named staff and operating evidence for all approved cadences; NOT VERIFIED |

No performance SLA, accessibility metric, retention duration, backup frequency, RPO/RTO, hosting region or provider is approved by this restoration. Recovery assessment and candidate checks remain in [the detailed Security/DR work item](../governance/evidence-v39/06_NFR_SEC_DR_01_WORKING.md). Q21 remains unanswered. [Original SRS](supporting/04_Software_Requirements_Specification_SOURCE.md) is frozen evidence, not a second maintained baseline.
''')

# Stable clause index: every substantive paragraph/bullet retained verbatim in immutable governance.
gov = R/'governance/evidence-v39/01_scope_and_approved_decisions.md'
gov_lines = read(gov).splitlines()
heads = [(i, line) for i,line in enumerate(gov_lines) if line.startswith('## ')]
clauses = []
for j,(start, heading) in enumerate(heads):
    end = heads[j+1][0] if j+1<len(heads) else len(gov_lines)
    match = re.match(r'## (GAP-\d+|GOV-001|0\.)', heading)
    if not match: continue
    key = 'SCOPE' if match[1]=='0.' else match[1]
    for k in range(start+1,end):
        line=gov_lines[k].strip()
        if not line or line.startswith('**الحالة:'): continue
        clauses.append({'id':f'{key}:L{k+1}', 'decision':key, 'path':gov.relative_to(R).as_posix(),
                        'line':k+1, 'text':gov_lines[k], 'sha256':sha(gov_lines[k].encode('utf-8')),
                        'authority':'v39; latest owner addenda override conflicts'})

gap_features = {
 1:[3,8,14],2:[6],3:[1,2,6,7],4:[3,5],5:[7],6:[1,2,3],7:[3,8],8:[5,8],9:[7,10],10:[11],11:[7,14],
 12:[4,5,12,13],13:[9,12],14:[2,3,6],15:[6,7],16:[10,11],17:[8,9,14],18:[13],19:[5,12],20:[3,12],
 21:[1,3],22:[13],23:[2],24:[4,12],25:[4,5],26:[4],27:[1],28:[13],29:[6],30:[3],31:[11],32:[11],33:[6],34:[9],35:[10],36:[7],37:[11]}
for c in clauses:
    c['consumers'] = [f'F{i:02}' for i in (gap_features.get(int(c['decision'][4:]),[]) if c['decision'].startswith('GAP-') else range(1,15))]
js(R/'governance/clause-index.json',clauses)
write(R/'governance/business-rules.md', '''# Detailed business governance

The feature rules are compact domain specifications. Their original approved qualifications remain binding in the [v39 decision register](evidence-v39/01_scope_and_approved_decisions.md), [financial Q1–Q20 decisions](evidence-v39/03_gap17_financial_reconciliation_and_next_question.md), and [latest owner addenda](authority.md). These are required business evidence, not visual design inputs. Read the decision sections referenced by the assigned feature. [Clause index](clause-index.json) gives stable file/line/text/hash and feature consumers so that detailed clauses are not lost behind a GAP number.

## Controlling overrides and interpretations

- GAP-14's historical second COD confirmation and 24-hour non-confirmation expiry are superseded by DR-GAP14-COD-001. Successful Checkout alone confirms, reserves, locks price and starts 30 minutes. Online holds remain 15 minutes.
- DR-C02-CONTACT-001 requires Egyptian mobile and makes email optional; it grants neither OTP/provider selection nor marketing consent. Restricted SKU evidence remains separate.
- GAP-17 Q1–Q20 remain approved in full. Q21 is unanswered; GOV-001 approves its Security/DR classification only.
- DR-CLOSE-001 fixes single seller 1P scope; DR-CLOSE-002 transfers triaged actions, without approving implementation or launch.
- The latest owner instruction supersedes every prior visual baseline, screen count, design system and generation instruction. Functional obligations survive.

## Shared approval and exception rules

The tables below retain source detail. References in imported cells are evidence aliases; [contract corrections](../architecture/contracts.md#contract-aliases-and-reference-corrections) give maintained owners. Draft role/technical wording remains draft.
''')
with (R/'governance/business-rules.md').open('a',encoding='utf-8') as f:
    for sheet in ('Approval_Gates','Policy_Exceptions','Vocabulary'):
        f.write('\n## '+sheet.replace('_',' ')+'\n\n')
        for rownum,row in table_rows('05_Business_Rules_and_Permissions.xlsx',sheet):
            f.write('- '+ '; '.join(f'**{k}:** {v}' for k,v in row.items())+f' (source: workbook `{sheet}`, row {rownum}).\n')

# Bring SRS functional guardrails into a maintained shared contract, without any visual plan.
invariants = srs.split('## 4. Domain invariants and transaction guardrails',1)[1].split('## Order and related state model',1)[0]
state_model = srs.split('## Order and related state model — draft technical abstraction',1)[1].split('## 5.',1)[0]
workflow_table = srs.split('## 5. End-to-end workflow contracts',1)[1].split('## 6.',1)[0]
contract = '''# Shared functional and technical contracts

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
'''+invariants+'''
## Shared lifecycle axes
'''+state_model+'''
The arrows express candidate paths, not unrestricted state updates. Domain transition tables below each feature define the trigger, authorization, guard, effect and exception. Correction: a rejected stock adjustment never posts; only APPROVED → POSTED is valid. Order cancellation does not mark a refund complete. Delivered does not prove company receipt. RTS does not release stock without return/QC evidence. Event handlers must reject invalid prior state, unauthorized actor, stale version and duplicate execution with side effects.

## Complete workflow contracts
'''+workflow_table+'''
| WF-10 Account/contact | Browse → authenticated eligible buyer | Egyptian mobile required, email optional; validate and store contact; authenticate; evaluate SKU eligibility separately | No OTP/provider implied; account recovery/privacy require DEP-022/017 | Missing/invalid mobile, duplicate identity, recovery and unauthorized evidence access |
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
'''
write(R/'architecture/contracts.md',contract)

# Feature-specific functional summaries and complete guarded operation contracts.
# Tuple: purpose; actors; workflow; transitions (from/to, actor/trigger, guards/effects, exceptions); UI.
details = {
1: ('Identify buyers and permit purchases only where the SKU-specific evidence allows; public browse remains lawful-only.',
    'Anonymous visitor browses; buyer manages own account; authorized compliance reviewer checks evidence. Staff receive no buyer impersonation right.',
    'WF-01 discovery consumes F02; WF-10 registration/sign-in collects Egyptian mobile and optional email, then checks per-SKU eligibility before F03 checkout.',
    [('Unauthenticated → authenticated','Buyer signs in','Valid session; no guest order; separate eligibility check','Failed/revoked session blocks checkout'),('Evidence missing → reviewed → eligible/ineligible','Authorized reviewer records evidence','SKU×buyer matrix and validity required; log reviewer','Expired/missing evidence denies restricted SKU; no inferred professional status'),('Active access → revoked/disabled','Authorized account/security action','Enforce revocation on protected operation; retain audit attribution','Recovery/duplicate identity mechanism is DEP-022; no assumed OTP')],
    'Present required mobile, optional email and actionable validation; show sign-in and eligibility restrictions without exposing private evidence. Preserve entries and business values across AR/EN.'),
2: ('Expose only lawful, quality-released company catalog with accurate pack/variant and nonbinding restock interest.',
    'Visitor/buyer browses; authorized catalog/QC roles prepare and review. Creation/edit/review/publication grants remain DG-01.',
    'WF-01 search/select pack and variant → inspect eligibility/availability → cart or nonbinding interest. WF-04 product evidence/QC precedes publication.',
    [('Draft → compliance review → QC released → published','Authorized catalogue/QC reviewers','Legal product evidence, QC and approved price; owner price approval separate','Missing proof or hold prevents publication; DG-01 blocks final publication permissions'),('Published/in stock → published/out of stock','Inventory update','Retain lawful visibility; disable buy/reservation','Never take payment/preorder from restock interest'),('Interest absent → recorded','Permitted user gives reviewed consent','Record SKU and minimal contact separately from order/stock','Consent/channel/retention DEP-023 unresolved; no unsolicited message')],
    'Search name/category/shade/pack; disclose unit, variant, price, applicable shelf-life/restrictions. Differentiate unavailable and quality-held goods, and label interest nonbinding.'),
3: ('Turn an eligible cart into one accurate order with explicit price assent, per-order address and safe payment/stock handling.',
    'Signed-in eligible buyer confirms; inventory/PSP adapters verify server-side; finance resolves money exceptions.',
    'WF-02 → validate identity, SKU/stock, address and current total → buyer accepts changes → online 15-minute hold/immediate charge or WF-11 one-step COD → confirmed order/explicit exception. Intake is 24/7; fulfillment hours are separate.',
    [('Cart → COD confirmed','Buyer successful Checkout','One atomic order/reservation/price snapshot; 30-minute clock starts once','Retry returns same result; no second confirmation or 24-hour missing-confirmation expiry'),('Validated cart → online held → paid/confirmed','Buyer and verified PSP event','15-minute hold, immediate charge, idempotency and sufficient eligible stock','Unknown charge/expired hold routed to F08; no assumed stock or blind retry'),('Held → expired pending verification → released/exception','Server clock and PSP query','Check payment before release; serialize reservation changes','Late success requires stock/price recheck and buyer assent or owner-approved refund'),('Stale price → reacceptance required → eligible cart','Buyer explicitly accepts new total','Show changed components before committing','No silent repricing or automatic charge')],
    'Show stock, total components, address validation, actual available payment choices, price changes, pending/failed/unknown payment and confirmation number. No saved address profiles; do not imply SLA or delivery coverage approval.'),
4: ('Track the buyer order, rightful cancellation, human-reviewed amendments and fresh-cart reorder.',
    'Buyer views own orders/cancels in window; support reviews later cancellation and amendments; finance/owner authorize financial effects.',
    'WF-02 order history/detail → self-cancel or support request; WF-03 amendment before carrier custody with buyer assent; reorder copies candidates to a fresh F03 cart.',
    [('Confirmed → cancelled','Buyer at or before 30 minutes','Use confirmation time; COD confirmation is successful Checkout; release stock through controlled transaction','After 30 minutes enter support review; cancellation is not refund completion'),('Amendment requested → buyer assent → approval → applied/rejected','Support with buyer and applicable finance/owner approval','Only before carrier handover; audit old/new items, quantities, address, totals','Post-handover change denied/routed for support; no silent substitution; provider DEP-024'),('Short pick → human review','Operations/support','Pause dispatch, record buyer contact; require approved resolution','DG-02: no invented timeout, partial dispatch, substitution or automatic cancellation/refund'),('Order history → new cart','Buyer requests reorder','Current pack, price, stock and eligibility revalidated; new confirmation needed','Unavailable items flagged; no old price promise or charge')],
    'Show separate order/payment/shipment/refund statuses, timestamps, cancellation boundary, case references and amendment assent. Reorder must disclose differences.'),
5: ('Ship each accepted order in one consolidated handover and record delivery attempts, evidence and COD refusal review.',
    'Fulfillment/inventory pick and hand over; carrier supplies evidence; support contacts buyer; owner alone decides reversible COD restriction.',
    'WF-03 confirmed order → FEFO pick all lines → pack → one carrier handover → attempt one → notified attempt two if needed → delivered or RTS. Carrier cash is consumed by F08 separately.',
    [('Confirmed → picked → packed → handed over','Authorized fulfillment','All accepted lines and eligible lots validated; one consignment','Short pick/invalid lot pauses handover, DG-02; no split shipment'),('Attempt 1 failed → attempt 2','Carrier/operations','Recorded customer notification BEFORE attempt 2; objective evidence and attempt count','Missing notice blocks second attempt; reject attempt 3'),('Attempts → delivered / two failures → RTS','Verified carrier/operations evidence','Retain POD/failure reasons, custody and tracking','RTS not saleable stock before QC; no assumed fee payer DEP-035'),('Repeated unjustified refusal → review → owner decision/reversal','Support investigates; owner decides','Case-specific, documented and reversible; justified refusal excluded','No numeric automatic ban or unilateral staff restriction')],
    'Show all-line readiness, lot warnings, custody/attempt evidence, notice prerequisite, failure reasons and RTS. Keep delivery and money receipt separate.'),
6: ('Receive, inspect, allocate and count physical stock without selling held, expired or unsupported goods.',
    'Receiving/inventory record actual stock; QC controls quality release; independent named checker authorizes every adjustment.',
    'WF-04 PO receipt/partial GRN → lot/QC → eligible stock → FEFO pick; weekly physical count → recount → independent correction. Near-expiry and low-stock warnings feed internal action.',
    [('Actual receipt → uninspected → QC pass/quarantine/reject','Receiving and QC','Record actual quantities, lot/expiry/source; systemic quality issue holds consignment','No pre-QC sale, assumed full receipt or universal shelf-life'),('Eligible stock → reserved/committed → consumed/released','Inventory service under F03/F05','Atomic quantity ledger; FEFO and SKU minimum remaining life','Reject negative/concurrent oversell; disputed or expired lot blocked'),('Count discrepancy → recounted → checker pending → approved → posted','Maker then different human','Every adjustment including owner-created/small-value needs evidence and independent check','Rejected remains unposted; missing checker cannot be waived'),('Threshold crossed → visible/proactive internal alert → reviewed','Inventory/QC/authorized staff','Separate expiry and quantity policies; approved trigger/dedupe/cadence','DEP-012/027/030 values unresolved; no auto PO, disposal or price change')],
    'Expose available/reserved/quarantined quantities, actual receipts, lot provenance, expiry/stock warnings and independent approval evidence.'),
7: ('Source company-owned goods offline using comparable distributor evidence and owner-approved purchase commitments.',
    'Purchasing prepares quotes/PO; owner approves before commitment; receiving/QC verify; finance documents distributor payment.',
    'WF-04 compare actual offers/pack/quality → draft PO and landed-cost evidence → owner approval → offline commitment → actual partial receipt/QC → resolve discrepancy and documented supplier payment.',
    [('Quote evidence → draft comparison','Purchasing','Comparable unit/pack/terms/quality; human selection','No auto ranking weights, supplier selection or PO; DEP-033'),('PO draft → owner approved → committed','Owner approval then purchasing','Every PO approved before distributor obligation; immutable snapshot/time','Owner-drafted PO retains approval evidence; named reviewer DEP-014'),('Committed → partial receipt → closed/cancelled','Purchasing with receiving/finance evidence','Actual GRNs linked; invoice increase reviewed/approved or disputed; payment per documented distributor agreement','Do not treat order as full receipt; no supplier login'),('Cost evidence incomplete → allocation pending → documented landed cost','Finance/accounting','Retain original costs plus direct/shared acquisition costs and method','Freight quote does not make unknown costs zero; DEP-013')],
    'Show offer units/quality/terms, PO evidence and approval status, actual quantities, cost completeness and supplier payment references. Distributor remains off-platform.'),
8: ('Record actual money and liabilities, investigate discrepancies and obtain owner-reviewed financial resolution.',
    'Finance prepares daily/weekly records; owner approves reconciliation/corrections/writeoff; verified PSP/courier/bank evidence establishes money events.',
    'WF-05 receive verified PSP/COD/bank evidence → distinguish gross/fees/net and company receipt → allocate/suspense → investigate daily → owner weekly approval → reconcile. Chargeback and refund remain separate axes.',
    [('Payment initiated → pending/succeeded/failed/unknown','Verified payment adapter','Signature/reference/deduplication; actual payment evidence','Orphan/late receipt enters suspense; recreate order only with stock/price check and buyer assent'),('COD carrier collected → outstanding → company received → reconciled','Finance verifies carrier and bank/cash proof','Separate gross, permitted documented fees and net; cash receipt needs bank credit or documented actual cash','Delivered is not received; unapproved deductions create variance; late from first business day after due date'),('Unidentified/duplicate/excess receipt → investigated → allocated or refund liability','Finance then owner for refund','Prove source/recipient and avoid duplicate allocation; excess is not revenue or customer credit without consent','No speculative order match; refund completion belongs F09'),('Variance open → investigating → escalated → evidenced resolution/owner-approved writeoff → closed','Finance investigates immediately; owner approves losses','Escalate unresolved variance after two business days from discovery; daily prep/weekly signoff','No automatic blame/writeoff; delay alone is not loss'),('Chargeback open → evidence submitted → documented outcome → reconciled','Finance/provider; owner approves loss','Track provider deadlines, principal and fees separately; prevent duplicate refund','No assumption dispute means completed refund'),('Approved financial record → linked correction/reversal','Finance proposes; owner approves','Retain original, reason, actor, time and approval','No silent overwrite/delete')],
    'Show actual custody/receipt, suspense, pending refund, dispute principal/fees, due dates, variance age, source proofs and signoffs; UNKNOWN costs remain visible.'),
9: ('Resolve customer returns/refunds and distributor claims as distinct evidence-based processes.',
    'Buyer/support requests return; authorized QC inspects; finance prepares refund; owner approves; purchasing/finance manages distributor claim.',
    'WF-06 customer request → legal eligibility review → receipt quarantine → QC within three business days of arrival → disposition → owner-approved refund → verified completion/reconciliation. Distributor return/credit follows separate contract evidence.',
    [('Requested → eligibility reviewed → accepted/rejected','Authorized support/QC using legal policy','Product/buyer/cause/package matrix DEP-010; record reason','No universal window or assumption sterile item is restockable'),('Return arrived → quarantined → QC done → disposition','QC','Start three-business-day inspection clock at arrival; document lot/condition/disposition','No automatic stock release; missing QC keeps quarantine'),('Refund proposed → owner approved → submitted → pending/unknown/failed/completed','Finance/verified provider, owner approval','Original order/payment, amount/reason, approval and execution proof; prevent duplicates','Unknown first attempt verified before retry; alternative payout needs owner approval and documentation'),('Distributor claim draft → submitted → acknowledged/disputed → credit pending → verified credit/closed','Purchasing/finance','Source PO/receipt/lot/claim and actual credit/return evidence','Customer refund not contingent by default on supplier credit; no assumed credit earned or SLA')],
    'Show eligibility reason, arrival/QC clock, stock disposition, customer refund and distributor credit separately. Approval/submission never displays as completed payment.'),
10: ('Manage owner-controlled prices, limited discounts, bundles and campaigns within approved cost/loss protections.',
    'Staff propose; finance reviews cost and policy; owner approves every price/discount and activation.',
    'WF-07 draft price/bundle/campaign → validate cost, components, stock, customer eligibility, stacking and return treatment → owner approval → activate only under reviewed policy.',
    [('Price draft → reviewed → owner approved → effective','Owner with finance evidence','Preserve before/after, reason, cost and effective time; confirmed order unchanged','No staff activation or retroactive repricing'),('Below-cost proposal → blocked / specifically approved exception','Owner after numerical budget approval','Approved loss budget plus specific prior approval and recorded effect','No budget exists: no below-landed-cost sale despite general permission'),('Bundle/campaign draft → validation pending → approved → active/paused','Owner after policy checks','Composition/stock atomicity, stacking, partial returns, legal copy DEP-015/032/040','DG-04 blocks final calculation/exception design and commercial activation, not drafting')],
    'Show cost completeness, pending approvals, policy conflicts and proposed effective dates. Explain price changes for buyer assent; do not imply approved stacking/partial-return formula.'),
11: ('Measure six-week learning targets and profitability from traceable, verified operating data.',
    'Owner and specifically authorized read-only analysts view; finance validates calculations; buyers retain history/reorder only.',
    'WF-08 source ledgers and actual fees/returns → reconcile inputs → compute reviewed product margin/order contribution/project result → owner report with incompleteness and target comparison.',
    [('Raw evidence → validated input → draft report → reviewed report','Finance/authorized analyst','Lineage, no double count discounts/refunds/fees; distinguish delivered-paid and company receipt','Missing cost remains UNKNOWN; unresolved algorithm DEP-013/028/029/037'),('Reporting period open → six-week assessment','Owner','20–40 SKUs, 10–20 purchasing buyers, 20–30 delivered-paid orders; aggregate order contribution positive','Fixed costs shown separately; targets are learning goals, not launch permission')],
    'Expose report grain/period, fee/attempt by area, SKU/category discount/return effects, cost completeness, source links and three profitability levels. No standalone personal purchase analytics.'),
12: ('Let buyers track their own order-related cancellation, return and complaint requests while support records accountable follow-up.',
    'Buyer opens/views own request; named support handles permitted cases; QC/finance/owner retain their domain approvals. Detailed complaint assignment grants are a draft for security review.',
    'Order detail → choose cancellation (F04), return (F09), or complaint → validate ownership and minimum facts → issue case reference/date → authorized support review/contact → record outcome and linked action → communicate actual status.',
    [('Draft request → submitted/open','Buyer or authorized support intake','Own-order check, reference/date, category and description; idempotent submit','Missing fields/foreign order denied; no financial side effect'),('Open → in review → awaiting customer/internal action → in review','Assigned authorized support','Record assignee, actor/time, customer-visible update and private note separately','No automatic closure/nonresponse timeout or assumed SLA'),('In review → resolved → closed','Authorized support documents outcome','Link actual cancellation/return/refund domain record; notify via reviewed operational channel','Resolution does not approve refund, stock release or indicate refund completion'),('Closed → review requested','Buyer/support requests further review','Preserve history; reopening permission/policy remains CS-01 decision','No automatic entitlement or erasure of previous outcome')],
    'Show case number/date/type/status, own-order link and customer-visible history; clearly separate service progress from order/refund progress. Do not expose internal notes or another buyer’s data. AR/EN parity.'),
13: ('Communicate actual operational events and support Arabic/English consistently in all three applications.',
    'Buyer controls optional mobile push; operations records required delivery notice; support communicates refund state; internal staff consume operational alerts.',
    'Validated domain event → authorized localized content → selected permitted channel → record delivery/failure and status; UI queries authoritative domain record regardless of push success.',
    [('Push absent → granted/registered → revoked','Buyer/device permission','Own account/device binding; optional, operational status only','Denied permission/failure cannot block order or grant marketing consent'),('Validated event → pending send → sent/failed','Notification adapter','Deduplicate and retain event truth/correlation; channel/privacy DEP-026','No stale callback changes business status; retry without duplicate action'),('Attempt 2 proposed → notice evidenced → allowed','Operations/verified channel','C-14 evidence prior to attempt; optional push alone cannot guarantee notice','Missing proof blocks affected attempt; provider/channel unresolved'),('AR ↔ EN','Any authorized application user','RTL/LTR and units/codes correct; entered/stored amounts and business facts invariant','No translation changes SKU identity, totals or workflow permissions')],
    'Translate product, checkout, order, case, error and admin operational content; retain exact technical/manufacturer symbols and entered values. Accurately label pending/failed/unknown refund.'),
14: ('Enforce named accountability, financial 2FA, independent approvals, audit review and evidence-based recoverability.',
    'Named staff act within explicit grant; owner approves roles and financial actions; separate stock checker remains mandatory; security/finance review evidence.',
    'WF-09 role grant → authenticated least-privilege access with finance 2FA → attributed action/audit → daily review → immediate suspicious escalation. Security/DR assessment precedes reviewed recovery design and restoration evidence.',
    [('Access requested → owner-reviewed grant → active','Owner/security administration','Named identity, least privilege, 2FA for ALL finance-record access','Shared users or staff self-grant denied'),('Active → changed/revoked','Owner-reviewed authorized action','Immediate enforcement when need ends; preserve original actor history','Do not wait for weekly review; recovery cannot bypass approvals'),('Sensitive/login event → logged → daily reviewed → escalated if suspicious','Staff reviewer then owner','Actor/time, correlation, original/correction links; immediate suspicious escalation and action evidence','Automatic alerts only if supported; alert failure does not erase audit'),('DR assessment → proposed plan → reviewed objectives → restore trial → verified evidence','Tech/security/finance; owner for material risk','SEC-DR-E01–E06; retain ledger/audit attribution and totals','Q21 unanswered; no default backup cadence, RPO/RTO, retention or verified restore')],
    'Expose authorization denial, approval identity/evidence, review status and recovery evidence without disclosing secrets. Missing grant never implies permission.')
}

trace = []
for kind,sheet,book in [('fr','FR_Traceability','09_Requirements_Traceability_Matrix.xlsx'),('br','BR_Register','05_Business_Rules_and_Permissions.xlsx')]:
    rows=table_rows(book,sheet)
    for req in model[kind]:
        matches=[(num,row) for num,row in rows if req['id'] in row.values()]
        trace.append({'id':req['id'],'owner':ownership[req['id']], 'source_decisions':req.get('source',''),
          'original_workbook':book,'sheet':sheet,'rows':[n for n,_ in matches],
          'source_clauses':[c['id'] for c in clauses if c['decision'] in re.findall(r'GAP-\d+|GOV-001|SCOPE',req.get('source',''))],
          'precedence':'latest owner addenda; see governance/authority.md', 'record_status':req.get('approval',req.get('implementation_status','draft technical expression'))})
js(R/'audit/requirements-traceability.json',trace)

for i,(purpose,actors,flow,transitions,ui) in details.items():
    p=R/f'features/F{i:02}.md'; t=read(p)
    t=t.replace('Complaint lifecycle, assignment, deadlines and escalation remain incomplete. Do not invent automatic acceptance, refunds or shortage/non-response defaults. Cancellation rules belong to F04; return eligibility to F09.',
                'Cancellation rules belong to F04; return eligibility and refund execution belong to F09. Complaint handling below is a minimum draft functional/technical contract derived from FR-WEB-SS06/FR-MOB-SS03; assignment, closure/reopening and escalation policy are not newly approved.')
    t=t.replace('Legacy coarse mappings need further reconciliation; absent mappings are not proof that no dependency applies.', 'Imported coarse mappings are corrected by the maintained shared contract; absent mappings are not proof that no dependency applies.')
    t=t.replace('after business documentation corrections', 'under the candidate business baseline')
    section='\n## Business purpose, actors and functional contract\n\n'+purpose+'\n\n'+actors+' See [permission grants and separation of duties](../architecture/permissions.md); conditional permissions remain gated.\n\n'+flow+'\n\n### Guarded transitions and exceptions\n\n| From → to | Actor / trigger | Guard and effect | Exception / blocked path |\n|---|---|---|---|\n'
    section+='\n'.join('| '+' | '.join(row)+' |' for row in transitions)+'\n\n### Functional UI inputs\n\n'+ui+' No visual layout or screen count is prescribed.\n\n'
    section+='### Shared inputs and source traceability\n\n[Shared workflow/lifecycle contracts](../architecture/contracts.md), [all nine NFR](../architecture/non-functional.md), [detailed approved rules](../governance/business-rules.md), [relationships](../architecture/relationships.json), [API inventory and corrections](../architecture/supporting/08_API_Integration_Specs.md), and [stage-specific readiness](../delivery/readiness-matrix.md) apply. Data fields above are owned here; shared entities are consumed from their owning feature. Original workbook cells and exact governance clauses for each requirement are in [requirement traceability](../audit/requirements-traceability.json). Original screen references are historical aliases only.\n\n'
    mine=[x for x in trace if x['owner']==f'features/F{i:02}.md']
    section+='| Requirement | Exact source row | Governance clause references |\n|---|---|---|\n'
    for x in mine:
        refs=x['source_clauses']; short=', '.join(refs[:3])+(' … (complete list in traceability)' if len(refs)>3 else '')
        section+=f"| {x['id']} | {x['original_workbook']} / {x['sheet']} / {','.join(map(str,x['rows']))} | {short or x['source_decisions']} |\n"
    section+='\n### Additional acceptance scenarios\n\nThese are documented expectations, NOT RUN. Exercise each transition above for valid actor/prior state, denied role, missing evidence, duplicate/retried request and stale concurrent version. Verify each blocked path leaves stock/money unchanged, records the reason, and displays the same business outcome in AR/EN. Source TC scenarios above remain preserved; their corrected aliases are in the shared contract.\n'
    if '## Business purpose, actors and functional contract' in t: t=t.split('\n## Business purpose, actors and functional contract')[0]
    write(p,t+section)

# Minimum customer-service extension. Technical proposal, with policy uncertainties explicit.
with (R/'features/F12.md').open('a',encoding='utf-8') as f:
    f.write('''
## Minimum complaint persistence and integration contract

This extension specifies the minimum behavior needed to make the two source service requirements reviewable. It introduces no new approved SLA, monetary entitlement, automatic resolution or operating role. Candidate labels and storage shape require engineering/security review.

| Record | Minimum data | Constraints |
|---|---|---|
| SupportCase (draft extension) | opaque case ID, human reference, customer ID, order ID, type (complaint / cancellation request / return request), description, submitted timestamp, current state, assigned internal actor if assigned, linked domain action ID, record version | ID/reference unique; signed-in order ownership checked server-side; initial complaint facts required; no automatic money or stock mutation |
| CaseEvent (draft extension) | event ID, case ID, actor/type, timestamp, previous/new state, customer-visible message or separately access-controlled internal note, reason and linked evidence/action reference | Append history; authorize access; minimize PII; no customer access to internal notes; retry correlation prevents duplicate submission |

Attachments are not a mandatory new Pilot feature; if later selected, file safety, access, size/type and retention require technical review. Contact uses the required account mobile and optional email under operational privacy review; no provider, mandatory OTP or marketing consent inferred. Retention/deletion follow DEP-017 and cannot destroy required financial/audit evidence silently.

| Proposed route | Principal | Behavior / failure |
|---|---|---|
| POST /support-cases | Signed-in order owner; authorized support intake if granted | Validate facts and ownership; idempotently return case reference/date and state; reject missing facts/foreign order |
| GET /support-cases; GET /support-cases/{id} | Case customer; separately authorized support | Own customer-visible history only; admin view separately gated; foreign ID denied |
| POST /admin/support-cases/{id}/events | Explicitly authorized support | Version-checked assignment/review/contact/state update with reason; no refund approval or stock-release capability |

Cancellation execution uses F04 /orders/{id}/cancel; return initiation uses F09 /returns; refund approvals and completion remain F09/F08/F14. Routes above are proposed technical contracts owned here and indexed in API §9, not deployed interfaces.

| Scenario | Expected outcome | Status |
|---|---|---|
| CS-T01 valid complaint, retry submit | Same logical case reference/date; one initial event, no order/stock/money change | NOT RUN |
| CS-T02 foreign-order ID or unauthorized staff | Deny creation/view/update; do not disclose case content | NOT RUN |
| CS-T03 assignment, review, waiting and resolution | Attributed timestamped history; customer/internal visibility separated; outcome linked to actual domain action | NOT RUN |
| CS-T04 unresolved nonresponse or timeout | Remain in actual open/waiting state; no assumed deadline, refund or automatic closure | NOT RUN |
| CS-T05 stale concurrent update / failed channel | Reject stale mutation; retain case truth if message/push fails | NOT RUN |
| CS-T06 cancellation/refund linked to complaint | Apply F04/F09 permissions and boundaries; complaint resolved does not mean money refunded | NOT RUN |

**CS-01 unresolved substantive policy:** who may assign/reassign/resolve/close/reopen a complaint, permitted closure/reopening grounds, whether escalation or response targets should exist, and how a challenged resolution is reviewed. Product/Ops/Security prepare a proposal; owner approval only where it creates a new business policy. DESIGN-BLOCKING for final complaint resolution/escalation permission flows; BUILD-BLOCKING for activating those transitions. Intake, reference/date, own-case tracking and order/return entry points can proceed to design now. Do not require deferred staffing hours or a provider choice before that unaffected work.
''')

api=R/'architecture/supporting/08_API_Integration_Specs.md'
api_text=read(api).split('\n## 9. Baseline contract corrections')[0]
write(api,api_text+'''
## 9. Baseline contract corrections and Customer Service

Maintained route/resource aliases and source-reference corrections are in [shared contracts](../contracts.md#contract-aliases-and-reference-corrections). Feature reference lists preserve imported values as provenance, not a second route inventory. Technical lead owns transport/naming/idempotency/concurrency and adapter contracts; domain feature owns permissions, evidence guards and business effects. Security reviews grants; Finance/Legal/Ops supply their dependency evidence. Only existing approved owner decisions establish business policy.

The following candidate resources fill documented technical gaps without granting business rights:

| Routes / operation | Owner | Boundary |
|---|---|---|
| POST /support-cases; GET /support-cases; GET /support-cases/{id}; POST /admin/support-cases/{id}/events | F12 | Minimum request/result, data, access checks, transitions and unresolved CS-01 in [F12](../../features/F12.md#minimum-complaint-persistence-and-integration-contract) |
| POST /admin/refunds | F09 | Prepare draft only; separate owner approval and actual execution proof |
| POST /admin/skus/{id}/publish | F02 | Legal/QC/price guards; final publication grants DG-01 unresolved |
| POST /admin/auth/login | F14 | Named account and mandatory financial-access 2FA; mechanism DEP-018 |
| POST /admin/approvals/{id}/approve | F14 with domain owner | Resolve typed operation; enforce owner-only and independent-checker constraints rather than generic privilege |

All case operations enforce authentication, ownership/explicit staff grant, minimal PII, record-version checks, request correlation, safe error messages and audit history. Cases do not execute finance or inventory changes. Business resolution/escalation and reopening policy remain CS-01; no provider or SLA is selected.
''')

policy=read(R/'architecture/representation-policy.md')
policy=policy.replace('State sheets in `architecture/supporting/06_Data_Dictionary_and_ERD.xlsx`','Guarded feature transitions and shared axes in `architecture/contracts.md`')
policy=policy.replace('State-sheet changes require a reviewed transition table and update to the consuming feature and API contract;', 'Lifecycle changes require a reviewed feature transition table and update to the shared axes and API contract;')
policy=policy.split('Known unresolved contract aliases')[0]+'''Known imported aliases are resolved in [shared contracts](contracts.md#contract-aliases-and-reference-corrections). F12 owns the documented minimum SupportCase/CaseEvent proposal; final assignment/resolution/reopening policy remains CS-01. Frozen evidence is never edited to conceal differences. The active feature contract and corrections take precedence over stale source indexes. Application code and Figma tooling are excluded from this documentation release.
'''
write(R/'architecture/representation-policy.md',policy)

# Stage-aware decisions: retain original evidence/stages and apply the actual next-impact classification.
design_deps={2,5,23,32}
decisions=[]
for dep in model['dependencies']:
    n=int(dep['id'][-3:]); stage=dep['stage']
    category=('DESIGN-BLOCKING' if n in design_deps else 'LAUNCH-BLOCKING' if 'PRE-LAUNCH' in stage else 'INTEGRATION-BLOCKING' if 'PRE-INTEGRATION' in stage else 'BUILD-BLOCKING')
    decisions.append({**dep,'classification':category,'affected_scope':dep['impact'],
                      'design_now':'Unaffected journeys, data capture, status visibility and draft configuration may be designed; final approval only blocked for affected policy/permission/exception behavior.'})
decisions.append({'id':'CS-01','classification':'DESIGN-BLOCKING','secondary':'BUILD-BLOCKING','owner':'Product + Ops + Security; owner for new policy','affected_scope':'Final complaint assignment, closure/reopening and escalation policy','evidence':'Reviewed permission/transition proposal; no invented SLA','design_now':'Intake/reference/date/own-case tracking and F04/F09 routing'})
js(R/'delivery/open-decisions.json',decisions)

matrix=json.loads(read(R/'delivery/readiness-matrix.json'))
ready={
1:('Account/contact and sign-in journeys','DG-06 restricted eligibility; DG-07 security/privacy final behavior'),
2:('Browse/search, pack/variant, OOS and interest draft','DG-01 publication permissions; DG-06 eligibility; DEP-023 consent'),
3:('Cart, price assent, per-order address, one-step COD, online exception visibility','DG-03 coverage failure; DG-04 promotions; DG-06 eligibility'),
4:('History, cancel boundary, amendment assent and fresh-cart reorder','DG-02 short-pick/nonresponse final outcome'),
5:('Complete pick, one dispatch, attempt evidence, notice prerequisite','DG-02 missing lines; DG-03 coverage; notice channel integration later'),
6:('Receipt/QC, quantities, independent stock correction, configurable alerts','DG-01 only where publication consumed; thresholds block affected build algorithms'),
7:('Quotes, PO approvals, receiving/cost evidence and human comparison','No blanket design block; DG-05 final cost calculation remains build gate'),
8:('Distinct money/custody/reconciliation, suspense and approvals','DG-07 final invoice/privacy/finance/security contracts'),
9:('Return intake/quarantine/QC and actual refund/claim status','DG-07 sensitive finance/privacy; DEP-010 product-specific eligibility decisions'),
10:('Draft prices, bundles, campaigns and owner approvals','DG-04 final stacking/composition/partial-return behavior'),
11:('Report purpose, lineage, cost completeness, distinct profit levels','No blanket design block; DG-05 and metric formulae block final algorithms'),
12:('Case intake, reference/date, own-case tracking, cancellation/return links','CS-01 final complaint permissions/resolution/escalation; DG-02 inherited order exception'),
13:('Bilingual behavior, status truth, optional push consent and failure','No blanket design block; C-14/provider/channel evidence blocks integration'),
14:('Named accounts, financial 2FA need, approvals and audit/recovery evidence','DG-07 final sensitive permission/privacy/recovery controls; Q21 does not block unrelated UX')}
for row in matrix:
    n=int(row['feature'][1:]); row['documentation_completeness']='Candidate v1.0 corrected; independent semantic review and owner acceptance pending'
    row['design_readiness']={'may_start':ready[n][0],'affected_final_signoff':ready[n][1]}
    row['open_decision_ids']=[d['id'] for d in decisions if d['id'] in row.get('dependency_ids',[]) or (d['id']=='CS-01' and n==12)]
    row['walkthrough']=ready[n][0]+'. Final affected signoff: '+ready[n][1]+'.'
    row['implementation_verification']='UNVERIFIED; documented scenarios NOT RUN'
js(R/'delivery/readiness-matrix.json',matrix)
write(R/'delivery/readiness-matrix.md', '''# Open decisions and design readiness

Candidate business baseline v1.0; independent review and owner acceptance pending. No implementation or launch readiness is claimed. A blocker applies to the named behavior and stage; it does not prohibit unaffected design work. Operational supplier, premises, capital, staffing and partner choices need evidence at their actual stage, not before unrelated UX work.

## Feature readiness for the new UX/UI phase

| Feature | Design may start | Affected final signoff / later-stage gate |
|---|---|---|
'''+ '\n'.join(f'| [F{i:02}](../features/F{i:02}.md) | {a} | {b} |' for i,(a,b) in ready.items())+'''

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
''')

write(R/'design/README.md', '''# New design phase inputs and legacy reset

All prior Figma designs, Design System, proposed screen inventory/count (including 64), layouts, wireframes, prototypes, generation instructions and design-specific mappings are **LEGACY / SUPERSEDED**. They have no authority in the developer/design reading workflow. Original local evidence is byte-preserved in the separately exported Dental_Shop_Legacy_Design_Archive.zip. No remote Figma file was changed or fetched; the reset applies to its authority, not its preservation/deletion.

The new design team must use [product scope](../business/product.md), [14 feature specifications](../features/README.md), [approved decision precedence](../governance/authority.md), [detailed business rules](../governance/business-rules.md), [permissions](../architecture/permissions.md), [functional contracts](../architecture/contracts.md), [nine NFR](../architecture/non-functional.md), data/relationships, acceptance scenarios and [stage-specific readiness](../delivery/readiness-matrix.md). Source screen identifiers are evidence aliases only. Required fields, validations, roles, warnings, state visibility, AR/EN and business gates survive the reset.

This release creates no replacement Design System, screen inventory, visual layout, wireframe, prototype or Figma design. The next phase will plan those independently. Unaffected design work need not wait for deferred operating decisions. Final approval of affected flows remains gated as listed in the readiness matrix. This business baseline is a candidate for independent review and owner acceptance.
''')
write(R/'README.md', '''# Dental Shop business documentation baseline v1.0

**CANDIDATE FOR OWNER ACCEPTANCE — independent review pending.** Business and functional documentation only. Documentation validation does not demonstrate implementation, integration or launch readiness.

1. Read [scope and business purpose](business/product.md) and [approved authority/owner decisions](governance/authority.md).
2. Choose from the [14 feature specifications](features/README.md). Each preserves requirements, rules, data and source scenarios and specifies actors, guarded workflows, exceptions and functional UI behavior.
3. Apply [shared contracts](architecture/contracts.md), [permissions](architecture/permissions.md), [nine NFR](architecture/non-functional.md) and [detailed approved rules](governance/business-rules.md).
4. Use [open decisions and feature design readiness](delivery/readiness-matrix.md), [dependency evidence](delivery/dependencies.md) and [business gates](governance/gates.md).
5. Inspect [requirement-level source traceability](audit/requirements-traceability.json), [provenance](source-provenance.json), [maintenance ownership](architecture/representation-policy.md) and [actual validation/limitations](audit/final-validation-report.md).

COD confirms once at successful Checkout, reserves stock, freezes price and starts the 30-minute self-cancel window. Online holds stay 15 minutes. Egyptian mobile is mandatory; email optional; no assumed OTP/provider. GAP-17 Q21, operating and product-specific/legal/financial/integration decisions remain open at the stages documented. Existing proposals retain their proposal status.

[New design inputs and legacy reset](design/README.md): every previous visual artifact and screen count is LEGACY / SUPERSEDED and excluded from authoritative reading. Functional requirements and business design gates remain. The separate legacy archive preserves historical evidence; no application source is changed and no new visual design is created.

Supporting XLSX, original SRS, workflow and ERD files are frozen functional evidence; maintained feature contracts and approved deltas control over stale labels. Evidence-internal historical links use their original archive context; they are not developer navigation. No exhaustive comparison of obsolete visuals or irrelevant historical snapshots is required.
''')
write(R/'FIGMA-PLUGIN-PIPELINE.md','# Legacy design-generation instructions\n\nLEGACY / SUPERSEDED. Historical instructions and tooling are preserved in the legacy archive and excluded from authoritative business/design inputs. Start at [the business baseline](README.md).')
write(R/'audit/checkpoint.md','# Business baseline checkpoint\n\nThe earlier restructuring checkpoint is preserved in business-baseline-input-snapshot.zip. Do not restart restructuring or reconcile obsolete visuals. Corrections and remaining semantic limits are recorded in [the final validation report](final-validation-report.md). Candidate v1.0 still requires independent review and owner acceptance; no implementation or launch readiness is claimed.')

print('Business documentation corrections prepared. Run validate_business_baseline.py for validation and exports.')

"""Normalize maintained cross-references; retain imported references in frozen evidence."""
from pathlib import Path
import json,re
R=Path(__file__).resolve().parents[1]
def read(p):return p.read_text(encoding='utf-8-sig')
def write(p,t):p.write_text(t.rstrip()+'\n',encoding='utf-8')
def js(p,obj):write(p,json.dumps(obj,ensure_ascii=False,indent=2))
m=json.loads(read(R/'architecture/supporting/model.json'))
own=json.loads(read(R/'audit/requirement-ownership.json'))

# Resolve coarse legacy P0 mappings to domain contracts; technical routes stay proposed.
overrides={
'FR-WEB-SS01':(['GET /catalog/skus'],['SKU','StockBalance']),
'FR-WEB-SS02':(['GET /catalog/skus/{skuId}'],['SKU','ProductDocument','Lot']),
'FR-WEB-SS03':(['POST /auth/register','POST /orders'],['CustomerAccount','BuyerEligibility','DeliveryAddress','Order']),
'FR-WEB-SS04':(['POST /orders'],['Cart','CartLine','OrderLine','DeliveryAddress']),
'FR-WEB-SS05':(['POST /checkout/holds','POST /orders','POST /webhooks/payment'],['Order','Reservation','PaymentAttempt']),
'FR-WEB-SS06':(['GET /orders/{id}','POST /orders/{id}/cancel','POST /returns','POST /support-cases','GET /support-cases/{id}'],['Order','ReturnCase','Refund','SupportCase','CaseEvent']),
'FR-MOB-SS01':(['GET /catalog/skus','GET /catalog/skus/{skuId}'],['SKU','StockBalance','ProductDocument']),
'FR-MOB-SS02':(['POST /checkout/holds','POST /orders','POST /webhooks/payment'],['CustomerAccount','Cart','Order','Reservation','PaymentAttempt','DeliveryAddress']),
'FR-MOB-SS03':(['GET /orders/{id}','POST /orders/{id}/cancel','POST /returns','POST /support-cases','GET /support-cases/{id}'],['Order','ReturnCase','Refund','SupportCase','CaseEvent']),
'FR-ADM-SS01':(['POST /admin/purchase-orders','POST /admin/purchase-orders/{id}/approve'],['PurchaseOrder','DistributorQuote','Approval']),
'FR-ADM-SS02':(['POST /admin/receipts'],['GoodsReceipt','ReceiptLine','Lot','QCRecord']),
'FR-ADM-SS03':(['POST /admin/stock-adjustments/{id}/approve'],['StockBalance','StockCount','StockAdjustment','StockMovement']),
'FR-ADM-SS04':(['POST /admin/skus/{id}/publish'],['SKU','ProductDocument','QCRecord']),
'FR-ADM-SS05':(['POST /admin/prices/{id}/approve'],['PriceChange','LandedCostAllocation','Approval']),
'FR-ADM-SS06':(['POST /admin/picks','POST /admin/orders/{id}/dispatch'],['Order','PickPack','Lot','Shipment']),
'FR-ADM-SS07':(['POST /admin/shipments/{id}/attempts'],['Shipment','DeliveryAttempt','NotificationEvent']),
'FR-ADM-SS08':(['POST /webhooks/payment','POST /admin/reconciliations'],['PaymentAttempt','CODCollection','Settlement','FinanceEntry']),
'FR-ADM-SS09':(['POST /admin/reconciliations'],['Reconciliation','FinanceVariance','Settlement','CODCollection']),
'FR-ADM-SS10':(['POST /returns','POST /admin/returns/{id}/qc','POST /admin/refunds','POST /admin/distributor-claims'],['ReturnCase','Refund','DistributorClaim','CreditNote']),
'FR-ADM-SS11':(['POST /admin/auth/login','POST /admin/approvals/{id}/approve','GET /admin/audit-events'],['AdminUser','AdminRoleAssignment','Approval','AuditEvent']),
'FR-ADM-SS12':(['GET /admin/reports/pilot'],['OrderContribution','Order','FinanceEntry','StockCount','Shipment']),
'FR-PAY-005':(['POST /admin/reconciliations'],['CODCollection','Settlement'])}
tr=json.loads(read(R/'audit/requirements-traceability.json'))
for row in tr:
    req=next(x for x in m['fr']+m['br'] if x['id']==row['id'])
    if row['id'].startswith('FR-'):
        routes,entities=overrides.get(row['id'],([x for x in req['apis'].split(';') if x!='N/A'],[x for x in req['entities'].split(',') if x!='N/A']))
        row['maintained_api_contracts']=routes
        row['maintained_entities']=entities
        row['contract_status']='Candidate technical contracts; explicit corrections supersede imported reference fields; new SupportCase/CaseEvent extension is draft.'
    else:
        row['maintained_fr_consumers']=[x for x in re.findall(r'FR-[A-Z]+-[A-Z0-9]+',req.get('fr_links','')) if x in own]
    row['source_reference_status']='Original rows retained; exact source statement and current approved deltas must be read together.'
js(R/'audit/requirements-traceability.json',tr)

upstream={1:[2,14],2:[1,6,7,10,14],3:[1,2,5,6,8,10,14],4:[1,3,5,8,9,12,14],5:[4,6,8,13,14],6:[2,3,5,7,9,13,14],7:[2,6,8,9,14],8:[3,4,5,7,9,14],9:[4,6,7,8,13,14],10:[2,3,6,7,8,9,14],11:[4,5,6,7,8,9,10,14],12:[1,4,9,13,14],13:[1,4,5,6,9,12,14],14:[]}
matrix=json.loads(read(R/'delivery/readiness-matrix.json'))
for row in matrix:
    i=int(row['feature'][1:]); mine=[x for x in tr if x['owner']==f'features/F{i:02}.md']
    row['source_api_references']=row.pop('api_references',row.get('source_api_references',[]))
    row['api_contracts']=sorted({v for x in mine for v in x.get('maintained_api_contracts',[])})
    row['shared_entities']=sorted({v for x in mine for v in x.get('maintained_entities',[])})
    row['upstream']=[f'F{n:02}' for n in upstream[i]]
    row['downstream']=[f'F{n:02}' for n,ups in upstream.items() if i in ups]
    if i==10: row['dependency_ids']=[x for x in row['dependency_ids'] if x!='DEP-027']
    if i==12: row['dependency_ids']=sorted(set(row['dependency_ids']+['DEP-017','DEP-022']))
    row['open_decision_ids']=row['dependency_ids']+(['CS-01'] if i==12 else [])
    row['dependency_status']='Dependencies are cumulative; shared NFR and legal/operational launch gates apply even if no FR row repeats their ID.'
js(R/'delivery/readiness-matrix.json',matrix)

for i in range(1,15):
    p=R/f'features/F{i:02}.md';t=read(p)
    t=t.replace('UI-W10/UI-W11/UI-M10/UI-M11 proposed mapping; legacy SCR-A04 is operational only','SCR-A04 (historical operational alias only; all prior design-specific UI mappings superseded)')
    marker='\n### Maintained API and entity references\n'
    if marker in t:t=t.split(marker)[0]
    mine=[x for x in tr if x['owner']==f'features/F{i:02}.md' and x['id'].startswith('FR-')]
    t+=marker+'\nThe imported API/entity fields above are source references. This table is the corrected functional contract index; routes are proposed and do not grant permission. [API conventions and ownership](../architecture/supporting/08_API_Integration_Specs.md) apply.\n\n| Requirement | Candidate operations | Data consumed / owned |\n|---|---|---|\n'
    for x in mine:t+='| '+x['id']+' | '+('; '.join(x['maintained_api_contracts']) or 'No dedicated API; shared UI/control requirement')+' | '+(', '.join(x['maintained_entities']) or 'No additional record')+' |\n'
    write(p,t)

api=R/'architecture/supporting/08_API_Integration_Specs.md';t=read(api)
if '\n## 10. Domain operation gaps' not in t:
    t+='''
## 10. Domain operation gaps recovered from source requirements

| Proposed route | Principal / guard | Owner |
|---|---|---|
| POST /admin/picks | Explicitly authorized inventory/fulfillment; actual lot, FEFO and complete-line validation before dispatch | F06/F05 |
| POST /admin/prices/{id}/approve | Owner only; current cost, before/after/reason/time; approved order snapshots unchanged | F10 |
| POST /admin/promotions/{id}/approve | Owner only after approved policy; no below-cost effect without numerical loss budget plus specific approval | F10 |

Resource draft creation/read/query operations not explicitly enumerated remain architecture work under the owning feature, not permission to expose a generic write endpoint. The maintained per-requirement operation/entity indexes in each feature correct the coarse inherited P0 indexes. Security and domain guards apply on every mutation.
'''
write(api,t)

permissions=R/'architecture/permissions.md';t=read(permissions)
for line in t.splitlines():
    replacement=line
    if 'Control ID: SOD-01;' in line or 'Control ID: SOD-05;' in line:replacement=line.replace('Dependency: DEP-012','Dependency: DEP-014')
    if 'Control ID: SOD-02;' in line:replacement=line.replace('Dependency: DEP-013','Dependency: DEP-014 / DEP-004 (cost allocation separately DEP-013)')
    if 'Control ID: SOD-03;' in line:replacement=line.replace('Dependency: DEP-027','Dependency: DEP-015 / DEP-032 / DEP-040')
    if replacement!=line:t=t.replace(line,replacement)
if '## Complaint permission boundary' not in t:
    t+='''
## Complaint permission boundary

F12's minimum intake/tracking contract requires customer ownership checks and explicitly granted staff access; the existing SUPPORT role does not imply final complaint assignment, closure, reopening or escalation powers. These remain CS-01. No complaint transition grants cancellation, refund, QC release, writeoff or approval rights. Those actions use the existing domain permissions. Corrected SOD dependency references above supersede source-sheet mislinks; original cells remain preserved in the frozen permission workbook.
'''
write(permissions,t)

clauses=json.loads(read(R/'governance/clause-index.json'))
for c in clauses:
    if c['decision']=='GAP-14' and '24' in c['text']:
        c['operative_status']='SUPERSEDED ONLY for second COD confirmation/24h absence expiry; apply DR-GAP14-COD-001. Other controls unchanged.'
    else:c['operative_status']='Retained source clause, subject to latest owner addenda and stated approval/deferred status.'
js(R/'governance/clause-index.json',clauses)

# Keep two easy-to-miss approved operational rules explicit in the feature contracts.
p=R/'features/F04.md';t=read(p)
if '### After-handover cancellation request' not in t:t+='''
### After-handover cancellation request

GAP-12 requires support to attempt stopping and returning the shipment after carrier handover. If that is not possible, apply the delivery-failure/return process with verified custody and F09 disposition; do not promise immediate cancellation or automatic refund. This does not reopen the superseded self-cancel-until-handover rule: self-service remains at or before 30 minutes from confirmation, later requests go to support.
'''
write(p,t)
p=R/'features/F09.md';t=read(p)
if '### Return cost and pre-purchase distributor terms' not in t:t+='''
### Return cost and pre-purchase distributor terms

GAP-13 requires the business to bear return shipping for defective or incorrectly supplied goods. Other return-shipping responsibility depends on cause, buyer, product and applicable law; no universal fee is approved. Defect/nonconformity and lawful rights are not replaced by an unreviewed universal return window. Every return is quarantined; allowed dispositions are eligible restock, hold, disposal or distributor return as lawful/contracted. Before each distributor purchase, document defect/replacement/return terms, periods, shipping costs and responsibilities. Collection by carrier or buyer shipment is selected by region/cause/class. Refund uses the original method where possible; a suitable documented COD payout remains subject to owner verification and provider/legal review.
'''
write(p,t)

print('Maintained requirement/API/entity indexes and dependency consumers reconciled.')

"""Build a conservative feature planning matrix from maintained records."""
from pathlib import Path
import json,re
R=Path(__file__).resolve().parents[1]
features={p.stem:p.read_text(encoding='utf-8') for p in (R/'features').glob('F[0-9][0-9].md')}
owners=json.loads((R/'audit/requirement-ownership.json').read_text())
entity_owners={e:f for f,t in features.items() for e in re.findall(r'^- \*\*entity:\*\* (.+)$',t,re.M)}
model=json.loads((R/'architecture/supporting/model.json').read_text(encoding='utf-8-sig'))
notes={
'F01':('F14','DG-06 DG-07','Account fields and signed-in checkout guard can be designed now. Restricted-SKU evidence, phone normalization/verification, duplicate identity and recovery require security/legal design; mandatory mobile and optional email are settled.'),
'F02':('F01 F06 F10 F14','DG-01 DG-06','Published eligible zero-stock products stay visible but cannot be ordered. Publication requires QC and legal evidence. Design browse/pack/variant states now; settle publication grants and restock consent before activating those operations.'),
'F03':('F01 F02 F06 F08 F10 F14','DG-03 DG-04 DG-06','Design one-step COD and price-assent behavior now. Confirmation reserves stock and fixes price; online holds stay 15 minutes. Delivery validation, PSP unknown-state handling and concurrent atomic commits need approved contracts and integration tests.'),
'F04':('F03 F05 F08 F09 F12 F14','DG-02','Self-cancellation uses the inclusive 30-minute boundary; later requests require support review. Amendments require buyer assent before handover. Reorder creates a fresh cart. No default timeout, substitute item or automatic refund may be invented.'),
'F05':('F04 F06 F08 F13 F14','DG-02 DG-03','Pick all accepted lines before one consolidated handover. Missing lines pause dispatch for human review. Permit at most two attempts with notice evidence before attempt two. Carrier custody is not company cash; restriction of COD needs a reversible owner decision.'),
'F06':('F02 F07 F13 F14','DG-01','Record actual receipts and QC; systemic quality issues hold the consignment. Weekly counts and all adjustments require independent checking. FEFO excludes ineligible lots. Design configurable alerts now; SKU shelf-life and alert thresholds/cadence remain blocking for affected algorithms.'),
'F07':('F02 F06 F08 F14','DG-05','Prepare offline distributor quotes and owner-approved purchase commitments. Preserve original and landed costs; unknown shared costs are not zero. Comparison cannot select suppliers or create orders automatically. Allocation methodology and comparability rules remain open.'),
'F08':('F03 F04 F05 F09 F14','DG-07','Separate provider collection, courier custody, company receipt and reconciliation. Daily preparation and weekly owner approval are distinct; unresolved differences escalate after two business days. Retain suspense, chargeback fees and append-only corrections. PSP and courier proofs remain integration prerequisites.'),
'F09':('F04 F06 F07 F08 F14','DG-07','Quarantine all customer returns and inspect within three business days of arrival. Eligibility is class-specific, not a universal window. Refund approval, execution and completion evidence differ. Unknown payout cannot be blindly retried; supplier credit remains separate from customer refund.'),
'F10':('F02 F06 F07 F09 F14','DG-04','Draft prices, bundles and campaigns can be designed now. Owner approval precedes activation. Below-cost selling needs an approved numerical loss budget and specific approval; stacking, bundle allocation and partial returns remain unresolved. GAP-35 stays in Pilot scope.'),
'F11':('F04 F05 F07 F08 F09 F10 F14','DG-05','Design reporting views and source lineage now. Distinguish product margin, order contribution and project result after fixed costs. Missing costs stay UNKNOWN. Calculation grain, allocations, return effects and KPI counting require finance review before implementing final algorithms.'),
'F12':('F01 F04 F09 F13 F14','DG-02','Cancellation and return entry points consume F04/F09. Complaint data model, assignment, lifecycle, permissions and API are absent from the consolidated source model. DESIGN-BLOCKING and BUILD-BLOCKING for complaint persistence; DOCUMENTATION-FIX for inherited catalog/order references. Do not invent SLA or automatic case closure.'),
'F13':('F01 F04 F05 F06 F09 F14','C-14','Design bilingual rendering and event logs now. Locale never changes stored business values. Mobile push is optional; failed delivery of push cannot change order truth. Mandatory second-attempt notice requires independent operational evidence; provider/consent and channels remain integration decisions.'),
'F14':('','DG-07','Design named users, financial-access 2FA, owner approvals, independent stock checking and audit evidence now. Role revocation is immediate. GAP-17 Q21 remains unanswered; define recovery objectives and retention through review and prove restoration before launch, without inventing schedules.')}
sequence=['F14','F01','F07','F06','F02','F10','F03','F04','F08','F05','F09','F12','F13','F11']
rows=[]
for f,t in sorted(features.items()):
    direct=set(notes[f][0].split())
    referenced=set()
    for line in re.findall(r'^- \*\*(?:entities|data entities|Entities):\*\* (.+)$',t,re.M):
        referenced.update(e.strip() for e in line.split(',') if e.strip() in entity_owners)
    upstream=direct|{entity_owners[e] for e in referenced if entity_owners[e]!=f}
    deps=sorted(set(re.findall(r'DEP-\d{3}',t)))
    row={'feature':f,'name':t.splitlines()[0].split(' - ',1)[1], 'approved_scope':'Owner-approved scope subject to per-record conditions; proposed P0 items retain their approval labels',
      'requirement_ownership':[k for k,v in owners.items() if v==f'features/{f}.md'],
      'upstream':sorted(upstream),'downstream':[], 'shared_entities':sorted(referenced),
      'api_references':sorted(set(re.findall(r'^- \*\*(?:apis|API endpoint):\*\* (.+)$',t,re.M))),
      'documentation_completeness':'REVIEW REQUIRED - record preservation checked; exhaustive semantic source acceptance pending',
      'business_approval':'Scope/policy approved as recorded; engineering details and named gates unresolved',
      'design_readiness':'Preliminary design allowed; final signoff blocked only for affected gate components',
      'build_readiness':'Not certified; unaffected controls may be prepared, blocked algorithms require decisions',
      'integration_readiness':'UNVERIFIED - contract/adapter evidence required',
      'launch_readiness':'NOT APPROVED - dependency evidence and acceptance tests required',
      'implementation_verification':'UNVERIFIED; source test scenarios NOT RUN',
      'gates':notes[f][1].split(),'dependency_ids':deps,'recommended_sequence':sequence.index(f)+1,'walkthrough':notes[f][2]}
    rows.append(row)
for row in rows: row['downstream']=[r['feature'] for r in rows if row['feature'] in r['upstream']]
(R/'delivery/readiness-matrix.json').write_text(json.dumps(rows,ensure_ascii=False,indent=2),encoding='utf-8')
lines=['# Feature dependency and readiness matrix','','Planning recommendation, not approval. Cycles represent shared contracts: agree interfaces first, then implement vertical slices. F13 localization and F14 controls apply from the first slice; their sequence number does not postpone these requirements. Source dependencies are cumulative; a dependency blocks its affected operation, not the whole feature.','','All features: documentation semantic acceptance remains REVIEW REQUIRED; implementation UNVERIFIED; integration unverified; launch NOT APPROVED. The JSON companion records each dimension independently, all owned IDs, shared entities and API references.','','| Feature / scope | Upstream | Downstream | Sequence | Design gates |','|---|---|---|---|---|']
for r in rows: lines.append(f"| [{r['feature']} — {r['name']}](../features/{r['feature']}.md) | {', '.join(r['upstream']) or 'Shared foundation'} | {', '.join(r['downstream'])} | {r['recommended_sequence']} | {', '.join(r['gates'])} |")
lines+=['','## Independent developer walkthroughs','']
for r in rows:
    lines += [f"### {r['feature']}",'',r['walkthrough'],'', 'Required reading: primary feature, upstream feature contracts listed above, [permissions](../architecture/permissions.md), [API contract](../architecture/supporting/08_API_Integration_Specs.md), [representation policy](../architecture/representation-policy.md), and applicable [gates](../governance/gates.md). Test the feature’s preserved scenarios plus permission denial, boundary and concurrency cases; scenario presence is not a passing result.','', 'Open dependencies: '+', '.join(r['dependency_ids'])+'.','']
lines+=['## Classification','','DESIGN-BLOCKING: DG-01/02/03/04/06/07 and missing complaint design. BUILD-BLOCKING: DG-05 calculations, SKU expiry/return policies, alert algorithms and other affected dependency algorithms. INTEGRATION-BLOCKING: provider contracts, C-14 notice proof and adapter behavior. LAUNCH-BLOCKING: legal, actual assortment/storage/capital, operating staff, partner evidence, security/restore and acceptance evidence. DOCUMENTATION-FIX: unresolved legacy aliases and semantic source review. HOLD / POST-PILOT: marketplace, supplier self-service, delegated assistant, saved addresses/branches, standalone buyer analytics and unapproved trade credit.','','Full evidence requirements and responsible parties remain in [dependencies](dependencies.md); no readiness entry closes them.']
(R/'delivery/readiness-matrix.md').write_text('\n'.join(lines)+'\n',encoding='utf-8')
print('Readiness matrix: 14 features; independent dimensions retained.')

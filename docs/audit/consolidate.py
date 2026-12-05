raise SystemExit('Retired migration: owner design reset supersedes generated visual navigation. Maintain active docs directly.')
﻿from pathlib import Path
import json,re,copy,xml.etree.ElementTree as E
r=Path('docs');s=next((r/'sources/handoff-v1.1').iterdir());d=s/'Development_Documentation_v1_1'
m=json.loads((d/'_data/model.json').read_text(encoding='utf-8-sig'))
names=['Identity and Customer Eligibility','Product Catalog','Cart and Checkout','Order Management','Fulfillment and Delivery','Inventory and Quality Control','Purchasing and Distributors','Payments and Finance','Returns Refunds and Claims','Pricing Bundles and Campaigns','Reports and Analytics','Customer Service','Notifications and Localization','Security Audit and Recovery']
paths={i+1:'features/F%02d.md'%(i+1) for i in range(14)}
def w(p,t):
 p=r/p;p.parent.mkdir(exist_ok=True,parents=True);p.write_text(t,encoding='utf-8')
def rec(x):return '\n'.join('- **'+k.replace('_',' ')+':** '+str(v) for k,v in x.items())+'\n'
def owner(x):
 id=x['id'];p=id.split('-')[1]
 special={'FR-ACC-002':3,'FR-ACC-003':13,'FR-ACC-004':13,'FR-ORD-003':5,'FR-ORD-005':3,'FR-ORD-006':3,'FR-ORD-007':3,'FR-ORD-008':3,'FR-PAY-003':9,'FR-PUR-003':9,'FR-OUT-001':1,'FR-OUT-002':11,'FR-OUT-003':7,'FR-COD-001':5}
 if id in special:return special[id]
 if p=='WEB':return [2,2,3,3,3,12][int(id[-2:])-1]
 if p=='MOB':return [2,3,12][int(id[-2:])-1]
 if p=='ADM':return [7,6,6,2,10,5,5,8,8,9,14,11][int(id[-2:])-1]
 return {'ACC':1,'CAT':2,'ORD':4,'PAY':8,'INV':6,'PUR':7,'RET':9,'PRC':10,'ANL':11,'AUD':14,'NTF':13}[p]
bg={1:[2,3,66,69],2:[4,5,6],3:[7,10,11,12,13,14,15],4:[16,17,18,23],5:[19,20,21,22],6:[25,26,29,30,31,32,33],7:[1,24,27,28,61,68],8:[44,45,46,47,48,49,50,52,53,54,55],9:[39,40,41,42,43,51,60],10:[34,35,62],11:[36,37,38,63,64,67],12:[],13:[8,9,65],14:[56,57,58,59]}
bo={f'BR-{n:03d}':i for i,ns in bg.items() for n in ns}
do={'Identity':1,'Compliance':1,'Catalog':2,'Checkout':3,'Orders':4,'Fulfillment':5,'Inventory':6,'Procurement':7,'Payments':8,'Finance':8,'Returns':9,'Pricing':10,'Promotions':10,'Analytics':11,'Notifications':13,'Risk':5,'Security':14,'Audit':14,'Controls':14,'Operations':3}
eo={x['entity']:do[x['domain']] for x in m['entities']};eo.update(Refund=9,RestockInterest=2,LandedCostAllocation=7,DeliveryAddress=3)
fr=copy.deepcopy(m['fr'])
for x in fr:
 if x['id']=='FR-ORD-006':x.update(name='Single-confirmation COD checkout',workflow='WF-02; WF-11',screens='UI-W10/UI-W11/UI-M10/UI-M11 proposed mapping; legacy SCR-A04 is operational only',source='GAP-14 as amended by DR-GAP14-COD-001')
flows={}
for e in E.parse(d/'03_Process_Flows_and_User_Journeys.drawio').findall('diagram'):
 vals=[c.get('value') for c in e.iter('mxCell') if c.get('value')];match=re.search(r'WF-\d+',' '.join(vals))
 if match:flows[match.group()]=vals
fo={'WF-01':2,'WF-02':3,'WF-03':5,'WF-04':7,'WF-05':8,'WF-06':9,'WF-07':10,'WF-08':11,'WF-09':14,'WF-10':1,'WF-11':3}
plan=(r/'Dental_Pilot_Design_System_Screen_Inventory_and_Content_Plan_v0_1_AR.md').read_text(encoding='utf-8-sig');w('design/screen-plan.md',plan)
rows=[l for l in plan.splitlines() if re.match(r'\| UI-[WMA]\d+',l)];so={}
for row in rows:
 sid=row.split('|')[1].strip();n=int(sid[-2:]);so[sid]=([14,11,2,2,10,10,10,6,6,6,6,7,7,7,7,4,4,5,5,9,9,9,8,8,8,9,11,11,14,14,5,12] if sid[3]=='A' else [2,2,2,3,1,1,1,1,1,3,3,4,4,12,9,12])[n-1]
for i,name in enumerate(names,1):
 fs=[x for x in fr if owner(x)==i];bs=[x for x in m['br'] if bo[x['id']]==i];es=[x for x in m['entities'] if eo[x['entity']]==i]
 t=f'# F{i:02d} - {name}\n\n## Authority and scope\n\nPrimary owner of the FR/BR records below. [Owner decisions](../governance/authority.md) control business policy. Technical details, APIs, states and acceptance scenarios remain draft; implementation and test execution are UNVERIFIED. Open gates affect only the applicable operation and stage.\n\n## Functional requirements and acceptance\n\n'
 for x in fs:t+='### '+x['id']+' - '+x['name']+'\n\n'+rec({k:v for k,v in x.items() if k not in ('id','name')})+'\n'
 t+='\n## Business rules and exceptional cases\n\n'
 for x in bs:t+='### '+x['id']+'\n\n'+rec({k:v for k,v in x.items() if k!='id'})+'\n'
 if i==12:t+='Complaint lifecycle, assignment, deadlines and escalation remain incomplete. Do not invent automatic acceptance, refunds or shortage/non-response defaults. Cancellation rules belong to F04; return eligibility to F09.\n'
 t+='\n## Workflows and lifecycle\n\n'
 for fid,o in fo.items():
  if o==i:t+='### '+fid+'\n\n'+'\n'.join('- '+v for v in flows[fid])+'\n\n'
 t+='Order, payment, reservation, shipment, return, refund and reconciliation remain separate state axes. Source state names are candidate abstractions. See [shared contracts](../architecture/contracts.md).\n\n## Data requirements\n\n'
 for e in es:
  t+='### '+e['entity']+'\n\n'+rec(e)+'\n'
  for f in m['fields']:
   if f['entity']==e['entity']:t+='- `'+f['field']+'`: '+ '; '.join(k+'='+str(v) for k,v in f.items() if k not in ('entity','field'))+'\n'
  t+='\n'
 t+='## UI and shared contracts\n\nProposed screens: '+', '.join(k for k,v in so.items() if v==i)+'. Detailed contents, states, components and navigation live in the [screen plan](../design/screen-plan.md). UI identifiers do not replace legacy SCR identifiers preserved above. [Shared contracts](../architecture/contracts.md) retain permissions, API detail, state tables, editable flows and test rows. Missing permission grants are not authorization.\n\n## Dependencies and validation\n\n'
 deps=set(re.findall(r'DEP-\d+',json.dumps(fs+bs)))
 for x in m['dependencies']:
  if x['id'] in deps:t+='- ['+x['id']+'](../delivery/dependencies.md#'+x['id'].lower()+'): '+x['name']+'; '+x['stage']+'.\n'
 t+='\nConsult [stage-specific gates](../governance/gates.md). Test criteria above are scenarios, not passing results. Validate negative paths, permissions, missing evidence, retries, relevant timing boundaries, concurrency and AR/EN. Cross-feature ownership is in the [feature index](README.md). Legacy coarse mappings need further reconciliation; absent mappings are not proof that no dependency applies.\n'
 w(paths[i],t)
own={x['id']:paths[owner(x)] for x in fr};own.update({x['id']:paths[bo[x['id']]] for x in m['br']});assert len(own)==144
w('audit/requirement-ownership.json',json.dumps(own,indent=2))
w('features/README.md','# Feature specifications\n\n'+'\n'.join(f'- [F{i:02d} - {n}](F{i:02d}.md)' for i,n in enumerate(names,1)))
w('delivery/dependencies.md','# Unresolved dependencies\n\nSource stage classifications preserved; later design gates govern stage-specific interpretation.\n\n'+'\n'.join('## '+x['id']+'\n\n'+rec(x) for x in m['dependencies']))
w('delivery/proposal-reconciliation.json',json.dumps({k:m[k] for k in ['proposed_requirements','p0']},ensure_ascii=False,indent=2))
w('architecture/relationships.json',json.dumps(m['relationships'],ensure_ascii=False,indent=2))
w('governance/gap-decisions.json',json.dumps(m['decisions'],ensure_ascii=False,indent=2))
w('design/screen-ownership.md','# Proposed screen ownership\n\nUI identifiers and SRS SCR identifiers are distinct namespaces. Do not infer equivalence from their numbers. All original SRS references remain in feature records; detailed SCR registration/profile reconciliation is pending.\n\n| Screen | Feature |\n|---|---|\n'+'\n'.join(f'| {sid} | [F{i:02d}](../features/F{i:02d}.md) |' for sid,i in so.items()))
print('Created 14 feature blocks; 144 unique FR/BR owners; preserved data fields and relationships.')

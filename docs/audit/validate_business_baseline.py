"""Check preservation, semantic contract assertions and self-contained release packages."""
from pathlib import Path
import collections, hashlib, json, re, urllib.parse, zipfile

R=Path(__file__).resolve().parents[1]
OUT=R.parent/'output/documentation'
def read(p): return p.read_text(encoding='utf-8-sig')
def write(p,s): p.write_text(s.rstrip()+'\n',encoding='utf-8')
def js(p,o): write(p,json.dumps(o,ensure_ascii=False,indent=2))
def sha(b): return hashlib.sha256(b).hexdigest()

model=json.loads(read(R/'architecture/supporting/model.json'))
ownership=json.loads(read(R/'audit/requirement-ownership.json'))
cells=json.loads(read(R/'audit/workbook-cells.json'))
features={p.stem:read(p) for p in (R/'features').glob('F[0-9][0-9].md')}
alltext='\n'.join(features.values())
checks={}; errors=[]; deltas=[]
def check(name,condition,detail=None):
    checks[name]={'pass':bool(condition),'detail':detail}
    if not condition: errors.append(name)
def block(t, heading):
    m=re.search(r'^### '+re.escape(heading)+r'(?: - .*?)?\n(.*?)(?=^### |^## |\Z)',t,re.M|re.S)
    return m.group() if m else ''

check('14_feature_specs',len(features)==14)
for kind in ('fr','br'):
    ids=[x['id'] for x in model[kind]]
    check(kind+'_unique_ownership',len(ids)==len(set(ids)) and all(x in ownership for x in ids),len(ids))
    differences=[]
    for req in model[kind]:
        section=block(features[Path(ownership[req['id']]).stem],req['id'])
        if not section: differences.append((req['id'],'missing section'));continue
        for key,value in req.items():
            if key in ('id','name') or value=='': continue
            if str(value) not in section:
                delta={'id':req['id'],'attribute':key,'source':value}
                if req['id']=='FR-ORD-006' and key in ('source','workflow','screens'):
                    deltas.append({**delta,'reason':'Approved COD override; visual identifiers retired under owner reset'})
                else: differences.append(delta)
    check(kind+'_attribute_preservation',not differences,differences)

field_errors=[]
for field in model['fields']:
    owner=[(k,t) for k,t in features.items() if f'- **entity:** {field["entity"]}\n' in t]
    if len(owner)!=1: field_errors.append(field);continue
    section=block(owner[0][1],field['entity'])
    line=next((l for l in section.splitlines() if l.startswith('- `'+field['field']+'`:')), '')
    if any(str(v) not in line for k,v in field.items() if k not in ('entity','field')):field_errors.append(field)
check('64_entities_353_fields_all_attributes',not field_errors and len(model['entities'])==64 and len(model['fields'])==353,field_errors)
check('50_relationships_exact',json.loads(read(R/'architecture/relationships.json'))==model['relationships'])
entity_names={x['entity'] for x in model['entities']}
check('relationship_endpoints_exist',all(r['from_entity'] in entity_names and r['to_entity'] in entity_names for r in model['relationships']))
check('37_decisions_exact',json.loads(read(R/'governance/gap-decisions.json'))==model['decisions'])
dependency_text=read(R/'delivery/dependencies.md')
check('40_dependency_attributes',all(all(str(v) in block(dependency_text.replace('## DEP-','### DEP-'),x['id']) for v in x.values()) for x in model['dependencies']))

rtm=next(v for k,v in cells.items() if k.endswith('09_Requirements_Traceability_Matrix.xlsx'))
source_tests=rtm['Test_Cases'][1:]
test_errors=[];test_trace=[]
for row in source_tests:
    values=list(row.values()); tid=values[0]
    sections=[(k,block(t,tid)) for k,t in features.items() if block(t,tid)]
    if len(sections)!=1:test_errors.append((tid,'missing/duplicate owner'));continue
    fid,section=sections[0]
    missing=[v for v in values if str(v) not in section]
    if missing:
        # Earlier consolidation explicitly corrected two source requirement aliases.
        if tid in ('TC-X005','TC-X006') and all(str(v).startswith('FR-') for v in missing):
            deltas.append({'id':tid,'source_values':missing,'reason':'Campaign/analytics requirement alias corrected by scenario intent'})
        else:test_errors.append((tid,missing))
    test_trace.append({'id':tid,'feature':fid,'source_workbook':'09_Requirements_Traceability_Matrix.xlsx','sheet':'Test_Cases','source_row':int(re.search(r'\d+',next(iter(row))).group()),'source_values':row,'execution':'NOT RUN'})
check('90_source_scenarios_all_attributes',len(source_tests)==90 and not test_errors,test_errors)
js(R/'audit/test-traceability.json',test_trace)

nfr_text=read(R/'architecture/non-functional.md')
srs=read(R/'architecture/supporting/04_Software_Requirements_Specification_SOURCE.md')
nfr_rows=[l for l in srs.splitlines() if l.startswith('| NFR-')]
check('nine_nfr_criteria_and_approval_boundaries_exact',len(nfr_rows)==9 and all(l in nfr_text for l in nfr_rows),[l.split('|')[1].strip() for l in nfr_rows])
clauses=json.loads(read(R/'governance/clause-index.json'))
clause_errors=[]
for c in clauses:
    source_line=read(R/c['path']).splitlines()[c['line']-1]
    if source_line!=c['text'] or sha(source_line.encode('utf-8'))!=c['sha256']:clause_errors.append(c['id'])
check('governance_clause_text_and_hashes',not clause_errors,{'clauses':len(clauses),'errors':clause_errors})
trace=json.loads(read(R/'audit/requirements-traceability.json'))
check('144_requirements_exact_source_rows_and_clauses',len(trace)==144 and all(x['rows'] and x['source_clauses'] for x in trace))
api_text=read(R/'architecture/supporting/08_API_Integration_Specs.md')
api_routes=set(re.findall(r'\b(?:GET|POST|PUT|PATCH|DELETE) /[^\s;|`]+',api_text))
api_routes.update(verb+' '+route for verb,route in re.findall(r'^\| (GET|POST|PUT|PATCH|DELETE) \| (/[^\s|]+) \|',api_text,re.M))
contract_errors=[]
for row in trace:
    if not row['id'].startswith('FR-'):continue
    if 'maintained_api_contracts' not in row:contract_errors.append((row['id'],'missing normalized contract'));continue
    for route in row['maintained_api_contracts']:
        if route not in api_routes:contract_errors.append((row['id'],route))
    for entity in row['maintained_entities']:
        if entity not in entity_names|{'SupportCase','CaseEvent'}:contract_errors.append((row['id'],entity))
check('all_75_normalized_requirement_contracts_resolve',not contract_errors,contract_errors)
check('all_37_governance_sections_mapped',all(any(c['decision']==f'GAP-{i:02}' and c['consumers'] for c in clauses) for i in range(1,38)))

with zipfile.ZipFile(R/'archive/consolidation-recovery.zip') as z:
    manifest=json.loads(z.read('RECOVERY_MANIFEST.json'))
    prior={row['path']:row['sha256'] for row in manifest}
    source_file_diffs=[]
    for p in (R/'governance/evidence-v39').glob('*'):
        if not p.is_file():continue
        candidates=[h for n,h in prior.items() if n.endswith('/'+p.name) and '_extract_decisions/' in n and '/Archive/' not in n]
        if candidates and sha(p.read_bytes()) not in candidates:source_file_diffs.append(p.name)
    tools=[x for x in manifest if x['path'].startswith('figma-builder/')]
    check('application_figma_source_unchanged',all(sha((R/x['path']).read_bytes())==x['sha256'] for x in tools),len(tools))
    check('v39_governance_evidence_byte_preserved',not source_file_diffs,source_file_diffs)
    approvals=[]
    for p in (R/'governance/approvals').glob('*'):
        if p.name=='Governance_v39_Original_UNMODIFIED.zip': continue
        candidates=[h for n,h in prior.items() if n.endswith('/'+p.name)]
        if not candidates or sha(p.read_bytes()) not in candidates:approvals.append(p.name)
    check('owner_addenda_and_review_evidence_unchanged',not approvals,approvals)

with zipfile.ZipFile(R/'archive/pre-restructure-backup.zip') as z:
    original=json.loads(read(R/'audit/original-inventory.json'))
    original_errors=[]
    for item in original:
        member=item['path'] if item['path'] in z.namelist() else 'docs/'+item['path']
        if member not in z.namelist() or sha(z.read(member))!=item['sha256']:original_errors.append(item['path'])
    check('all_original_539_payloads_recoverable',len(original)==539 and not original_errors,original_errors)

# Assert actual behavioral clauses, rather than treating counts as semantic proof.
semantic_cases={
 'cod_single_confirmation_stock_price_clock':('F03',['One atomic order/reservation/price snapshot','30-minute clock starts once','no second confirmation','24-hour']),
 'online_hold_release_and_late_money':('F03',['15-minute hold','Check payment before release','buyer assent or owner-approved refund']),
 'mobile_required_email_optional_no_otp':('F01',['Egyptian mobile','optional email','no assumed OTP']),
 'cancellation_boundary_and_shortage':('F04',['at or before 30 minutes','After 30 minutes enter support review','no invented timeout, partial dispatch']),
 'delivery_single_dispatch_and_prior_notice':('F05',['one consignment','BEFORE attempt 2','reject attempt 3']),
 'stock_independent_checker_and_rejection':('F06',['Every adjustment','different human','Rejected remains unposted']),
 'supplier_po_cost_and_partial_receipt':('F07',['Every PO approved before','Actual GRNs linked','unknown costs zero']),
 'money_custody_variance_chargeback_correction':('F08',['Delivered is not received','two business days from discovery','principal and fees separately','No silent overwrite/delete']),
 'return_quarantine_qc_and_unknown_refund':('F09',['three-business-day inspection','No automatic stock release','Unknown first attempt verified before retry','credit/return evidence']),
 'promotions_loss_budget_and_policy':('F10',['No budget exists','partial returns','owner approves every']),
 'reports_targets_cost_incompleteness':('F11',['20–40 SKUs','10–20','20–30','UNKNOWN','Fixed costs shown separately']),
 'service_minimum_access_no_implicit_refund':('F12',['SupportCase','CaseEvent','CS-T01','CS-T06','foreign ID denied','No automatic closure','CS-01']),
 'localization_and_push_truth':('F13',['AR ↔ EN','business facts invariant','cannot block order','C-14']),
 'security_revocation_and_q21':('F14',['2FA for ALL finance-record access','Immediate enforcement','Q21 unanswered','SEC-DR-E01–E06'])}
semantic_results={}
for name,(fid,terms) in semantic_cases.items():
    missing=[s for s in terms if s.lower() not in features[fid].lower()]
    semantic_results[name]={'feature':fid,'missing':missing}
check('14_domain_semantic_contract_checks',all(not x['missing'] for x in semantic_results.values()),semantic_results)
required_sections=['## Authority and scope','## Functional requirements and acceptance','## Business rules and exceptional cases','## Workflows and lifecycle','## Data requirements','## UI and shared contracts','## Dependencies and validation','### Guarded transitions and exceptions','### Functional UI inputs','### Additional acceptance scenarios','### Shared inputs and source traceability']
check('feature_semantic_section_coverage',all(all(s in t for s in required_sections) for t in features.values()))
check('order_cancel_not_refund_and_rejected_adjustment_no_post','a rejected stock adjustment never posts' in read(R/'architecture/contracts.md').lower())

decisions=json.loads(read(R/'delivery/open-decisions.json'))
matrix=json.loads(read(R/'delivery/readiness-matrix.json'))
check('40_dependencies_plus_CS01_classified',len(decisions)==41 and all(x.get('classification') for x in decisions))
check('14_features_independent_stage_readiness',len(matrix)==14 and all(isinstance(x['design_readiness'],dict) and x['launch_readiness'].startswith('NOT APPROVED') and x['open_decision_ids'] for x in matrix))

# Only these business documents form the release; archive/audit scripts and legacy tooling are excluded.
audit_names={'requirements-traceability.json','test-traceability.json','requirement-ownership.json','final-validation-report.md','final-business-validation.json'}
def active_paths():
    return sorted(p for p in R.rglob('*') if p.is_file() and (
        p.relative_to(R).parts[0] in {'business','features','governance','architecture','delivery','design'} or
        p.relative_to(R).as_posix()=='README.md' or
        (p.parent==R/'audit' and p.name in audit_names)))

# Required local links/anchors are checked in the actual export set, not against leftover workspace files.
def broken_links(paths):
    names={p.relative_to(R).as_posix() for p in paths}; broken=[]
    for p in paths:
        rel=p.relative_to(R)
        if p.suffix!='.md' or any(s in rel.parts for s in ('approvals','evidence-v39','supporting')):continue
        for target in re.findall(r'\[[^\]]*\]\(([^)]+)\)',read(p)):
            if re.match(r'\w+://',target): continue
            raw,_,anchor=target.partition('#')
            resolved=(p.parent/urllib.parse.unquote(raw)).resolve() if raw else p.resolve()
            try: local=resolved.relative_to(R.resolve()).as_posix()
            except ValueError:broken.append((str(rel),target));continue
            if local not in names:broken.append((str(rel),target));continue
            if anchor and resolved.suffix=='.md':
                headings=re.findall(r'^#{1,6}\s+(.+)$',read(resolved),re.M)
                slugs={re.sub(r'[^\w\- ]','',h.lower()).replace(' ','-') for h in headings}
                if urllib.parse.unquote(anchor) not in slugs:broken.append((str(rel),target,'anchor'))
    return broken

report=R/'audit/final-validation-report.md'
if not report.exists(): write(report,'# Final validation report\n\nValidation in progress.')
js(R/'audit/final-business-validation.json',{'status':'VALIDATING'})
js(R/'source-provenance.json',{'status':'VALIDATING'})
# provenance is a root file included explicitly
paths=active_paths()+[R/'source-provenance.json']
check('exported_navigation_targets_and_anchors',not broken_links(paths),broken_links(paths))
js(R/'audit/approved-delta-validation.json',deltas)

results={'status':'PASS' if not errors else 'FAIL','checks':checks,'approved_or_documented_source_deltas':deltas,
         'limits':['Automated semantic assertions confirm specified clauses; they are not independent business approval.',
                  'Source commerce scenarios and six new service scenarios remain NOT RUN.',
                  'No exhaustive superseded visual reconciliation or production/provider verification performed.']}
js(R/'audit/final-business-validation.json',results)
if errors:
    print(json.dumps({'status':'FAIL','errors':errors,'details':{k:checks[k] for k in errors}},ensure_ascii=False,indent=2))
    raise SystemExit(1)

write(report,'''# Final business documentation validation — v1.0

Date: 2026-12-04. **CANDIDATE FOR OWNER ACCEPTANCE. Independent review and owner approval pending.** No implementation, integration or launch readiness is claimed.

## REV corrections completed in documentation

| Finding | Correction and evidence |
|---|---|
| REV-01 | Restored all nine NFR, including full criterion and approval boundary, from SRS §7 into architecture/non-functional.md; added verification obligations without inventing SLA, retention or recovery values. |
| REV-02 | Restored all workflow contracts WF-01–11; added feature-specific actors, trigger/guard/effect/exception transition tables across all 14 features. Preserved separate money/stock/order/shipment axes; corrected rejected-adjustment posting ambiguity. |
| REV-03 | Preserved immutable detailed v39 decisions, financial Q1–Q20 and owner addenda; added exact governance clause text/line/hash/consumers and shared approval/exception/vocabulary rules. COD/contact overrides explicitly govern stale evidence. |
| REV-04 | Completed F12 minimum complaint intake, reference/date, ownership/access, history, draft data/routes, functional UI, transitions and six test scenarios. CS-01 records unresolved business permissions and resolution/escalation policy; no SLA or financial approval invented. |
| REV-05 | Declared maintained owners for states, APIs, data, permissions and NFR; resolved known route/resource/requirement/dependency aliases, F12 contract gap and corrected TC-X005/006 semantics. Supporting representations remain frozen evidence. |
| REV-06 | Replaced developer entry point; active ZIP includes only business/functional inputs and necessary evidence. Removed old visual/tooling workflow; package-local links and maintained anchors checked. |
| REV-07 | Added requirement-level original workbook/sheet/row and governance clause references for all 144 FR/BR records; retained source rows/attributes for all 90 test scenarios and file-level original-source hashes/provenance. |

The REV numbers are mapped to the seven correction areas supplied in the task. A separate standalone REV-01–REV-07 report was not found in the active tree; this report does not assert conformance to additional unavailable wording.

## Actual validation

The repeatable validator checked all 539 original payload hashes against recoverable originals; 14 feature specifications; 75 FR and 69 BR attributes/ownership; all 64 source entities and 353 field attributes; 50 exact relationship records and valid endpoint entities; 37 GAP records; all 40 dependency attributes; all 90 original test scenario attributes (with documented alias corrections); all nine original NFR rows; governance clause text/hashes; unchanged approval evidence and 15 Figma source/tooling files. All 75 normalized requirement/API/entity indexes resolve to the maintained API contract and known source entities or the explicitly draft F12 extension. Per-feature behavioral assertions check COD/contact, money exceptions, cancellation, single shipment/notice, stock separation, procurement, refund/QC, promotions, reports, service, localization and security. These checks pass; machine results are in final-business-validation.json.

Package navigation is checked against the actual export set, including maintained Markdown anchors. Source-evidence internal links are historical and are not asserted to resolve outside their original package context. ZIP CRC, member uniqueness, manifest byte hashes and export exclusion checks are run after packaging; package-validation.json records actual results. Source scenarios and CS-T01–06 are documented expectations, NOT RUN. No browser testing or application build was performed because this task changes documentation only.

## Remaining substantive decisions and limitations

- DESIGN-BLOCKING for affected final flows: DG-01 publication grants; DG-02 short-pick/nonresponse outcome; DG-03 delivery coverage rejection/acceptance; DG-04 promotion/partial-bundle exceptions; DG-06 legal eligibility; DG-07 sensitive finance/privacy/security contracts. CS-01 complaint assignment, closure/reopening and escalation policy remains unresolved. Intake and own-case tracking can proceed to design.
- BUILD-BLOCKING for affected algorithms: product-specific expiry/return rules, alert quantities/cadence, comparable units, shared costs/tax, promotion allocation/stacking, reporting grain/formulae and recovery/retention architecture. All candidate schema/state/transport contracts require technical review; explicit FK target types, indexes and physical persistence are not fully specified by the source dictionaries.
- INTEGRATION-BLOCKING: PSP/courier/COD/remittance/refund evidence, amendment capabilities, payout channels, failed-delivery fee payer, optional push and mandatory C-14 notice proof. No provider or third-attempt/default fee policy has been chosen.
- LAUNCH-BLOCKING: actual legal/tax/product compliance, premises/storage, assortment/provenance, capital/loss budget, named operating staff/checker, lawful terms/translations, SOPs and security/restore/retention/acceptance evidence. GAP-17 Q21 remains unanswered: no RPO/RTO/cadence/retention approved.
- DOCUMENTATION-FIX: independent semantic review and owner acceptance of this candidate and confirmation of source interpretations. Requirement-to-governance links identify exact source clauses within relevant decisions; they are provenance, not proof that each technical proposal is approved. Approved policy is distinguished from inherited P0 proposals and newly documented technical extensions.
- HOLD / POST-PILOT: marketplace/supplier self-service/commissions, assistant delegation, saved addresses/branches, personal purchase analytics and unapproved credit. No future authorization implied.

All remaining evidence requirements and owners are in delivery/dependencies.md and open-decisions.json. Readiness by each of the 14 features, including design that may start and affected signoff gates, is in delivery/readiness-matrix.md and its JSON companion. Deferred operating choices do not block unaffected UX/UI work.

Previous visuals are LEGACY / SUPERSEDED. Originals and related source context are preserved in the separate legacy archive. No visual system, screen inventory, layout, wireframe, prototype or Figma design was created. Remote Figma files were not accessed or copied: preservation here covers available local evidence; the reset removes their authority rather than deleting remote files. Historical PDFs and obsolete versions were not exhaustively visually reconciled; functional source text, workbook records, workflows and current detailed governance were used for this candidate.
''')

# Export local historical evidence plus untouched plugin source; keep all originals recoverable.
legacy=OUT/'Dental_Shop_Legacy_Design_Archive.zip'
legacy_inputs=[p for p in (R/'archive').glob('*.zip')]
legacy_inputs += [R/'audit/source-review-evidence.zip']
legacy_inputs += [p for p in (R/'figma-builder').rglob('*') if p.is_file()]
legacy_manifest=[{'path':p.relative_to(R).as_posix(),'bytes':p.stat().st_size,'sha256':sha(p.read_bytes()),'status':'LEGACY / SUPERSEDED; mixed evidence retains valid business content only under current authority'} for p in sorted(legacy_inputs)]
visual_payloads={}
with zipfile.ZipFile(R/'archive/consolidation-recovery.zip') as z:
    for name in z.namelist():
        if any(token in name for token in ('07_Wireframes_and_UI_Prototype.pdf','Design_System','design/screen-plan.md','design/screen-ownership.md','FIGMA-PLUGIN-PIPELINE.md')):
            visual_payloads['visual-evidence/'+name]=z.read(name)
with zipfile.ZipFile(R/'archive/legacy-visual-design.zip') as z:
    for name in z.namelist():
        if name!='LEGACY_MANIFEST.json':visual_payloads['visual-evidence/owner-reset/'+name]=z.read(name)
legacy_manifest += [{'path':name,'bytes':len(data),'sha256':sha(data),'status':'LEGACY / SUPERSEDED; exact original visual evidence'} for name,data in sorted(visual_payloads.items())]
legacy_readme='''# Dental Shop legacy design archive

All prior Figma, design system, visual plans, screen inventories/counts, layouts, prototypes and generation instructions are LEGACY / SUPERSEDED. This archive is evidence only and outside authoritative reading. Nested original/recovery ZIPs preserve original paths and mixed business/visual context byte-for-byte; the input snapshot preserves the documentation immediately before this task. Functional requirements are maintained in the separate business baseline. Local Figma tooling is archived unchanged; no remote Figma export was available or fetched. No new visual design is included.
'''
with zipfile.ZipFile(legacy,'w',zipfile.ZIP_DEFLATED) as z:
    z.writestr('README.md',legacy_readme)
    for p in sorted(legacy_inputs):z.write(p,p.relative_to(R).as_posix())
    for name,data in sorted(visual_payloads.items()):z.writestr(name,data)
    z.writestr('manifest.json',json.dumps(legacy_manifest,ensure_ascii=False,indent=2))

paths=active_paths()
# Audit source chains from the pre-cleanup recovery manifest.
with zipfile.ZipFile(R/'archive/consolidation-recovery.zip') as z: prior_rows=json.loads(z.read('RECOVERY_MANIFEST.json'))
prior_by_hash=collections.defaultdict(list)
for row in prior_rows:prior_by_hash[row['sha256']].append(row['path'])
file_manifest=[]
for p in paths:
    data=p.read_bytes(); rel=p.relative_to(R).as_posix(); digest=sha(data)
    file_manifest.append({'path':'docs/'+rel,'bytes':len(data),'sha256':digest,
      'role':'frozen original functional/governance evidence' if any(x in p.relative_to(R).parts for x in ('approvals','evidence-v39','supporting')) and p.name!='08_API_Integration_Specs.md' else 'maintained candidate specification / validation',
      'original_source_paths':prior_by_hash.get(digest,[]),
      'derivation':None if prior_by_hash.get(digest) else 'Existing consolidated baseline corrected against v1.1 SRS, workbook cell evidence, v39 governance, approved addenda and current owner design reset; see requirement/test traceability and validation report.'})
meta={'release':'Dental Shop Business Documentation Baseline v1.0','status':'CANDIDATE FOR OWNER ACCEPTANCE; independent review pending','date':'2026-12-04',
      'authority':'docs/governance/authority.md','traceability':'docs/audit/requirements-traceability.json','files':file_manifest,
      'source_srs':{'recovery_archive':'Dental_Shop_Legacy_Design_Archive.zip!/archive/consolidation-recovery.zip','original_member':next(row['path'] for row in prior_rows if '/Development_Documentation_v1_1/04_Software_' in row['path'])},
      'legacy_package':{'name':legacy.name,'sha256':sha(legacy.read_bytes())},
      'exclusions':'All application/plugin source, prior visual files, design inventories and generators. Mixed immutable evidence may retain historical aliases; no visual authority.',
      'validation_limit':'Record preservation and specified behavioral assertions pass; independent semantic review/acceptance and actual product verification remain outstanding.'}
js(R/'source-provenance.json',meta)
js(OUT/'source-provenance.json',meta)
active=OUT/'Dental_Shop_Business_Documentation_Baseline_v1.0.zip'
with zipfile.ZipFile(active,'w',zipfile.ZIP_DEFLATED) as z:
    for p in paths:z.write(p,'docs/'+p.relative_to(R).as_posix())
    z.write(R/'source-provenance.json','docs/source-provenance.json')
    z.write(report,'Final_Validation_Report.md')

package_checks={}
for package,manifest in ((active,file_manifest),(legacy,legacy_manifest)):
    with zipfile.ZipFile(package) as z:
        names=z.namelist()
        assert z.testzip() is None
        assert len(names)==len(set(names))
        for item in manifest:
            data=z.read(item['path']);assert sha(data)==item['sha256'] and len(data)==item['bytes'],item['path']
        if package==active:
            assert sum(bool(re.fullmatch(r'docs/features/F\d\d.md',n)) for n in names)==14
            assert not any('/figma-builder/' in n or n.startswith('docs/archive/') or n.endswith('.py') for n in names)
        package_checks[package.name]={'crc':'PASS','unique_members':'PASS','manifest_byte_hashes':'PASS','files':len(names),'bytes':package.stat().st_size,'sha256':sha(package.read_bytes())}
assert not broken_links(paths+[R/'source-provenance.json'])
assert not errors,errors
js(OUT/'package-validation.json',{'status':'PASS','packages':package_checks,'navigation':'PASS','application_source':'UNCHANGED','commerce_tests':'NOT RUN'})
write(OUT/'Dental_Shop_Final_Validation_Report.md',read(report))
print(json.dumps({'status':'PASS','checks':len(checks),'packages':package_checks,'validation_report':str(OUT/'Dental_Shop_Final_Validation_Report.md')},ensure_ascii=False,indent=2))

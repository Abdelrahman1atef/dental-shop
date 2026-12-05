"""Deterministic preservation checks; not a substitute for semantic review."""
from pathlib import Path
import collections,hashlib,json,re,urllib.parse,zipfile
R=Path(__file__).resolve().parents[1]
def read(p): return p.read_text(encoding='utf-8-sig')
model=json.loads(read(R/'architecture/supporting/model.json'))
ownership=json.loads(read(R/'audit/requirement-ownership.json'))
features={p.stem:read(p) for p in (R/'features').glob('F[0-9][0-9].md')}
alltext='\n'.join(features.values())
checks={}; exceptions=[]
for kind in ('fr','br'):
    for rec in model[kind]:
        t=features[Path(ownership[rec['id']]).stem]
        heading=re.search(r'^### '+re.escape(rec['id'])+r'(?: - .*?)?\n(.*?)(?=^### |^## |\Z)',t,re.M|re.S)
        assert heading,rec['id']
        for key,value in rec.items():
            if key in ('id','name') or value=='': continue
            if str(value) not in heading.group(): exceptions.append({'id':rec['id'],'field':key,'source_value':value,'owner':ownership[rec['id']]})
checks['FR_count']=len(re.findall(r'^### FR-',alltext,re.M))
checks['BR_count']=len(re.findall(r'^### BR-',alltext,re.M))
checks['test_count']=len(re.findall(r'^### TC-',alltext,re.M))
checks['entity_count']=len(re.findall(r'^- \*\*entity:\*\*',alltext,re.M))
checks['field_count']=len(re.findall(r'^- `[^`]+`: type=',alltext,re.M))
missing_fields=[]
for field in model['fields']:
    entity=field['entity']; name=field['field']
    matches=[t for t in features.values() if f'- **entity:** {entity}\n' in t]
    assert len(matches)==1,entity
    section=matches[0].split(f'### {entity}\n',1)[1].split('\n### ',1)[0]
    line=next((l for l in section.splitlines() if l.startswith(f'- `{name}`:')),None)
    if not line or any(str(v) not in line for k,v in field.items() if k not in ('entity','field')): missing_fields.append(field)
checks['field_attribute_mismatches']=missing_fields
checks['FR_BR_literal_differences']=exceptions
checks['relationships']=len(json.loads(read(R/'architecture/relationships.json')))
checks['GAP_records']=len(model['decisions'])
checks['owner_addenda']=len(model['versioned_owner_addenda'])
checks['dependencies']=len(model['dependencies'])
checks['visual_baseline']='LEGACY / SUPERSEDED; replacement deferred until business documentation corrections'
checks['screen_count_target']='NONE; historical count retired by owner'
checks['design_reset_manifest']=json.loads(read(R/'audit/design-reset-manifest.json'))
broken=[]
for p in R.rglob('*.md'):
    rel=p.relative_to(R)
    if any(x in rel.parts for x in ('archive','audit','evidence-v39','approvals','supporting','figma-builder')): continue
    for target in re.findall(r'\[[^\]]*\]\(([^)]+)\)',read(p)):
        if re.match(r'\w+://',target) or target.startswith('#'): continue
        path=urllib.parse.unquote(target.split('#')[0])
        if not (p.parent/path).exists(): broken.append({'file':rel.as_posix(),'target':target})
checks['broken_navigation_links']=broken
with zipfile.ZipFile(R/'archive/consolidation-recovery.zip') as z:
    toolrows=[x for x in json.loads(z.read('RECOVERY_MANIFEST.json')) if x['path'].startswith('figma-builder/')]
    checks['tooling_unchanged']=all(hashlib.sha256((R/x['path']).read_bytes()).hexdigest()==x['sha256'] for x in toolrows)
    checks['tooling_files_checked']=len(toolrows)
checks['semantic_acceptance']='INCOMPLETE: literal equality checks preserve source record attributes, not all narrative decisions or visual meaning'
checks['application_acceptance_tests']='NOT RUN; Figma harness is not commerce implementation validation'
(R/'audit/acceptance-validation.json').write_text(json.dumps(checks,ensure_ascii=False,indent=2),encoding='utf-8')
print(json.dumps(checks,ensure_ascii=False,indent=2))
assert (checks['FR_count'],checks['BR_count'],checks['test_count'],checks['entity_count'],checks['field_count'])==(75,69,90,64,353)
assert not missing_fields and not broken and checks['tooling_unchanged']

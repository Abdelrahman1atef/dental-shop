"""Export active documentation separately from recoverable history."""
from pathlib import Path
import hashlib,json,zipfile,collections
R=Path(__file__).resolve().parents[1]
out=R.parent/'output/documentation';out.mkdir(parents=True,exist_ok=True)
excluded={'archive','audit'}
active=[p for p in R.rglob('*') if p.is_file() and p.relative_to(R).parts[0] not in excluded]
# Include only navigation-referenced audit evidence in developer export.
active += [R/'audit'/n for n in ('checkpoint.md','requirement-ownership.json','cleanup-disposition.json','acceptance-validation.json')]
manifest=[]
recovery=json.loads((R/'audit/cleanup-disposition.json').read_text(encoding='utf-8'))['files']
sources=collections.defaultdict(list)
for x in recovery: sources[x['sha256']].append(x['path'])
for p in sorted(active):
    data=p.read_bytes();sha=hashlib.sha256(data).hexdigest();rel=p.relative_to(R).as_posix()
    manifest.append({'path':rel,'bytes':len(data),'sha256':sha,'source_paths':sources.get(sha,[]),'role':'frozen supporting evidence' if any(s in p.parts for s in ('supporting','approvals','evidence-v39')) else 'maintained specification or necessary tooling/audit navigation'})
meta={'status':'CONSOLIDATED WORKING BASELINE - FINAL SEMANTIC ACCEPTANCE INCOMPLETE','files':manifest,'historical_archive':'dental-shop-historical-evidence.zip','authority':'docs/governance/authority.md','synchronization':'docs/architecture/representation-policy.md'}
(out/'source-provenance.json').write_text(json.dumps(meta,ensure_ascii=False,indent=2),encoding='utf-8')
with zipfile.ZipFile(out/'dental-shop-active-documentation.zip','w',zipfile.ZIP_DEFLATED) as z:
    for p in active:z.write(p,'docs/'+p.relative_to(R).as_posix())
    z.write(out/'source-provenance.json','source-provenance.json')
with zipfile.ZipFile(out/'dental-shop-historical-evidence.zip','w',zipfile.ZIP_DEFLATED) as z:
    for p in (R/'archive').glob('*'):
        if p.is_file(): z.write(p,'archive/'+p.name)
    for p in (R/'audit').glob('*'):
        if p.is_file():z.write(p,'audit/'+p.name)
for name in ('dental-shop-active-documentation.zip','dental-shop-historical-evidence.zip'):
    with zipfile.ZipFile(out/name) as z:assert z.testzip() is None
tree=['# Final documentation tree','','```text','docs/']
for folder in sorted({p.relative_to(R).parts[0] for p in R.rglob('*') if p.is_file()}):
    target=R/folder
    if target.is_file():tree.append('  '+folder)
    else:
        items=[p for p in target.rglob('*') if p.is_file()]
        tree.append(f'  {folder}/ ({len(items)} files)')
        if folder not in ('audit','archive','figma-builder'):
            for p in sorted(items):tree.append('    '+p.relative_to(target).as_posix())
tree+=['```','','Counts exclude temporary render output and export ZIPs. Original inventory: 539 files; continuation snapshot: 543. Pre-cleanup non-audit/non-archive tree: 601 files. Final non-audit/non-archive active tree: '+str(len([p for p in active if p.relative_to(R).parts[0]!='audit']))+' files. 557 original active paths removed after recovery verification; 52 supporting artifacts promoted. 472 records archived as historical evidence; 33 superseded development records. Full move/removal paths and hashes: cleanup-disposition.json.','','Active export includes four navigation-referenced audit files and source-provenance.json. Frozen supporting evidence retains historical relative references; the corresponding complete source context is recoverable in the separate historical ZIP. Semantic acceptance remains incomplete.']
(R/'audit/final-tree.md').write_text('\n'.join(tree)+'\n',encoding='utf-8')
print(json.dumps({'active_tree_files':len([p for p in active if p.relative_to(R).parts[0]!='audit']),'active_export_files':len(active)+1,'output':str(out)}))

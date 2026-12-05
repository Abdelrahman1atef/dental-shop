"""Archive recoverable historical copies; never delete unique evidence.
Run from repository root. A verified pre-cleanup snapshot is required before mutation.
"""
from pathlib import Path
import hashlib,json,zipfile,collections
R=Path(__file__).resolve().parents[1]
def sha(b): return hashlib.sha256(b).hexdigest()
snapshot=R/'archive/consolidation-recovery.zip'
if snapshot.exists(): raise SystemExit('Snapshot exists; inspect checkpoint instead of repeating cleanup.')
files=[p for p in R.rglob('*') if p.is_file() and 'archive' not in p.relative_to(R).parts and 'audit' not in p.relative_to(R).parts]
manifest=[{'path':p.relative_to(R).as_posix(),'sha256':sha(p.read_bytes()),'bytes':p.stat().st_size} for p in files]
with zipfile.ZipFile(snapshot,'w',zipfile.ZIP_DEFLATED) as z:
    for p in files: z.write(p,p.relative_to(R).as_posix())
    z.writestr('RECOVERY_MANIFEST.json',json.dumps(manifest,indent=2))
with zipfile.ZipFile(snapshot) as z:
    assert z.testzip() is None
    assert all(sha(z.read(x['path']))==x['sha256'] for x in manifest)

# Preserve originals in recovery ZIP. Promote only supporting artifacts and approval evidence.
handoff=next((R/'sources/handoff-v1.1').iterdir())
dev=handoff/'Development_Documentation_v1_1'
mapping={}
for p in dev.iterdir():
    if p.suffix in ('.xlsx','.drawio','.svg','.pdf') or p.name in ('08_API_Integration_Specs.md','Design_Gates_After_C02_2026-11-22.md'):
        mapping[p]=R/'architecture/supporting'/p.name
mapping[dev/'_data/model.json']=R/'architecture/supporting/model.json'
for p in (handoff/'Approved_Owner_Decisions_After_v39').iterdir():
    if p.is_file(): mapping[p]=R/'governance/approvals'/p.name
mapping[handoff/'Governance_v39_Original_UNMODIFIED.zip']=R/'governance/approvals/Governance_v39_Original_UNMODIFIED.zip'
v39=next((R/'_extract_decisions').iterdir())
for p in v39.iterdir():
    if p.is_file(): mapping[p]=R/'governance/evidence-v39'/p.name

for old,new in mapping.items():
    new.parent.mkdir(parents=True,exist_ok=True)
    assert not new.exists()
    new.write_bytes(old.read_bytes())
    assert sha(new.read_bytes())==sha(old.read_bytes())

removed=[]
for p in files:
    rel=p.relative_to(R)
    candidate=rel.parts[0] in ('_extract_decisions','_extract_devdocs','sources') or (len(rel.parts)==1 and (p.suffix in ('.zip','.xlsx') or p.name in ('Dental_Pilot_Design_System_Screen_Inventory_and_Content_Plan_v0_1_AR.md','Gap_Review_Report_2026-11-22.md')))
    if not candidate: continue
    with zipfile.ZipFile(snapshot) as z: assert z.read(rel.as_posix())==p.read_bytes()
    # Exact path checked inside docs; no recursive or computed-directory deletion.
    assert p.resolve().is_relative_to(R.resolve())
    p.unlink(); removed.append(rel.as_posix())
for folder in ('_extract_decisions','_extract_devdocs','sources'):
    for p in sorted((R/folder).rglob('*'),key=lambda p:len(p.parts),reverse=True):
        if p.is_dir() and not any(p.iterdir()): p.rmdir()
    if not any((R/folder).iterdir()): (R/folder).rmdir()

# Update active links only. Immutable approval/evidence bytes retain original relative context.
for p in R.rglob('*.md'):
    rel=p.relative_to(R)
    if any(x in rel.parts for x in ('archive','audit','evidence-v39','approvals','supporting','figma-builder')): continue
    t=p.read_text(encoding='utf-8-sig')
    import os
    for old,new in mapping.items():
        oldrel=os.path.relpath(old,p.parent).replace('\\','/')
        newrel=os.path.relpath(new,p.parent).replace('\\','/')
        t=t.replace(']('+oldrel+')',']('+newrel+')')
    p.write_text(t,encoding='utf-8')
counts=collections.Counter()
for x in manifest:
    old=R/x['path']
    if old in mapping:
        x.update(disposition='ACTIVE - necessary supporting specification or executable tooling',destination=mapping[old].relative_to(R).as_posix())
    elif x['path'] in removed:
        status='SUPERSEDED' if '_extract_devdocs/' in x['path'] or 'Development_Documentation' in x['path'] else 'ARCHIVED - historical evidence'
        x.update(disposition=status,destination='archive/consolidation-recovery.zip!/'+x['path'])
    else: x.update(disposition='ACTIVE - necessary supporting specification or executable tooling' if x['path'].startswith('figma-builder/') else 'ACTIVE - authoritative documentation',destination=x['path'])
    counts[x['disposition']]+=1
(R/'audit/cleanup-disposition.json').write_text(json.dumps({'before_files_excluding_audit_archive':len(files),'dispositions':dict(counts),'removed_active_paths':removed,'files':manifest},ensure_ascii=False,indent=2),encoding='utf-8')
print(json.dumps({'snapshot_verified':len(manifest),'removed_active_copies':len(removed),'promoted_supporting_files':len(mapping),'dispositions':dict(counts)}))

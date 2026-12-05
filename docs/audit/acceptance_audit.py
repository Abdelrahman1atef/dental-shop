"""Read-only source comparison and recoverability checks. Run from repository root."""
from pathlib import Path
import collections, difflib, hashlib, io, json, zipfile
import fitz

ROOT = Path(__file__).resolve().parents[1]
def digest(data): return hashlib.sha256(data).hexdigest()
def write(name, value):
    (ROOT / 'audit' / name).write_text(json.dumps(value, ensure_ascii=False, indent=2), encoding='utf-8')

def main():
    original = json.loads((ROOT/'audit/original-inventory.json').read_text(encoding='utf-8-sig'))
    backup = zipfile.ZipFile(ROOT/'archive/pre-restructure-backup.zip')
    recovery = []
    for row in original:
        data = backup.read(row['path'])
        recovery.append({'path': row['path'], 'sha256': digest(data), 'pass': digest(data)==row['sha256']})
    assert all(r['pass'] for r in recovery)
    write('backup-recovery.json', {'original_files':len(original),'backup_members':len(backup.namelist()),'crc_error':backup.testzip(),'files':recovery})
    unique = {}; aliases = collections.defaultdict(list)
    def register(path, data):
        sha = digest(data); aliases[sha].append(path)
        if sha in unique: return
        unique[sha] = (path, data)
        if path.lower().endswith('.zip'):
            with zipfile.ZipFile(io.BytesIO(data)) as z:
                for item in z.infolist():
                    if not item.is_dir(): register(path+'!/'+item.filename, z.read(item))
    for name in backup.namelist(): register(name, backup.read(name))
    for f in (ROOT/'sources').rglob('*'):
        if f.is_file(): register(f.relative_to(ROOT).as_posix(),f.read_bytes())
    groups = collections.defaultdict(list)
    for sha,(path,data) in unique.items():
        if path.endswith('.md'): groups[path.split('/')[-1]].append((sha,path,data.decode('utf-8-sig',errors='replace')))
    comparisons=[]; pdfs=[]
    with zipfile.ZipFile(ROOT/'audit/source-review-evidence.zip','w',zipfile.ZIP_DEFLATED) as out:
        for name, items in sorted(groups.items()):
            if len(items)<2: continue
            # Compare each distinct version to the latest available authority candidate.
            items.sort(key=lambda x: ('handoff-v1.1' in x[1], 'Archive/' not in x[1], 'v39' in x[1], x[1]))
            base=items[-1]
            for old in items[:-1]:
                diff=''.join(difflib.unified_diff(old[2].splitlines(True),base[2].splitlines(True),fromfile=old[1],tofile=base[1]))
                target='diffs/'+old[0]+'-'+base[0]+'.diff'
                out.writestr(target,diff)
                comparisons.append({'source':old[1],'comparison':base[1],'diff':target,'old_sha256':old[0],'new_sha256':base[0],'review':'CONTENT DIFF GENERATED; semantic adjudication pending'})
        for sha,(path,data) in unique.items():
            if not path.lower().endswith('.pdf'): continue
            row={'path':path,'sha256':sha,'aliases':aliases[sha],'visual_review':'PENDING'}
            try:
                doc=fitz.open(stream=data,filetype='pdf'); row['pages']=len(doc)
                texts=[]
                for i,page in enumerate(doc):
                    texts.append({'page':i+1,'text':page.get_text(),'annotations':[a.info for a in (page.annots() or [])]})
                    out.writestr(f'pdf/{sha}/page-{i+1:03d}.png',page.get_pixmap(matrix=fitz.Matrix(1.25,1.25)).tobytes('png'))
                out.writestr(f'pdf/{sha}/text.json',json.dumps(texts,ensure_ascii=False,indent=2))
                row['text_characters']=sum(len(t['text']) for t in texts)
                row['extraction']='PASS; not semantic acceptance'
            except Exception as e: row['inaccessible']=str(e)
            pdfs.append(row)
    write('historical-comparisons.json',comparisons)
    write('pdf-review.json',pdfs)
    write('unique-source-index.json',[{'sha256':s,'paths':p} for s,p in aliases.items()])
    print(json.dumps({'backup_original_verified':len(recovery),'unique_sources':len(unique),'content_diffs':len(comparisons),'unique_pdfs':len(pdfs),'pdf_pages':sum(p.get('pages',0) for p in pdfs)}))

if __name__=='__main__': main()

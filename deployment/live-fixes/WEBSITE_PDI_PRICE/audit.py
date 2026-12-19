import os, re, sys
from pathlib import Path
root=Path(sys.argv[1]).resolve()
assert (root/'artisan').is_file() and 'staging' in root.name.lower()
# Bounded staging-only scan. No database records, env files, keys, or secrets.
domain=root.parent
candidates=[root/'public', domain/'public_html'/'staging',domain/'staging',domain/'staging_html',domain.parent/'staging.assammotors.com'/'public_html']
for p in domain.iterdir():
    if p.is_dir() and 'staging' in p.name.lower() and p.resolve()!=root and not any(x in p.name.lower() for x in ('backup','bak','old','archive')):
        candidates.append(p)
roots=[]
for p in candidates:
    if p.is_dir() and p.resolve() not in roots:
        roots.append(p.resolve())
        print('STAGING_CANDIDATE',str(p.relative_to(domain)) if p.is_relative_to(domain) else p.name)
pattern=re.compile(r'pre[- ]?delivery inspection|book pdi|pdi[_-]?(price|amount|discount|rate|fee)|pdiPrice|pdiAmount|pdiDiscount|\b1125\b|\b1,125\b',re.I)
exclude=re.compile(r'password|secret|api[_-]?key|private[_-]?key|authorization|bearer|credential|token|database|webhook',re.I)
skip={'vendor','node_modules','storage','uploads','images','img','media','cache','logs','backups','backup','.git','tests','staff'}
seen=set(); hits=0
for top in roots:
    for folder, dirs, files in os.walk(top,followlinks=False):
        dirs[:]=[d for d in dirs if not d.startswith('.') and d.lower() not in skip and not any(x in d.lower() for x in ('backup','archive','bak_'))]
        for filename in files:
            p=Path(folder)/filename
            if p.suffix.lower() not in ('.html','.js','.php','.json','.blade.php') or p.is_symlink(): continue
            if any(x in filename.lower() for x in ('config','secret','connection','credential','env','account','backup')): continue
            try:
                if p.stat().st_size>2_000_000: continue
                if p.resolve() in seen: continue
                seen.add(p.resolve())
                s=p.read_text(errors='replace')
            except OSError: continue
            lines=s.splitlines(); matches=[(i+1,l) for i,l in enumerate(lines) if pattern.search(l)]
            if not matches: continue
            hits+=1
            rel=os.path.relpath(p,domain)
            print('PDI_SOURCE',rel,'MATCHES',len(matches))
            for i,l in matches[:20]:
                # Public webpage markup and public JS can be reviewed; backend only structural marker.
                if p.suffix.lower() in ('.js','.html') and not exclude.search(l):
                    if len(l)>380:
                        m=pattern.search(l);l=l[max(0,m.start()-100):m.end()+130]
                    print(f'  {i}: {l.strip()[:380]}')
                else:
                    print(f'  {i}: pricing/service marker')
            if hits>=45: break
        if hits>=45: break
    if hits>=45: break
print('PDI_SOURCE_MATCH_COUNT',hits)
for location in (root/'routes'/'web.php', root/'resources'/'views'/'erp'/'configuration.blade.php'):
    print('ERP_ANCHOR',str(location.relative_to(root)),location.is_file())
    if location.is_file() and location.suffix=='.php':
        for i,l in enumerate(location.read_text(errors='replace').splitlines(),1):
            if ('configuration' in l.lower() or 'admin' in l.lower() and 'middleware' in l.lower()) and not exclude.search(l) and len(l)<300:
                print(f'  {i}: {l.strip()}')
print('READ_ONLY_COMPLETE')

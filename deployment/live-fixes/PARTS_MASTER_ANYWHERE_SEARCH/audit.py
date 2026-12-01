#!/usr/bin/env python3
from pathlib import Path
import re,sys,subprocess
root=Path(sys.argv[1]).resolve()
assert root.name.endswith('staging') and (root/'artisan').is_file()
print('PARTS_MASTER_ROUTE_TRACE')
for p in [root/'routes/web.php',root/'routes/api.php']:
 if not p.is_file():continue
 for n,l in enumerate(p.read_text(errors='replace').splitlines(),1):
  if re.search(r"part.master|erp\.parts|native.parts|parts.*index|Part.*Controller",l,re.I):print(p.name,n,l)
for p in (root/'app/Http/Controllers').rglob('*.php'):
 if not re.search(r'part|master|native|configuration|inventory|dashboard',p.name,re.I):continue
 s=p.read_text(errors='replace')
 if not re.search(r"parts_master|PartMaster::|function parts\b|function partsIndex\b",s):continue
 lines=s.splitlines()
 hits=[i for i,l in enumerate(lines) if re.search(r"function\s+\w*part\w*\s*\(|function\s+index\s*\(|part_name|part_code|parts_master|PartMaster::",l,re.I)]
 if not hits:continue
 idx=set()
 for i in hits:
  if re.search(r"function\s+\w*part\w*\s*\(|function\s+index\s*\(",lines[i],re.I):
   end=next((j for j in range(i+1,len(lines)) if re.match(r"\s*(public|private|protected)\s+function\s+",lines[j])),min(len(lines),i+100))
   idx.update(range(i,min(end,i+120)))
  else:idx.update(range(max(0,i-5),min(len(lines),i+9)))
 if len(idx)>450:idx=set(sorted(idx)[:450])
 print('CONTROLLER',p.relative_to(root))
 for i in sorted(idx):print(f'{i+1}: {lines[i]}')
for p in (root/'resources/views').rglob('*.blade.php'):
 if not re.search(r'part|master|native',str(p.relative_to(root)),re.I) or re.search(r'purchase|job.card|estimate',str(p.relative_to(root)),re.I):continue
 s=p.read_text(errors='replace')
 if not re.search(r'parts master|part_name|part_code',s,re.I):continue
 lines=s.splitlines()
 hits=[i for i,l in enumerate(lines) if re.search(r'Parts Master|name=["\x27](q|search)["\x27]|startsWith\(|\.includes\(|search|filter|pagination|links\(',l,re.I)]
 if not hits:continue
 print('VIEW',p.relative_to(root))
 idx=set()
 for i in hits[:60]:idx.update(range(max(0,i-3),min(len(lines),i+6)))
 for i in sorted(idx):print(f'{i+1}: {lines[i][:1000]}')
print('PARTS_MASTER_SEARCH_AUDIT_COMPLETE_NO_WRITES')

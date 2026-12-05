#!/usr/bin/env python3
from pathlib import Path
import sys,re
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for rel in ['app/Http/Controllers/Web/AdminOslPurchaseBatchController.php','app/Http/Controllers/Web/AdminPurchasePageController.php']:
 p=root/rel
 assert p.is_file(),rel
 s=p.read_text()
 print('FILE',rel)
 if 'OslPurchaseBatch' in rel:print(s)
 else:
  lines=s.splitlines()
  for i,l in enumerate(lines):
   if re.search(r'function\s+(edit|update)\s*\(',l):
    end=next((j for j in range(i+1,len(lines)) if re.match(r'\s*(public|private|protected)\s+function\s+',lines[j])),len(lines))
    print('\n'.join(lines[i:end]))
print('OSL_BATCH_CONTROLLER_AUDIT_PASS')

#!/usr/bin/env python3
from pathlib import Path
import sys,re
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for rel in ['resources/views/purchases/index.blade.php','resources/views/sales-register/index.blade.php']:
 p=root/rel;print('FILE',rel);print(p.read_text(errors='replace'))
p=root/'app/Http/Controllers/Web/AdminPurchasePageController.php'
s=p.read_text(errors='replace').splitlines()
for i,l in enumerate(s):
 if re.search(r'function\s+(index|.*[Rr]egister|.*[Bb]atch|.*[Rr]eturn)\s*\(',l):
  end=next((j for j in range(i+1,len(s)) if re.match(r'\s*(public|private|protected)\s+function',s[j])),len(s))
  print('METHOD',i+1);print('\n'.join(s[i:end]))
print('PURCHASE_REGISTER_AUDIT_COMPLETE')

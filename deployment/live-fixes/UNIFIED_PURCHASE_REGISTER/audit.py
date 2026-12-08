#!/usr/bin/env python3
from pathlib import Path
import sys,re
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for p in [root/'app/Http/Controllers/Web/AdminPurchasePageController.php',*list((root/'app').rglob('PurchaseService.php'))]:
 print('SOURCE',p.relative_to(root))
 lines=p.read_text(errors='replace').splitlines()
 for i,l in enumerate(lines):
  if re.search(r'function\s+(index|am253Rows|historyBills|history|.*[Ff]ilter.*)\s*\(',l):
   end=next((j for j in range(i+1,len(lines)) if re.match(r'\s*(public|private|protected)\s+function',lines[j])),len(lines))
   print('\n'.join(lines[i:end]))
print('PURCHASE_DATA_AUDIT_COMPLETE')

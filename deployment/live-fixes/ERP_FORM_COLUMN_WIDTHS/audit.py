#!/usr/bin/env python3
from pathlib import Path
import sys,re
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for i,l in enumerate((root/'routes/web.php').read_text(errors='replace').splitlines(),1):
 if re.search(r'->name\(.+(purchase|sales|estimate|job.cards|payment|receipt|invoice|parts|labour|osl|ledger|expenses|customer|vendor|configuration)',l,re.I):print('ROUTE',i,l[:500])
for p in (root/'resources/views').rglob('*.blade.php'):
 rel=str(p.relative_to(root))
 if not re.search(r'purchases/|sales-register/|estimates/|job-cards/|payments/|money-receipts/|counter-sales/|workshop-controls/|osl-masters/|admin/native/|expenses/|vendors/|procurement/|purchase-returns/',rel):continue
 s=p.read_text(errors='replace')
 if '<table' not in s:continue
 for m in re.finditer(r'<table\b[^>]*>(.*?)</table>',s,re.S|re.I):
  t=m.group(1)
  h=re.search(r'<thead\b[^>]*>(.*?)</thead>',t,re.S|re.I)
  if not h:continue
  cells=re.findall(r'<th\b[^>]*>(.*?)</th>',h.group(1),re.S|re.I)
  labels=[' '.join(re.sub(r'<[^>]*>',' ',x).split()) for x in cells]
  print('HEADERS',rel,repr(labels)[:1800])
print('ERP_MODULE_CATALOG_AUDIT_COMPLETE')

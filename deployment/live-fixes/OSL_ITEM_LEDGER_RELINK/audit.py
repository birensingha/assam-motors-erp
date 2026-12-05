#!/usr/bin/env python3
from pathlib import Path
import sys,re
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for l in (root/'routes/web.php').read_text().splitlines():
 if re.search(r'item.*ledger|ledger.*item|osl.*admin|osl.*save',l,re.I):print('ROUTE',l)
for p in (root/'app').rglob('*.php'):
 s=p.read_text(errors='replace')
 if p.name=='AdminJobCardOslLineController.php':
  print('CURRENT_OSL_CONTROLLER',p.relative_to(root));print(s)
 elif re.search(r'item.transaction.ledger|itemTransactionLedger|itemLedger|masterItemLedger|item-ledger|ItemLedger',s,re.I):
  print('LEDGER_FILE',p.relative_to(root))
  lines=s.splitlines()
  if len(lines)<650:print(s)
  else:
   ix=set()
   for i,l in enumerate(lines):
    if re.search(r'function\s+\w*(?:ledger|transaction)\w*\s*\(',l,re.I):
     end=next((j for j in range(i+1,len(lines)) if re.match(r'\s*(public|private|protected)\s+function',lines[j])),len(lines))
     ix.update(range(i,end))
   for i in sorted(ix):print(str(i+1)+': '+lines[i])
print('OSL_LEDGER_SOURCE_AUDIT_COMPLETE_NO_WRITES')

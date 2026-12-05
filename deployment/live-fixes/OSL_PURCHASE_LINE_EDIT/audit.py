#!/usr/bin/env python3
"""Read-only trace of OSL supplier invoice correction, line additions and finance safeguards."""
from pathlib import Path
import re,sys
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
routes=root/'routes/web.php'
for n,l in enumerate(routes.read_text().splitlines(),1):
 if re.search(r'osl.edit|osl.update|osl.purchase|osl-edit|osl-update|purchase.*edit|purchase.*update',l,re.I):print('ROUTE',n,l)
for p in (root/'app/Http/Controllers').rglob('*.php'):
 s=p.read_text(errors='replace')
 if not re.search(r'Financial editing locked|function\s+\w*osl\w*(?:Edit|Update)|function\s+\w*(?:edit|update)\w*osl|osl-edit|osl_edit|oslEdit',s,re.I):continue
 print('CONTROLLER',p.relative_to(root))
 lines=s.splitlines();ix=set()
 for i,l in enumerate(lines):
  if re.search(r'function\s+\w*(?:osl|purchase|lock|payment|audit)\w*\s*\(',l,re.I):
   end=next((j for j in range(i+1,len(lines)) if re.match(r'\s*(?:public|private|protected)\s+function\s+',lines[j])),len(lines))
   if re.search(r'edit|update|lock|payment|audit|store|save|create',l,re.I):
    ix.update(range(i,end))
  if re.search(r'Financial editing locked|Closed, Invoiced or Cancelled|osl-edit',l,re.I):ix.update(range(max(0,i-15),min(len(lines),i+20)))
 for i in sorted(ix):print(str(i+1)+': '+lines[i])
for p in (root/'resources/views').rglob('*.blade.php'):
 if not re.search(r'osl|purchase',p.name,re.I):continue
 s=p.read_text(errors='replace')
 if 'Edit OSL Purchase' in s and re.search(r'Financial editing locked|Add Line|Supplier bill correction',s,re.I):
  print('VIEW',p.relative_to(root))
  for i,l in enumerate(s.splitlines(),1):print(str(i)+': '+l)
print('OSL_EDIT_SOURCE_AUDIT_COMPLETE_NO_WRITES')

#!/usr/bin/env python3
from pathlib import Path
import sys,re
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for rel in ['app/Services/PaidInvoiceAdvanceService.php','app/Http/Controllers/Web/AdminReturnToJobCardController.php','app/Http/Controllers/Web/AdminPaidInvoiceAdvancePageController.php']:
 p=root/rel
 print('SOURCE',rel,p.exists())
 if p.exists():print(p.read_text(errors='replace'))
p=root/'app/Http/Controllers/Web/AdminJobCardLifecyclePageController.php'
s=p.read_text(errors='replace').splitlines()
for i,l in enumerate(s):
 if re.search(r'function\s+(reopenClosed|createInvoice)\s*\(',l):
  end=next((j for j in range(i+1,len(s)) if re.match(r'\s*(public|private|protected)\s+function',s[j])),len(s))
  print('LIFECYCLE',l);print('\n'.join(s[i:end]))
for p in (root/'resources/views').rglob('*.blade.php'):
 s=p.read_text(errors='replace')
 if 'FINANCE REVIEW REQUIRED' in s or 'Finance review required' in s or 'am63HasReceipt' in s or 'credit-note-paid' in s:
  print('VIEW',p.relative_to(root))
  lines=s.splitlines();ix=set()
  for i,l in enumerate(lines):
   if re.search(r'am63|am61|return.to.jc|FINANCE REVIEW REQUIRED|Finance review required|credit-note-paid',l,re.I) and not l.startswith('.'):
    ix.update(range(max(0,i-2),min(len(lines),i+3)))
  for i in sorted(ix):print(str(i+1)+': '+lines[i][:2000])
for i,l in enumerate((root/'routes/web.php').read_text(errors='replace').splitlines(),1):
 if re.search(r'return-to-jc|credit-note-paid',l):print('ROUTE',i,l)
print('PAID_RETURN_SOURCE_AUDIT_COMPLETE')

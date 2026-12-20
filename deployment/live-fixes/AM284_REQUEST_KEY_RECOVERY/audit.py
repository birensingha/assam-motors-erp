#!/usr/bin/env python3
"""AM284 readonly: inspect Payment Voucher request key creation/draft restore.
Print only source code (no customer information, no records or DB writes).
"""
from pathlib import Path
import sys,re
root=Path(sys.argv[1]).expanduser().resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit("AM284_STOP_NOT_STAGING")
files=[
 root/'resources/views/payments/create.blade.php',
 root/'public/js/payment-voucher.js',
 root/'app/Services/StaffNewReferencePaymentService.php',
 root/'app/Http/Controllers/Web/AdminExpensePaymentPageController.php',
]
pat=re.compile(r'(request.key|requestKey|uuid|randomUUID|localStorage|sessionStorage|draft|restore|discard|beforeunload|unsaved|POST STAFF NEW REFERENCE|This request key belongs to another payment|reload the form)',re.I)
for p in files:
 if not p.exists():
  print('MISSING',p.relative_to(root));continue
 lines=p.read_text('utf8',errors='replace').splitlines()
 print('FILE',p.relative_to(root),'LINES',len(lines))
 hits=[i for i,line in enumerate(lines) if pat.search(line)]
 keep=set()
 for i in hits:
  a=max(0,i-5);b=min(len(lines),i+7)
  keep.update(range(a,b))
 # Cap source volume but keep contiguous relevant contexts
 for i in sorted(keep)[:1200]:
  line=lines[i].rstrip()
  if re.search(r'\b(password|secret|smtp|auth[_-]?token|private.key)\b',line,re.I):continue
  print(f'L{i+1} {line[:350]}')
print("AM284_PAYMENT_KEY_SOURCE_AUDIT_NO_FINANCIAL_WRITES")

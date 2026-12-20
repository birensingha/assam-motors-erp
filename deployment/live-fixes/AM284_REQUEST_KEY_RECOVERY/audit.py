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
 root/'public/js/am254-global-form-autosave.js',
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

# Find shared browser-draft helper and UUID restore behavior, limited scope.
lookfor=['Unsaved browser draft','Restore Draft','Discard Draft','request_key','draft:payment','payment-form']
for subdir in [root/'resources/views',root/'public/js']:
 if not subdir.exists():continue
 results=[]
 for p in subdir.rglob('*'):
  if not p.is_file() or p.suffix not in ('.php','.js'):continue
  if p.stat().st_size>700000:continue
  t=p.read_text('utf8',errors='replace')
  matches=[(i,l) for i,l in enumerate(t.splitlines(),1) if any(s.lower() in l.lower() for s in lookfor)]
  if any(any(needle.lower() in line.lower() for needle in ['Unsaved browser draft','Restore Draft','Discard Draft']) for _,line in matches):
   results.append((p,matches))
 for p,matches in results[:14]:
  print('DRAFT_HELPER',p.relative_to(root))
  for num,line in matches[:120]:
   if not re.search(r'password|secret|auth[_-]?token|private.key',line,re.I):
    print(f'D{num} {line.strip()[:340]}')

p=root/'public/js/am254-global-form-autosave.js'
if p.exists():
 lines=p.read_text('utf8',errors='replace').splitlines()
 print('DRAFT_SKIP_CONTROL_LOGIC')
 for a,b in [(48,118),(260,280)]:
  for i in range(a-1,min(b,len(lines))):
   print(f'Q{i+1} {lines[i].strip()[:300]}')
print("AM284_PAYMENT_KEY_SOURCE_AUDIT_NO_FINANCIAL_WRITES")

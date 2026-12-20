#!/usr/bin/env python3
"""AM283 READ-ONLY targeted staging source inspection. No DB reads or writes."""
import pathlib,re,os,sys
root=pathlib.Path(sys.argv[1]).resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():
 raise SystemExit("AM283_NOT_STAGING")
files=[
 ("CONTROLLER",root/"app/Http/Controllers/Web/AdminExpensePaymentPageController.php",["storePayment","createPayment","showPayment"]),
 ("PAYMENT_SERVICE",root/"app/Services/ExpensePaymentService.php",["savePayment","createVoucher","resolveSource"]),
 ("PAYMENT_VIEW",root/"resources/views/payments/create.blade.php",[]),
 ("STAFF_FINANCE",root/"app/Http/Controllers/Web/AdminStaffFinanceLedgerController.php",["store","reverse"]),
 ("STAFF_PAYMENT",root/"app/Services/StaffPaymentVoucherService.php",["post","void"]),
 ("STAFF_EXPENSE_MULTI",root/"app/Services/StaffMultiExpensePaymentService.php",["post"]),
]
pattern=re.compile(r"AM231|AM230|AM240|AM226|am231-non-vendor|POSTING LOCKED|submit|STAFF|staff_id|source_type|staff-finance|payment-purpose|source-type|new.reference|NEW_REFERENCE|request_key|save\.disabled|voucher|ledger",re.I)
for label,p,methods in files:
 if not p.is_file():
  print("MISSING",label,str(p.relative_to(root)));continue
 lines=p.read_text("utf8",errors="replace").splitlines()
 print("FILE",label,str(p.relative_to(root)),"LINES",len(lines))
 target=set()
 if methods:
  for m in methods:
   start=next((i for i,v in enumerate(lines) if re.search(r"\bfunction\s+"+m+r"\s*\(",v)),None)
   if start is None:continue
   # curated method slices, excluding unrelated methods.
   size=145 if m in ["storePayment","savePayment","createVoucher"] else 70
   target.update(range(start,min(start+size,len(lines))))
 else:
  for i,v in enumerate(lines):
   if pattern.search(v):target.update(range(max(0,i-3),min(len(lines),i+4)))
 if label=="PAYMENT_VIEW":target.update(range(1909,min(2058,len(lines))))
 if label=="STAFF_PAYMENT":target.update(range(0,min(380,len(lines))))
 for i in sorted(target):
  line=lines[i].strip()
  if len(line)>380:line=line[:380]+" [truncated]"
  if re.search(r"\b(password|secret|private.key|api[_-]?key|mail_password)\b",line,re.I):continue
  print("L"+str(i+1),line)
print("AM283_AUDIT_COMPLETE_READ_ONLY")

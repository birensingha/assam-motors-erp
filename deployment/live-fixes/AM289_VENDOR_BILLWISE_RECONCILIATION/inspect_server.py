#!/usr/bin/env python3
"""Read-only source inspection to plan Tally-style vendor Billwise reconciliation UI."""
from pathlib import Path
import re,sys
root=Path(sys.argv[1]).expanduser().resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM289_STOP_NOT_STAGING')
for relative in [
 "routes/web.php",
 "app/Services/VendorService.php",
 "app/Http/Controllers/Web/AdminVendorLedgerController.php",
 "app/Http/Controllers/Web/AdminPaymentVoucherController.php",
 "app/Http/Controllers/Web/AdminWorkshopControlPageController.php",
 "resources/views/vendors/ledger.blade.php",
 "resources/views/vendor/ledger.blade.php",
 "resources/views/dashboard/vendor-ledger.blade.php",
 "resources/views/workshop/vendor-ledger.blade.php",
 "resources/views/payment-vouchers/show.blade.php",
 "resources/views/payment-vouchers/index.blade.php"
]:
 p=root/relative
 if not p.is_file(): continue
 lines=p.read_text(errors='replace').splitlines()
 print('FILE',relative,'LINES',len(lines))
 if relative=='routes/web.php':
  pat=r'vendor.*ledger|ledger.*vendor|payment.*voucher|configuration|^Route::'
 else:
  pat=r'(function |class |vendor\.ledger|Vendor Ledger|Bill.wise|bill.wise|allocation|payment.?voucher|ledger\(|route\(|route\(|@section|@extends|<form|<table|</table|<style|</style|@csrf|@method|purchase_ref)'
 matches=[i for i,s in enumerate(lines) if re.search(pat,s,re.I)]
 print('MATCH_COUNT',len(matches))
 for i in matches[:100]:
  line=lines[i].strip()
  if len(line)>280: line=line[:280]
  if re.search(r'secret|password|token|account_number|bank_account|authorization',line,re.I):continue
  print('L',i+1,line)
if (root/'app/Services/VendorService.php').is_file():
 p=root/'app/Services/VendorService.php'
 lines=p.read_text(errors='replace').splitlines()
 for i,s in enumerate(lines):
  if re.search(r'function (ledger|purchase|bill)|workshop_payment_allocations|source_reference',s,re.I):
   print('VENDOR_SERVICE_BLOCK',i+1)
   for n in range(max(0,i-3),min(len(lines),i+10)):
    v=lines[n].strip()
    if len(v)<260:print(' L',n+1,v)
print('AM289_READ_ONLY_SOURCE_INSPECTION_COMPLETE')

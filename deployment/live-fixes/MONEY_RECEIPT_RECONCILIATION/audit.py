#!/usr/bin/env python3
from pathlib import Path
import re,sys,subprocess
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for i,l in enumerate((root/'routes/web.php').read_text(errors='replace').splitlines(),1):
 if re.search(r'money.receipt|customer.payment|receipt.*alloc|advance',l,re.I):print('ROUTE',i,l[:700])
for p in (root/'app').rglob('*.php'):
 s=p.read_text(errors='replace')
 if re.search(r'MoneyReceipt|CustomerReceipt|CustomerPayment|ReceiptAllocation',p.name,re.I) or ('customer_payment_allocations' in s and re.search(r'function\s+\w*(allocat|reconcil|receipt)\w*\(',s,re.I)):
  print('SOURCE',p.relative_to(root))
  if len(s)<45000:print(s)
  else:
   ls=s.splitlines()
   for i,l in enumerate(ls):
    if re.search(r'function\s+\w*(allocat|reconcil|receipt|index|show|store|update)\w*\(',l,re.I):
     end=next((j for j in range(i+1,len(ls)) if re.match(r'\s*(public|private|protected)\s+(?:static\s+)?function',ls[j])),len(ls))
     print('\n'.join(ls[i:end])[:18000])
for p in (root/'resources/views').rglob('*.blade.php'):
 if 'money-receipts' in str(p) or re.search(r'receipt.*(?:edit|voucher|register)',p.name,re.I):
  print('VIEW',p.relative_to(root));print(p.read_text(errors='replace')[:28000])
code=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['customer_payments','customer_payment_allocations','customer_ledger','invoices','customer_advance_transfers','customer_advance_applications'] as $t){
echo 'SCHEMA '.$t.' '.json_encode(\Illuminate\Support\Facades\DB::select("SELECT COLUMN_NAME AS c,COLUMN_TYPE AS d,IS_NULLABLE AS n,COLUMN_DEFAULT AS v FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION",[$t])).PHP_EOL;
}
echo 'RECEIPT_GROUPS='.json_encode(\Illuminate\Support\Facades\DB::table('customer_payments')->selectRaw('reference_kind,payment_status,COUNT(*) AS n')->groupBy('reference_kind','payment_status')->get()).PHP_EOL;
echo 'RECEIPT_UNALLOCATED_COUNT='.\Illuminate\Support\Facades\DB::table('customer_payments')->where('payment_status','posted')->whereRaw('total_amount > allocated_amount')->count().PHP_EOL;
"""
subprocess.run(['php','-r',code],cwd=root,check=True)
print('MONEY_RECEIPT_RECONCILIATION_AUDIT_COMPLETE')

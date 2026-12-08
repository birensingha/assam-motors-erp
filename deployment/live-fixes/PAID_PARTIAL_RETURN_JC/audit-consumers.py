#!/usr/bin/env python3
from pathlib import Path
import sys,re,subprocess
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for folder in ['app','resources/views']:
 for p in (root/folder).rglob('*.php'):
  if p.name=='PaidInvoiceAdvanceService.php':continue
  s=p.read_text(errors='replace').splitlines()
  ix=set()
  for i,l in enumerate(s):
   if re.search(r'customer_advance_transfers|customer_advance_applications|ADVANCE_TRANSFER_OUT|ADVANCE_APPLIED|CUSTOMER_ADVANCE|original_receipt_ledger|original_allocation|money_receipt.*snapshot',l,re.I):
    ix.update(range(max(0,i-5),min(len(s),i+9)))
  if ix:
   print('ADVANCE_CONSUMER',p.relative_to(root))
   for i in sorted(ix):print(str(i+1)+': '+s[i][:1000])
p=root/'resources/views/job-cards/index.blade.php'
for i,l in enumerate(p.read_text(errors='replace').splitlines(),1):
 if 502<=i<=525:print('JC_REGISTER',i,l[:1300])
code=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo 'ADVANCE_FK='.json_encode(\Illuminate\Support\Facades\DB::select("SELECT TABLE_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME,CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_NAME IN ('customer_advance_transfers','customer_advance_applications') OR REFERENCED_TABLE_NAME IN ('customer_advance_transfers','customer_advance_applications')) AND REFERENCED_TABLE_NAME IS NOT NULL")).PHP_EOL;
echo 'ADVANCE_COUNT='.\Illuminate\Support\Facades\DB::table('customer_advance_transfers')->count().PHP_EOL;
"""
subprocess.run(['php','-r',code],cwd=root,check=True)
print('ADVANCE_CONSUMER_AUDIT_COMPLETE')

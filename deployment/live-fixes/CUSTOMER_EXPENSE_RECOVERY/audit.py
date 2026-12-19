#!/usr/bin/env python3
from pathlib import Path
import sys, re, subprocess
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
r=(root/'routes/web.php').read_text()
print('ROUTE_ANCHORS')
for i,l in enumerate(r.splitlines(),1):
 if re.search(r"customer-journals|erp\.expenses\.|customer.*ledger|money-receipt",l,re.I):print(i,l)
print('SOURCE_CONTEXT')
paths=set()
for folder in ['app/Http/Controllers/Web','app/Services','resources/views/expenses','resources/views/customer-journals','resources/views/customers']:
 for p in (root/folder).rglob('*'):
  if not p.is_file() or p.suffix!='.php':continue
  s=p.read_text(errors='replace')
  if folder.endswith('expenses') or folder.endswith('customer-journals') or re.search(r'Expense|CustomerLedger|CustomerAccount|MoneyReceipt',p.name,re.I) or ('workshop_expenses' in s and re.search(r'Profit|Account|Report|Ledger',p.name,re.I)):
   paths.add(p)
for p in sorted(paths):
 s=p.read_text(errors='replace').splitlines()
 pattern=r"function\s+(index|show|expenseCategories|store|create|ledger|customerLedger|void)\s*\(|workshop_expenses|expense_categories|customer_ledger|receipt.*reference|sum\(|\$totals|\$summary|expense_category|category_code|@forelse|@foreach|\$expense->(category|amount|total|status|payment_status)|<table|<thead|<tbody|Reference Type"
 hits=[i for i,l in enumerate(s) if re.search(pattern,l,re.I)]
 if not hits:continue
 ix=set()
 for i in hits:
  ix.update(range(max(0,i-2),min(len(s),i+5)))
 lim=200 if re.search(r'Expense.*Controller|expenses/index|CustomerLedger',str(p),re.I) else 65
 print('FILE',p.relative_to(root))
 for i in sorted(ix)[:lim]:print(f'{i+1}: {s[i][:500]}')
php=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach(['workshop_expenses','am275_expense_categories','workshop_expense_categories','customer_ledger','customer_journal_vouchers','customer_payment_allocations','payments','customer_receipts','workshop_payment_vouchers'] as $t){
 if(!\Illuminate\Support\Facades\Schema::hasTable($t))continue;
 echo 'TABLE '.$t.PHP_EOL;
 foreach(\Illuminate\Support\Facades\DB::select('SHOW COLUMNS FROM '.$t) as $c)echo $c->Field.' '.$c->Type.' NULL='.$c->Null.' DEFAULT='.($c->Default??'NULL').PHP_EOL;
 $x=\Illuminate\Support\Facades\DB::selectOne("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",[$t]);echo 'ENGINE '.$x->ENGINE.PHP_EOL;
}
foreach(['am275_expense_categories','workshop_expense_categories'] as $t)if(\Illuminate\Support\Facades\Schema::hasTable($t)){
 echo 'CATEGORY_CODES '.json_encode(\Illuminate\Support\Facades\DB::table($t)->pluck('code')->all()).PHP_EOL;
}
echo 'AUDIT_COMPLETE_NO_DATA_WRITES'.PHP_EOL;"""
subprocess.run(['php','-r',php],cwd=root,check=True)

print('FOCUSED_SOURCE_FOR_SAFE_PATCH')
for name in ['app/Http/Controllers/Web/AdminExpensePaymentPageController.php','app/Services/ExpensePaymentService.php','app/Services/StaffMultiExpensePaymentService.php','app/Services/ExpenseAmountCorrectionService.php','app/Http/Controllers/Web/AdminWorkshopProfitControlController.php','resources/views/expenses/index.blade.php','resources/views/expenses/show.blade.php','resources/views/customer-journals/index.blade.php','app/Http/Controllers/Web/AdminMoneyReceiptController.php']:
 p=root/name
 lines=p.read_text(errors='replace').splitlines()
 print('FOCUSED_FILE',name)
 if 'resources/views' in name:
  for i,l in enumerate(lines,1):print(f'{i}: {l}')
 else:
  for i,l in enumerate(lines):
   if not re.search(r'function\s+(expenses|showExpense|voidExpense|voidPayment|void|expenseRows|expenseSummary|expenseList|expenseDetails|correct|index|store|report|summary|makeReport|buildReport|profit|voidVoucher)\s*\(',l,re.I):continue
   end=next((j for j in range(i+1,len(lines)) if re.match(r'\s*(public|private|protected)\s+(static\s+)?function\s+',lines[j])),len(lines))
   if 'MoneyReceipt' in name and 'store' not in l:continue
   for j in range(max(i-1,0),min(end,i+230)):print(f'{j+1}: {lines[j]}')
  if 'ProfitControl' in name:
   for j in range(210,min(285,len(lines))):print(f'{j+1}: {lines[j]}')
print('FOCUSED_AUDIT_COMPLETE')

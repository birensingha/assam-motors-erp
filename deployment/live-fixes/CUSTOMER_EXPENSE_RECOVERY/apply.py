#!/usr/bin/env python3
"""Guarded staging-only source deployment, additive tables and rollback-only transaction QA."""
from pathlib import Path
import sys, tempfile, subprocess, shutil, os, re
root=Path(sys.argv[1]).resolve();here=Path(__file__).resolve().parent
assert root.name=='assam-erp-staging' and (root/'artisan').is_file(), 'Wrong staging root'
R='routes/web.php'
J='resources/views/customer-journals/index.blade.php'
C='app/Http/Controllers/Web/AdminCustomerExpenseRecoveryController.php'
L='app/Services/ExpenseRecoveryLedger.php'
V='resources/views/customer-journals/expense-recovery.blade.php'
P='resources/views/customer-journals/expense-recovery-print.blade.php'
E='app/Http/Controllers/Web/AdminExpensePaymentPageController.php'
EI='resources/views/expenses/index.blade.php'
ES='resources/views/expenses/show.blade.php'
S='app/Services/ExpensePaymentService.php'
M='app/Services/StaffMultiExpensePaymentService.php'
A='app/Services/ExpenseAmountCorrectionService.php'
F='app/Http/Controllers/Web/AdminWorkshopProfitControlController.php'
FV='resources/views/profit-control/index.blade.php'
marker='AM_CUSTOMER_EXPENSE_RECOVERY_V1'
paths=[R,J,C,L,V,P,E,EI,ES,S,M,A,F,FV]
old={p:((root/p).read_text() if (root/p).exists() else None) for p in paths}
if all(old[p] is not None for p in [C,L,V,P]) and marker in old[R]:
 subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
 print('EXPENSE_RECOVERY_ALREADY_INSTALLED_VERIFIED');sys.exit(0)
assert all(old[p] is None for p in [C,L,V,P]), 'Unexpected existing recovery files'
assert all(old[p] is not None for p in paths if p not in [C,L,V,P]), 'Missing targeted active source'
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP source anchor: '+a[:150]+' count='+str(s.count(a)))
 return s.replace(a,b,1)
new={}
anchor=[x for x in old[R].splitlines() if "->name('erp.customer-journals.reverse')" in x]
assert len(anchor)==1
cls=r'\App\Http\Controllers\Web\AdminCustomerExpenseRecoveryController::class'
route_lines="\n".join([
 "    // "+marker,
 "    Route::get('/payments/journals/expense-recovery', ["+cls+",'index'])->name('erp.customer-journals.expense-recovery.index');",
 "    Route::post('/payments/journals/expense-recovery', ["+cls+",'store'])->name('erp.customer-journals.expense-recovery.store');",
 "    Route::get('/payments/journals/expense-recovery/{journal}/print', ["+cls+",'print'])->whereNumber('journal')->name('erp.customer-journals.expense-recovery.print');",
 "    Route::post('/payments/journals/expense-recovery/{journal}/reverse', ["+cls+",'reverse'])->whereNumber('journal')->name('erp.customer-journals.expense-recovery.reverse');"])
new[R]=once(old[R],anchor[0],anchor[0]+'\n'+route_lines)
new[J]=once(old[J],'<h3>New Journal Voucher</h3>', '<h3>New Journal Voucher</h3><div style="margin-bottom:10px"><a class="btn" href="{{ route(\'erp.customer-journals.expense-recovery.index\') }}">Customer Expense Recovery · Customer Dr / Expense Cr</a></div>')
new[J]=once(new[J],'Vendor/staff/expense accounts are not enabled here.','Use Customer Expense Recovery for a linked paid expense credit. Vendor/staff accounts are still separate.')
for p in [C,L,V,P]:new[p]=(here/Path(p).name).read_text()
# Current gross expense and payment balances are maintained; net cost is a separate credit.
new[E]=once(old[E],"        return view('expenses.index',[\n            'expenses'=>$service->searchExpenses($filters),'summary'=>$service->expenseSummary(),",r"""        $expenses=$service->searchExpenses($filters);
        $summary=$service->expenseSummary();
        $summary['recovery_credit']=\App\Services\ExpenseRecoveryLedger::netOverall();
        $summary['net_expense']=round($summary['total']-$summary['recovery_credit'],2);
        $recoveryByExpense=\App\Services\ExpenseRecoveryLedger::netMap(array_column($expenses,'id'));
        return view('expenses.index',[
            'expenses'=>$expenses,'summary'=>$summary,'recoveryByExpense'=>$recoveryByExpense,""")
new[E]=once(new[E],"'am256Corrections'=>$am256Corrections,",r"""'am256Corrections'=>$am256Corrections,
            'recoveryJournals'=>\Illuminate\Support\Facades\DB::table('customer_expense_recovery_vouchers')->where('expense_id',$expense)->orderByDesc('id')->get(),
            'recoveryNet'=>\App\Services\ExpenseRecoveryLedger::netForExpense($expense)/100,""")
v=once(old[EI],'<span>Total Expense</span>','<span>Gross Expense</span>')
anchor='<span>Outstanding</span><strong>₹{{ number_format($summary[\'outstanding\'],2) }}</strong></div></div>'
v=once(v,anchor,anchor[:-6]+"""<div class="metric"><span>Recovery Credit</span><strong>₹{{ number_format($summary['recovery_credit'],2) }}</strong></div><div class="metric"><span>Net Expense</span><strong>₹{{ number_format($summary['net_expense'],2) }}</strong></div></div>""")
v=once(v,'<th class="num">Paid</th>','<th class="num">Recovery Credit</th><th class="num">Net Expense</th><th class="num">Paid</th>')
v=once(v,"<td class=\"num\">₹{{ number_format((float)$e['paid_amount'],2) }}</td>", """<td class="num">₹{{ number_format((float)($recoveryByExpense[$e['id']]??0),2) }}</td><td class="num">₹{{ number_format((float)$e['total_amount']-(float)($recoveryByExpense[$e['id']]??0),2) }}</td><td class="num">₹{{ number_format((float)$e['paid_amount'],2) }}</td>""")
v=once(v,'<td colspan="9" class="empty">No expense vouchers found.','<td colspan="11" class="empty">No expense vouchers found.')
new[EI]=v
detail="""<div class="card compact section-gap" style="padding:12px;margin:10px 0">
<div class="section-head"><h2 class="section-title">Expense Recovery Journal</h2>@if($expense['record_status']==='ACTIVE' && (float)$expense['gst_amount']==0 && (float)$expense['paid_amount']>$recoveryNet)<a class="btn primary" href="{{ route('erp.customer-journals.expense-recovery.index',['expense'=>$expense['id']]) }}">Recover from Customer</a>@endif</div>
<div>Gross Expense ₹{{ number_format((float)$expense['total_amount'],2) }} · Recovery Credit ₹{{ number_format($recoveryNet,2) }} · <strong>Net Expense ₹{{ number_format((float)$expense['total_amount']-$recoveryNet,2) }}</strong></div>
@if($recoveryJournals->isNotEmpty())<table class="data-table"><thead><tr><th>Journal / Date</th><th>Customer</th><th>Amount</th><th>Status</th></tr></thead><tbody>@foreach($recoveryJournals as $j)<tr><td><a href="{{ route('erp.customer-journals.expense-recovery.print',$j->id) }}">{{ $j->voucher_no }}</a> · {{ $j->entry_date }}</td><td>{{ $j->customer_name }}</td><td>₹{{ number_format((float)$j->amount,2) }}</td><td>{{ $j->status }}</td></tr>@endforeach</tbody></table>@endif
</div>
"""
new[ES]=once(old[ES],'<div class="card document-card">',detail+'<div class="card document-card">')
# Lock source expense in the same transaction BEFORE permitting changes to paid source.
s=once(old[S],"if(!$expense || $expense->record_status==='VOID') throw ValidationException::withMessages(['expense'=>'Expense not found or already voided.']);",r"""if(!$expense || $expense->record_status==='VOID') throw ValidationException::withMessages(['expense'=>'Expense not found or already voided.']);
            \App\Services\ExpenseRecoveryLedger::assertNoActive((int)$id);""")
s=once(s,"$sourceType=$p->source_type; $sourceId=$p->source_id; $p->record_status='VOID';",r"""$sourceType=$p->source_type; $sourceId=$p->source_id;
            if($sourceType==='EXPENSE_VOUCHER' && $sourceId){
                DB::table('workshop_expenses')->where('id',$sourceId)->lockForUpdate()->first();
                \App\Services\ExpenseRecoveryLedger::assertNoActive((int)$sourceId);
            }
            $p->record_status='VOID';""")
new[S]=s
new[M]=once(old[M],"foreach(array_keys($ids) as $id)DB::table('workshop_expenses')->where('id',$id)->lockForUpdate()->first();",r"""foreach(array_keys($ids) as $id){
                DB::table('workshop_expenses')->where('id',$id)->lockForUpdate()->first();
                \App\Services\ExpenseRecoveryLedger::assertNoActive((int)$id);
             }""")
new[A]=once(old[A],'            $paid = (float) $row->paid_amount;',r"""            \App\Services\ExpenseRecoveryLedger::assertNoActive($expenseId);
            $paid = (float) $row->paid_amount;""")
# Net period recorded costs by posting/reversal dates, not original paid/supplier outstanding.
f=once(old[F],"->selectRaw('COUNT(*) as n')->first();",r"""->selectRaw('COUNT(*) as n')->first();
        $expenseRecovery=\App\Services\ExpenseRecoveryLedger::period($from,$to);""")
f=once(f,"'expenses_job'=>$this->value($expenses->job_cost??0),\n            'expenses_other'=>$this->value($expenses->other_cost??0),",r"""'expenses_job'=>round((float)($expenses->job_cost??0)-(float)$expenseRecovery->job_credit,2),
            'expenses_other'=>round((float)($expenses->other_cost??0)-(float)$expenseRecovery->other_credit,2),
            'expense_recovery_job'=>(float)$expenseRecovery->job_credit,
            'expense_recovery_other'=>(float)$expenseRecovery->other_credit,""")
f=once(f,"Active Expenses Register entries in range; not full COGS","Active expense vouchers less recovery journals and reversals posted in range; not full COGS")
f=once(f,"Active expenses in range; incomplete overhead","Active expenses less recovery journals and reversals posted in range; incomplete overhead")
new[F]=f
new[FV]=once(old[FV],"@section('content')", """@section('content')
<div class="card compact" style="padding:8px;margin:8px 0">Recorded expenses are net of recovery journal credits and reversals posted in this period. Job expense recovery ₹{{ number_format((float)($data['expense_recovery_job']??0),2) }} · Non-job recovery ₹{{ number_format((float)($data['expense_recovery_other']??0),2) }}. Supplier payments remain unchanged.</div>""")
assert set(new)==set(paths)
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=180,stderr=subprocess.STDOUT)
def put(p,s):
 dest=root/p;dest.parent.mkdir(parents=True,exist_ok=True)
 with tempfile.NamedTemporaryFile(mode='w',dir=dest.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,dest.stat().st_mode&0o777 if dest.exists() else 0o644);os.replace(tmp,dest)
with tempfile.TemporaryDirectory() as td:
 for i,(p,s) in enumerate(new.items()):
  tmp=Path(td)/(str(i)+'.php');tmp.write_text(s)
  if p.endswith('.blade.php'):
   compiled=Path(td)/('compiled'+str(i)+'.php')
   run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(tmp),str(compiled)]);tmp=compiled
  try:run(['php','-l',str(tmp)])
  except subprocess.CalledProcessError as e:print(p,e.output,flush=True);raise
 print('EXPENSE_RECOVERY_SOURCE_AND_BLADE_LINT_PASS',flush=True)
 backup=Path(tempfile.mkdtemp(prefix='expense-recovery-',dir=root/'storage/app'))
 for p,s in old.items():
  if ((root/p).read_text() if (root/p).exists() else None)!=s:raise RuntimeError('STOP source changed during preflight: '+p)
  if s is not None:
   f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,f)
 print(run(['php',str(here/'schema.php')]),flush=True)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','route:clear']);run(['php','artisan','view:clear'])
  out=run(['php',str(here/'verify.php')]);print(out,flush=True)
  if 'EXPENSE_RECOVERY_ROLLBACK_TEST_PASS' not in out:raise RuntimeError('Missing rollback test confirmation')
 except BaseException as e:
  if isinstance(e,subprocess.CalledProcessError):print(e.output,flush=True)
  for p,s in old.items():
   if s is None:(root/p).unlink(missing_ok=True)
   else:put(p,s)
  subprocess.run(['php','artisan','route:clear'],cwd=root);subprocess.run(['php','artisan','view:clear'],cwd=root)
  print('EXPENSE_RECOVERY_SOURCE_ROLLED_BACK; ADDITIVE_SCHEMA_RETAINED',flush=True);raise
 print('EXPENSE_RECOVERY_STAGING_DEPLOY_PASS; NO_TEST_FINANCIAL_ROWS_RETAINED',flush=True)

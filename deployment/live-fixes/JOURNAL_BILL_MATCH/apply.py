#!/usr/bin/env python3
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve();here=Path(__file__).resolve().parent
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
D='app/Http/Controllers/Web/'
R='routes/web.php';V='resources/views/customer-journals/index.blade.php';C=D+'AdminCustomerJournalMatchController.php';M='resources/views/customer-journals/match.blade.php'
J=D+'AdminCustomerJournalVoucherController.php';P=D+'AdminMoneyReceiptController.php';Q=D+'AdminMoneyReceiptVoidController.php';A=D+'AdminReceiptReconciliationController.php';S='app/Services/PaidInvoiceAdvanceService.php'
old={p:(root/p).read_text() if (root/p).exists() else None for p in [R,V,C,M,J,P,Q,A,S]}
if old[C] is not None or old[M] is not None:raise RuntimeError('STOP module already exists')
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP anchor '+a[:100])
 return s.replace(a,b,1)
routes=old[R];anchor=[s for s in routes.splitlines() if "->name('erp.customer-journals.reverse')" in s]
if len(anchor)!=1:raise RuntimeError('STOP journal route anchor')
cls=r'\App\Http\Controllers\Web\AdminCustomerJournalMatchController::class'
extra="\n".join([
"    Route::get('/payments/journals/{journal}/match', ["+cls+",'show'])->whereNumber('journal')->name('erp.customer-journals.match');",
"    Route::post('/payments/journals/{journal}/match', ["+cls+",'store'])->whereNumber('journal')->name('erp.customer-journals.match.store');",
"    Route::post('/payments/journals/{journal}/match/{allocation}/reverse', ["+cls+",'unmatch'])->whereNumber('journal')->whereNumber('allocation')->name('erp.customer-journals.match.reverse');"])
routes=once(routes,anchor[0],anchor[0]+'\n'+extra)
v=once(old[V],"@if($j->status==='POSTED')<details><summary>Reverse</summary>",'''@if($j->status==='POSTED')<a class="btn" href="{{ route('erp.customer-journals.match',$j->id) }}">Against Reference</a><details><summary>Reverse</summary>''')
v=once(v,"Against Reference and vendor/staff/expense accounts are not enabled here.","Use Against Reference on a posted journal to allocate its credit to an invoice. Vendor/staff/expense accounts are not enabled here.")
j=once(old[J],"if($j->status!=='POSTED')$this->fail('reason','Journal already reversed.');","if($j->status!=='POSTED')$this->fail('reason','Journal already reversed.');\n            if(DB::table('customer_journal_allocations')->where('journal_id',$journal)->where('status','POSTED')->exists())$this->fail('reason','Unmatch all invoice allocations before reversing this journal.');")
# Receipt checks must count non-cash journal settlements as well as receipt allocations.
p=once(old[P],"$used=$this->amount($allocated);","$used=$this->amount($allocated)+$this->amount(DB::table('customer_journal_allocations')->where('invoice_id',$invoice->id)->where('status','POSTED')->sum('amount'));")
q=once(old[Q],"->whereNull('reversed_at')->sum('amount'));\n                $paid = $this->cents($invoice->paid_total);","->whereNull('reversed_at')->sum('amount'));\n                $active += $this->cents(DB::table('customer_journal_allocations')->where('invoice_id',$invoiceId)->where('status','POSTED')->sum('amount'));\n                $paid = $this->cents($invoice->paid_total);")
a=once(old[A],"$paid=$this->cents(DB::table('customer_payment_allocations')->where('invoice_id',$i->id)->where('status','posted')->whereNull('reversed_at')->sum('amount'));","$paid=$this->cents(DB::table('customer_payment_allocations')->where('invoice_id',$i->id)->where('status','posted')->whereNull('reversed_at')->sum('amount'))+$this->cents(DB::table('customer_journal_allocations')->where('invoice_id',$i->id)->where('status','POSTED')->sum('amount'));")
s=once(old[S],"$customerId=(int)$inv->customer_id;","if(DB::table('customer_journal_allocations')->where('invoice_id',$invoiceId)->where('status','POSTED')->exists())self::fail('Unmatch journal allocations before invoice correction.');\n            $customerId=(int)$inv->customer_id;")
new={R:routes,V:v,C:(here/Path(C).name).read_text(),M:(here/'match.blade.php').read_text(),J:j,P:p,Q:q,A:a,S:s}
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(p,s):
 dest=root/p
 with tempfile.NamedTemporaryFile(mode='w',dir=dest.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,dest.stat().st_mode & 0o777 if dest.exists() else 0o644);os.replace(tmp,dest)
with tempfile.TemporaryDirectory() as td:
 d=Path(td)
 for i,(p,s) in enumerate(new.items()):
  f=d/(str(i)+'.php');f.write_text(s)
  if p.endswith('.blade.php'):
   compiled=d/('compiled'+str(i)+'.php')
   run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)]);f=compiled
  run(['php','-l',str(f)])
 backup=Path(tempfile.mkdtemp(prefix='journal-match-',dir=root/'storage/app'))
 for p,s in old.items():
  if ((root/p).read_text() if (root/p).exists() else None)!=s:raise RuntimeError('STOP concurrent edit')
  if s is not None:
   f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,f)
 print(run(['php',str(here/'schema.php')]),flush=True)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','route:clear']);run(['php','artisan','view:clear'])
  out=run(['php',str(here/'verify.php')]);print(out,flush=True)
  if 'JOURNAL_MATCH_ROLLBACK_TEST_PASS' not in out:raise RuntimeError('STOP missing verification')
 except Exception:
  for p,s in old.items():
   if s is None:(root/p).unlink(missing_ok=True)
   else:put(p,s)
  run(['php','artisan','route:clear']);run(['php','artisan','view:clear']);print('JOURNAL_MATCH_SOURCE_ROLLBACK; EMPTY_SCHEMA_RETAINED',flush=True);raise
 print('JOURNAL_MATCH_STAGING_PASS; NO_TEST_ROWS_RETAINED',flush=True)

#!/usr/bin/env python3
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve();here=Path(__file__).resolve().parent
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
R='routes/web.php';V='resources/views/layouts/erp.blade.php';C='app/Http/Controllers/Web/AdminCustomerJournalVoucherController.php';I='resources/views/customer-journals/index.blade.php';P='resources/views/customer-journals/print.blade.php'
old={p:(root/p).read_text() if (root/p).exists() else None for p in [R,V,C,I,P]}
if any(old[p] is not None for p in [C,I,P]):raise RuntimeError('STOP module already exists')
routes=old[R];anchor=[s for s in routes.splitlines() if "->name('erp.payments.index')" in s]
if len(anchor)!=1:raise RuntimeError('STOP payment route anchor')
cls=r'\App\Http\Controllers\Web\AdminCustomerJournalVoucherController::class'
extra="\n".join([
"    Route::get('/payments/journals', ["+cls+",'index'])->name('erp.customer-journals.index');",
"    Route::post('/payments/journals', ["+cls+",'store'])->name('erp.customer-journals.store');",
"    Route::get('/payments/journals/{journal}/print', ["+cls+",'print'])->whereNumber('journal')->name('erp.customer-journals.print');",
"    Route::post('/payments/journals/{journal}/reverse', ["+cls+",'reverse'])->whereNumber('journal')->name('erp.customer-journals.reverse');"])
routes=routes.replace(anchor[0],anchor[0]+'\n'+extra,1)
v=old[V];anchor=[s for s in v.splitlines() if "route('erp.payments.index')" in s]
if len(anchor)!=1:raise RuntimeError('STOP payment nav anchor')
link=r"""        @if(auth()->user() instanceof \App\Models\ErpAuthUser && auth()->user()->isAdmin() && in_array(strtolower(trim((string)auth()->user()->role)),['admin','owner'],true))
        <a href="{{ route('erp.customer-journals.index') }}" class="{{ request()->routeIs('erp.customer-journals.*')?'active':'' }}"><span>🧾</span> Journal Voucher</a>
        @endif"""
v=v.replace(anchor[0],anchor[0]+'\n'+link,1)
new={R:routes,V:v,C:(here/Path(C).name).read_text(),I:(here/'index.blade.php').read_text(),P:(here/'print.blade.php').read_text()}
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(p,s):
 dest=root/p;dest.parent.mkdir(parents=True,exist_ok=True)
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
 backup=Path(tempfile.mkdtemp(prefix='customer-journal-',dir=root/'storage/app'))
 for p,s in old.items():
  if ((root/p).read_text() if (root/p).exists() else None)!=s:raise RuntimeError('STOP concurrent edit')
  if s is not None:
   f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,f)
 print(run(['php',str(here/'schema.php')]),flush=True)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','route:clear']);run(['php','artisan','view:clear'])
  out=run(['php',str(here/'verify.php')]);print(out,flush=True)
  if 'CUSTOMER_JOURNAL_ROLLBACK_TEST_PASS' not in out:raise RuntimeError('STOP missing verification')
 except Exception:
  for p,s in old.items():
   if s is None:(root/p).unlink(missing_ok=True)
   else:put(p,s)
  run(['php','artisan','route:clear']);run(['php','artisan','view:clear']);print('CUSTOMER_JOURNAL_SOURCE_ROLLBACK; EMPTY_SCHEMA_RETAINED',flush=True);raise
 print('CUSTOMER_JOURNAL_STAGING_PASS; ON_ACCOUNT_ONLY; NO_TEST_ROWS_RETAINED',flush=True)

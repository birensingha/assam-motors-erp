#!/usr/bin/env python3
from pathlib import Path
import sys,tempfile,subprocess,shutil,os,re
root=Path(sys.argv[1]).resolve();here=Path(__file__).resolve().parent
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
R='routes/web.php';V='resources/views/job-cards/lifecycle-panel.blade.php';C='app/Http/Controllers/Web/AdminCustomerChargeTransferController.php';N='resources/views/job-cards/customer-charge-transfer.blade.php'
old={p:(root/p).read_text() if (root/p).exists() else None for p in [R,V,C,N]}
if old[C] is not None or old[N] is not None:raise RuntimeError('STOP module already exists')
routes=old[R]
matches=[x for x in routes.splitlines() if "->name('erp.job-cards.invoice.create')" in x]
if len(matches)!=1:raise RuntimeError('STOP invoice route anchor')
cls=r'\App\Http\Controllers\Web\AdminCustomerChargeTransferController::class'
extra="\n".join([
"    Route::get('/job-cards/{job}/charge-transfer', ["+cls+",'show'])->whereNumber('job')->name('erp.job-cards.charge-transfer.show');",
"    Route::post('/job-cards/{job}/charge-transfer', ["+cls+",'store'])->whereNumber('job')->name('erp.job-cards.charge-transfer.store');",
"    Route::post('/job-cards/{job}/charge-transfer/{draft}/cancel', ["+cls+",'cancel'])->whereNumber('job')->whereNumber('draft')->name('erp.job-cards.charge-transfer.cancel');"])
routes=routes.replace(matches[0],matches[0]+'\n'+extra,1)
v=old[V]
# Place immediately before the known lifecycle heading; independent of status.
m=list(re.finditer(r'<h[1-4][^>]*>\s*Workshop Lifecycle &(?:amp;)? Billing\s*</h[1-4]>',v))
if len(m)!=1:raise RuntimeError('STOP lifecycle heading anchor')
idx=m[0].end()
link=r'''<div style="margin:6px 0"><a href="{{ route('erp.job-cards.charge-transfer.show',$job->id) }}" style="display:inline-block;padding:7px 10px;border:1px solid #a9c4dd;border-radius:6px;color:#153b65;background:#edf5fc;font-size:11px;font-weight:700;text-decoration:none">Customer Charge Transfer</a></div>'''
v=v[:idx]+link+v[idx:]
new={R:routes,V:v,C:(here/Path(C).name).read_text(),N:(here/Path(N).name).read_text()}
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
 backup=Path(tempfile.mkdtemp(prefix='customer-charge-draft-',dir=root/'storage/app'))
 for p,s in old.items():
  if ((root/p).read_text() if (root/p).exists() else None)!=s:raise RuntimeError('STOP concurrent edit')
  if s is not None:
   f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,f)
 print(run(['php',str(here/'schema.php')]),flush=True)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','route:clear']);run(['php','artisan','view:clear'])
  out=run(['php',str(here/'verify.php')]);print(out,flush=True)
  if 'CUSTOMER_TRANSFER_DRAFT_RENDER_PASS' not in out:raise RuntimeError('STOP missing verification')
 except Exception:
  for p,s in old.items():
   if s is None:(root/p).unlink(missing_ok=True)
   else:put(p,s)
  run(['php','artisan','route:clear']);run(['php','artisan','view:clear']);print('CUSTOMER_TRANSFER_DRAFT_SOURCE_ROLLBACK; EMPTY_SCHEMA_RETAINED',flush=True);raise
 print('CUSTOMER_TRANSFER_DRAFT_STAGING_PASS; FINANCIAL_POSTING_LOCKED',flush=True)

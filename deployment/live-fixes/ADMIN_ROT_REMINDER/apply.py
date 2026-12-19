#!/usr/bin/env python3
"""STAGING only: mount read-only ROT reminders in the shared Admin ERP layout."""
from pathlib import Path
import sys,tempfile,subprocess,os,shutil
root=Path(sys.argv[1]).resolve();here=Path(__file__).resolve().parent
assert root.name=='assam-erp-staging' and (root/'artisan').is_file(), 'Refuse non-staging root'
R='routes/web.php';L='resources/views/layouts/erp.blade.php';C='app/Http/Controllers/Web/AdminRotReminderController.php';V='resources/views/partials/admin-rot-reminders.blade.php'
marker='AM_ADMIN_ROT_REMINDER_V1'
old={p:(root/p).read_text() if (root/p).exists() else None for p in (R,L,C,V)}
def run(args):return subprocess.check_output(args,cwd=root,stderr=subprocess.STDOUT,text=True,timeout=150)
if old[C] and old[V] and marker in old[R] and marker in old[L]:
 print(run(['php',str(here/'verify.php')]),flush=True);print('ROT_REMINDER_ALREADY_INSTALLED_VERIFIED');sys.exit(0)
assert old[R] and old[L] and old[C] is None and old[V] is None and marker not in old[R] and marker not in old[L], 'Partial or unexpected existing module'
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP source drift: '+a[:150])
 return s.replace(a,b,1)
routes=old[R]
anchors=[l for l in routes.splitlines() if "->name('erp.job-cards.show')" in l]
assert len(anchors)==1,'Expected authenticated job card route'
route=r"    Route::get('/rot-reminders/poll', [\App\Http\Controllers\Web\AdminRotReminderController::class,'poll'])->name('erp.rot-reminders.poll');"
assert 'erp.rot-reminders.poll' not in routes
routes=once(routes,anchors[0],anchors[0]+'\n    // '+marker+'\n'+route)
condition=r"""@if(auth()->user() instanceof \App\Models\ErpAuthUser && auth()->user()->active && auth()->user()->isAdmin() && in_array(strtolower(trim((string)auth()->user()->role)),['admin','owner'],true))"""
trigger="""    {{-- AM_ADMIN_ROT_REMINDER_V1 --}}
    """+condition+"""
    <button type="button" class="amrot-trigger" id="amrot-trigger" aria-controls="amrot-panel" aria-expanded="false" aria-label="ROT Reminders">ROT Reminders <span data-amrot-count>0</span></button>
    @endif
"""
layout=once(old[L],'<div class="topbar-live"><span></span> Live</div>',trigger+'    <div class="topbar-live"><span></span> Live</div>')
layout=once(layout,'</body>',condition+"\n@include('partials.admin-rot-reminders')\n@endif\n</body>")
new={R:routes,L:layout,C:(here/Path(C).name).read_text(),V:(here/Path(V).name).read_text()}
def put(p,data):
 dest=root/p;dest.parent.mkdir(parents=True,exist_ok=True)
 with tempfile.NamedTemporaryFile(mode='w',dir=dest.parent,delete=False) as f:f.write(data);tmp=Path(f.name)
 os.chmod(tmp,dest.stat().st_mode&0o777 if dest.exists() else 0o644);os.replace(tmp,dest)
with tempfile.TemporaryDirectory() as td:
 t=Path(td)
 for i,(p,s) in enumerate(new.items()):
  src=t/(str(i)+'.php');src.write_text(s)
  if p.endswith('.blade.php'):
   compiled=t/('compiled'+str(i)+'.php')
   run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(src),str(compiled)]);src=compiled
  try:run(['php','-l',str(src)])
  except subprocess.CalledProcessError as e:print(e.output,flush=True);raise
 print('ROT_REMINDER_SOURCE_BLADE_LINT_PASS',flush=True)
 backup=Path(tempfile.mkdtemp(prefix='admin-rot-reminder-',dir=root/'storage/app'))
 for p,s in old.items():
  if ((root/p).read_text() if (root/p).exists() else None)!=s:raise RuntimeError('Concurrent source change')
  if s is not None:
   dest=backup/p;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,dest)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','route:clear']);run(['php','artisan','view:clear'])
  out=run(['php',str(here/'verify.php')]);print(out,flush=True)
  assert 'ROT_REMINDER_SHARED_ADMIN_LAYOUT_RENDER_PASS' in out
 except BaseException as e:
  if isinstance(e,subprocess.CalledProcessError):print(e.output,flush=True)
  for p,s in old.items():
   if s is None:(root/p).unlink(missing_ok=True)
   else:put(p,s)
  subprocess.run(['php','artisan','route:clear'],cwd=root);subprocess.run(['php','artisan','view:clear'],cwd=root)
  print('ROT_REMINDER_SOURCE_ROLLBACK',flush=True);raise
 print('ROT_REMINDER_STAGING_DEPLOY_PASS; NO_DATABASE_WRITES',flush=True)

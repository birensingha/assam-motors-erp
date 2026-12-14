#!/usr/bin/env python3
"""Install scoped Admin inspection report edit/entry access; restore on verification failure."""
from pathlib import Path
import os,sys,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
here=Path(__file__).resolve().parent
marker='AM_INSPECTION_WIP_EDITOR_V1'
paths=['routes/web.php','resources/views/job-cards/show.blade.php','resources/views/job-cards/inspection-report.blade.php','resources/views/job-cards/lifecycle-panel.blade.php']
old={p:(root/p).read_bytes() for p in paths}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
newpaths={'app/Http/Controllers/Web/AdminWipInspectionController.php':'AdminWipInspectionController.php','resources/views/job-cards/inspection-wip-edit.blade.php':'inspection-wip-edit.blade.php'}
if all(marker in s for s in src.values()):
 assert all((root/p).is_file() and (root/p).read_bytes()==(here/n).read_bytes() for p,n in newpaths.items()),'Installed payload differs'
 if mode=='apply':subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
 print('INSPECTION_WIP_EDITOR_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in src.values()) and all(not (root/p).exists() for p in newpaths),'Partial deployment or conflicting files'
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:140]+' count='+str(s.count(a))
 return s.replace(a,b,1)
routes,show,report,life=paths
a="    Route::get('/job-cards/{job}/inspection-report', [AdminJobCardPageController::class,'inspectionReport'])->whereNumber('job')->name('erp.job-cards.inspection-report');"
src[routes]=once(src[routes],a,a+r"""
    // AM_INSPECTION_WIP_EDITOR_V1: within existing authenticated ERP admin group.
    Route::get('/job-cards/{job}/inspection-report/edit', [\App\Http\Controllers\Web\AdminWipInspectionController::class,'edit'])->whereNumber('job')->name('erp.job-cards.inspection-wip-edit');
    Route::post('/job-cards/{job}/inspection-report/edit', [\App\Http\Controllers\Web\AdminWipInspectionController::class,'save'])->whereNumber('job')->name('erp.job-cards.inspection-wip-save');""")
a="""  @if(strtolower((string)$job->status)==='open' && strtolower((string)$job->diagnosis_status)!=='completed' && strtolower((string)$job->inspection_status)==='pending')
  <a class="btn small" href="{{ route('erp.inspection-manager.work',$job->id) }}">Open Optional 30-Point Inspection</a>
  @else
  <a class="btn small" href="{{ route('erp.job-cards.inspection-report',$job->id) }}">View Inspection Report</a>
  @endif"""
b=r"""  {{-- AM_INSPECTION_WIP_EDITOR_V1 --}}
  @if(in_array(strtolower(trim((string)$job->status)),['open','in-progress','in progress','work in progress','wip'],true) && empty($job->invoice_id))
    <a class="btn small primary" href="{{ route('erp.job-cards.inspection-wip-edit',$job->id) }}">{{ strtolower((string)$job->inspection_status)==='completed'?'Edit Inspection Report':'Fill Inspection Report' }}</a>
  @endif
  <a class="btn small" href="{{ route('erp.job-cards.inspection-report',$job->id) }}">View Inspection Report</a>
  @if(strtolower((string)$job->status)==='open' && strtolower((string)$job->diagnosis_status)!=='completed' && strtolower((string)$job->inspection_status)==='pending')
    <a class="btn small" href="{{ route('erp.inspection-manager.work',$job->id) }}">Manage Inspection Assignment</a>
  @endif"""
src[show]=once(src[show],a,b)
a='<div class="actions wrap inspection-report-actions">'
b=r"""<div class="actions wrap inspection-report-actions">
    {{-- AM_INSPECTION_WIP_EDITOR_V1 --}}
    @if(in_array(strtolower(trim((string)$job->status)),['open','in-progress','in progress','work in progress','wip'],true) && empty($job->invoice_id))
      <a class="btn primary" href="{{ route('erp.job-cards.inspection-wip-edit',$job->id) }}">{{ strtolower((string)$job->inspection_status)==='completed'?'Edit Inspection Report':'Fill Inspection Report' }}</a>
    @endif"""
src[report]=once(src[report],a,b)
src[report]=once(src[report],'<div class="card inspection-report-document">',"""@if(session('success'))<div class="card" role="status" style="color:#216541;margin-bottom:10px">{{ session('success') }}</div>@endif
<div class="card inspection-report-document">""")
src[life]=once(src[life],'title="Complete Inspection, Diagnosis, Technician Decision, ROT, Labour, Parts and OSL before Work Complete"','title="Complete Diagnosis, Technician Decision, ROT, Labour, Parts and OSL before Work Complete. Inspection is optional."')
src[life]=once(src[life],'Work Complete blocked: Inspection/Diagnosis/Technician Decision aur pending ROT/Labour/Parts/OSL clear kijiye.', 'Work Complete blocked: Diagnosis/Technician Decision aur pending ROT/Labour/Parts/OSL clear kijiye. Inspection optional hai.')
src[life]=once(src[life],'<div class="card section-gap am-life-card" id="workshop-lifecycle-billing"', '{{-- AM_INSPECTION_WIP_EDITOR_V1 --}}\n<div class="card section-gap am-life-card" id="workshop-lifecycle-billing"')
for p,n in newpaths.items():src[p]=(here/n).read_text(encoding='utf8')
with tempfile.TemporaryDirectory() as d:
 for i,(p,s) in enumerate(src.items()):
  t=Path(d)/(str(i)+'-'+Path(p).name);t.write_bytes(s.encode('utf8','surrogateescape'))
  if p.endswith('.blade.php'):
   compiled=Path(d)/(str(i)+'.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('INSPECTION_WIP_EDITOR_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent))
for p,b in old.items():
 dst=backup/p;dst.parent.mkdir(parents=True,exist_ok=True);dst.write_bytes(b)
def write(p,b):
 f=root/p;fd,tmp=tempfile.mkstemp(dir=f.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,(f.stat().st_mode&0o777) if f.exists() else 0o644);os.replace(tmp,f)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
def clear():
 for cache in ('route:clear','view:clear'):subprocess.run(['php','artisan',cache],cwd=root,check=True)
try:
 for p,s in src.items():
  if p in old:assert (root/p).read_bytes()==old[p],'Concurrent update '+p
  write(p,s.encode('utf8','surrogateescape'))
 clear()
 subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
except BaseException:
 for p,b in old.items():write(p,b)
 for p in newpaths:(root/p).unlink(missing_ok=True)
 clear()
 print('INSPECTION_WIP_EDITOR_ROLLED_BACK');raise
print('INSPECTION_WIP_EDITOR_INSTALLED_VERIFIED_NO_REAL_REPORT_WRITES')

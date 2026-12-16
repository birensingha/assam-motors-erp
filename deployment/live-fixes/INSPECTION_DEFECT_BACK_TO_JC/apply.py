#!/usr/bin/env python3
"""Inspection Defects: make current Job Card navigation prominent, no workflow changes."""
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
p=root/'resources/views/inspection-defects/index.blade.php'
old=p.read_text()
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP anchor '+a[:100])
 return s.replace(a,b,1)
link="{{ route('erp.job-cards.show',$job->id) }}"
if old.count(link)<1:raise RuntimeError('STOP existing job route missing')
new=once(old,'<h1>ASSAM MOTORS · Inspection Defects</h1>', '<div class="am-inspection-header-row"><h1>ASSAM MOTORS · Inspection Defects</h1><a class="btn am-inspection-back" href="'+link+'">← BACK TO JOB CARD</a></div>')
new=once(new,'''<div class="value {{ $identity['job_no']==='Not recorded' ? 'missing' : '' }}">{{ $identity['job_no'] }}</div>''','''<div class="value {{ $identity['job_no']==='Not recorded' ? 'missing' : '' }}"><a class="am-inspection-job-link" href="'''+link+'''">{{ $identity['job_no'] }}</a></div>''')
new=once(new,'</style>', '''
/* AM_INSPECTION_BACK_TO_JC */
.am-inspection-header-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.am-inspection-header-row .am-inspection-back{background:#fff;color:#12385e;border:1px solid #c8ddec;padding:9px 14px;white-space:nowrap}
.am-inspection-job-link{color:inherit;text-decoration:underline;text-underline-offset:3px}
.am-inspection-job-link:hover,.am-inspection-job-link:focus{color:#fff1bc}
</style>''')
# Keep existing lower link and all QC safeguards.
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(s):
 with tempfile.NamedTemporaryFile(mode='w',dir=p.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,p.stat().st_mode & 0o777);os.replace(tmp,p)
with tempfile.TemporaryDirectory() as td:
 d=Path(td);f=d/'candidate.blade.php';f.write_text(new);compiled=d/'compiled.php'
 run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)])
 run(['php','-l',str(compiled)])
 if p.read_text()!=old:raise RuntimeError('STOP concurrent edit')
 backup=Path(tempfile.mkdtemp(prefix='inspection-back-to-jc-',dir=root/'storage/app'));shutil.copy2(p,backup/p.name)
 try:
  put(new);run(['php','artisan','view:clear'])
  out=run(['php',str(Path(__file__).resolve().parent/'verify.php')]);print(out,flush=True)
  if 'INSPECTION_BACK_LINK_ROUTE_PASS' not in out:raise RuntimeError('STOP missing route verification')
 except Exception:
  put(old);run(['php','artisan','view:clear']);print('INSPECTION_BACK_LINK_ROLLBACK',flush=True);raise
 print('INSPECTION_BACK_LINK_STAGING_PASS; NO_DB_WRITES; QC_UNCHANGED',flush=True)

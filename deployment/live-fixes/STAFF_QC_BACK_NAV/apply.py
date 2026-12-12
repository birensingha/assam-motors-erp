#!/usr/bin/env python3
"""Staff QC / ERP return links; presentation only, no authentication or QC changes."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil,re
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
qc=root/'resources/views/staff/qc-review.blade.php'
portal=root/'resources/views/staff/portal.blade.php'
life=root/'resources/views/job-cards/lifecycle-panel.blade.php'
old={p:p.read_bytes() for p in (qc,portal,life)}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
marker='AM_STAFF_QC_BACK_NAV_V1'
verify=Path(__file__).with_name('verify.php')
if all(marker in s for s in src.values()):
 print('QC_BACK_NAV_ALREADY_INSTALLED')
 if mode=='apply':subprocess.run(['php',str(verify)],cwd=root,check=True)
 sys.exit(0)
assert not any(marker in s for s in src.values())
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]
 return s.replace(a,b,1)
link=r"""<a href="{{ route('erp.job-cards.show',$card->id) }}#workshop-lifecycle-billing" class="am-qc-back-job">← Back to Job Card</a>"""
q=once(src[qc],'<nav><a href="{{ route(\'staff.portal\') }}">← My Staff Portal</a><a href="#qc-decision">Quality Decision ↓</a></nav>',
 '''{{-- AM_STAFF_QC_BACK_NAV_V1 --}}
  <nav style="display:flex;flex-wrap:wrap;gap:8px;align-items:center"><a href="{{ route('staff.portal') }}">← My Staff Portal</a>'''+link+'''<a href="#qc-decision">Quality Decision ↓</a></nav>''')
q=once(q,"@if(session('success'))<div class=\"note success\" role=\"status\">{{ session('success') }}</div>@endif",r"""@if(session('success'))<div class="note success" role="status" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap"><span>{{ session('success') }}</span>
  @if(strtoupper(trim((string)$qc->result))==='PASS')
    <a href="{{ route('erp.job-cards.show',$card->id) }}#workshop-lifecycle-billing" class="am-qc-back-job" style="display:inline-flex;align-items:center;padding:7px 12px;border-radius:7px;background:#123f68;color:#fff;text-decoration:none;font-weight:700;font-size:12px">← Back to Job Card</a>
  @endif
 </div>@endif""")
p=once(src[portal],'<nav class="staff-top-actions" aria-label="Staff and HR shortcuts">',r"""<nav class="staff-top-actions" aria-label="Staff and HR shortcuts">
  {{-- AM_STAFF_QC_BACK_NAV_V1: normal protected ERP route; no session switching. --}}
  <a href="{{ route('erp.dashboard') }}" class="am-back-workshop-erp">← Back to Workshop ERP</a>""")
l=once(src[life],'<div class="card section-gap am-life-card">',r"""{{-- AM_STAFF_QC_BACK_NAV_V1 --}}
<div class="card section-gap am-life-card" id="workshop-lifecycle-billing" style="scroll-margin-top:85px">""")
candidate={qc:q,portal:p,life:l}
for f,s in candidate.items():
 assert s.count('@csrf')==src[f].count('@csrf'),'CSRF changed'
 assert s.count('method="post"')==src[f].count('method="post"'),'POST forms changed'
with tempfile.TemporaryDirectory() as d:
 for i,(f,s) in enumerate(candidate.items()):
  t=Path(d)/(str(i)+'.blade.php');t.write_bytes(s.encode('utf8','surrogateescape'));compiled=Path(d)/(str(i)+'.php')
  code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
  subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True)
  subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('QC_BACK_NAV_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent))
for f in old:shutil.copy2(f,backup/f.name)
def write(f,b):
 fd,tmp=tempfile.mkstemp(dir=f.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,f.stat().st_mode&0o777);os.replace(tmp,f)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for f,s in candidate.items():write(f,s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(verify)],cwd=root,check=True)
 for f,s in candidate.items():assert f.read_bytes()==s.encode('utf8','surrogateescape')
except BaseException:
 for f,b in old.items():write(f,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('QC_BACK_NAV_ROLLED_BACK');raise
print('QC_BACK_NAV_INSTALLED_VERIFIED_NO_QC_SUBMISSION')

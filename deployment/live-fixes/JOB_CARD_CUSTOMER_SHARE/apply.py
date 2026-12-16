#!/usr/bin/env python3
"""Add GRN-style customer sharing to existing Job Card and summary print, no data writes."""
from pathlib import Path
import sys,os,tempfile,subprocess
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
here=Path(__file__).resolve().parent
marker='AM_JC_CUSTOMER_WHATSAPP_V1'
paths=['resources/views/job-cards/show.blade.php','resources/views/job-cards/summary-print.blade.php']
old={p:(root/p).read_bytes() for p in paths}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
new='resources/views/job-cards/partials/customer-whatsapp.blade.php'
if all(marker in s for s in src.values()):
 assert (root/new).is_file() and (root/new).read_bytes()==(here/'customer-whatsapp.blade.php').read_bytes(),'Installed share payload differs'
 if mode=='apply':subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
 print('JC_SHARE_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in src.values()) and not (root/new).exists(),'Conflicting or partial deployment'
def once(s,a,b):
 assert s.count(a)==1,'Source drift '+a[:150]
 return s.replace(a,b,1)
show,summary=paths
a='<a class="am75-action" href="{{ route(\'erp.job-cards.summary-print\',$job->id) }}" target="_blank" rel="noopener">Job Card Summary</a>'
src[show]=once(src[show],a,a+r"""
  {{-- AM_JC_CUSTOMER_WHATSAPP_V1 --}}
  <a class="am75-action" style="background:#16764b;color:#fff;border-color:#16764b" href="{{ route('erp.job-cards.summary-print',['job'=>$job->id,'share'=>'1']) }}" target="_blank" rel="noopener">Send to Customer</a>""")
a='<main class="page">'
src[summary]=once(src[summary],a,"{{-- AM_JC_CUSTOMER_WHATSAPP_V1 --}}\n@include('job-cards.partials.customer-whatsapp')\n"+a)
# Keep share panel open when switching GST view, but preserve normal print navigation.
for val in ('0','1'):
 a='?gst='+val+'">'
 src[summary]=once(src[summary],a,'?gst='+val+'{{ request()->query(\'share\')===\'1\'?\'&share=1\':\'\' }}">')
src[new]=(here/'customer-whatsapp.blade.php').read_text(encoding='utf8')
with tempfile.TemporaryDirectory() as d:
 for i,(p,s) in enumerate(src.items()):
  t=Path(d)/(str(i)+'-candidate.blade.php');t.write_bytes(s.encode('utf8','surrogateescape'));compiled=Path(d)/(str(i)+'.php')
  code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
  subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True)
  subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('JC_SHARE_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent))
for p,b in old.items():
 dst=backup/p;dst.parent.mkdir(parents=True,exist_ok=True);dst.write_bytes(b)
def write(p,b):
 f=root/p;f.parent.mkdir(parents=True,exist_ok=True)
 fd,tmp=tempfile.mkstemp(dir=f.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,(f.stat().st_mode&0o777) if f.exists() else 0o644);os.replace(tmp,f)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,s in src.items():
  if p in old:assert (root/p).read_bytes()==old[p],'Concurrent edit'
  write(p,s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
except BaseException:
 for p,b in old.items():write(p,b)
 (root/new).unlink(missing_ok=True)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('JC_SHARE_ROLLED_BACK');raise
print('JC_SHARE_INSTALLED_VERIFIED_NO_MESSAGES_SENT')

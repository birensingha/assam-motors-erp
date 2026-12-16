#!/usr/bin/env python3
"""Isolate customer share from normal summary; preserve document and original routes."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/job-cards/summary-print.blade.php'
old=p.read_bytes();s=old.decode('utf8','surrogateescape')
marker='AM_JC_SUMMARY_SHARE_BUTTON_V3'
verify=Path(__file__).with_name('verify-button.php')
if marker in s:
 if mode=='apply':subprocess.run(['php',str(verify)],cwd=root,check=True)
 print('JC_SUMMARY_SHARE_BUTTON_ALREADY_INSTALLED');sys.exit(0)
assert 'AM_JC_SUMMARY_SHARE_ISOLATION_V2' in s,'Summary isolation must remain installed'
a='</button></span></div></div>\n'
assert s.count(a)==1,'Summary toolbar anchor changed'
button=r"""</button>
{{-- AM_JC_SUMMARY_SHARE_BUTTON_V3 --}}
@if(request()->query('share')!=='1')
<a id="am-jc-summary-share-link" href="{{ route('erp.job-cards.summary-print',['job'=>$job->id,'gst'=>$am124ShowGst?'1':'0','share'=>'1']) }}" style="background:#16764b;color:#fff;border-color:#16764b">Send WhatsApp</a>
@endif
</span></div></div>
"""
s=s.replace(a,button,1)
with tempfile.TemporaryDirectory() as d:
 t=Path(d)/'candidate.blade.php';t.write_bytes(s.encode('utf8','surrogateescape'));compiled=Path(d)/'compiled.php'
 code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
 subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True)
 subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('JC_SUMMARY_SHARE_BUTTON_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent));shutil.copy2(p,backup/p.name)
def write(b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 assert p.read_bytes()==old
 write(s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(verify)],cwd=root,check=True)
except BaseException:
 write(old);subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('JC_SUMMARY_SHARE_BUTTON_ROLLED_BACK');raise
print('JC_SUMMARY_SHARE_BUTTON_DEPLOYED')

#!/usr/bin/env python3
"""Compact Return to JC confirmation layout; no financial or submission logic changes."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil,re
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
marker='AM_RETURN_JC_COMPACT_CONFIRM_V1'
p=root/'resources/views/job-cards/index.blade.php'
b=root/'resources/views/job-cards/credit-correction.blade.php'
old={f:f.read_bytes() for f in (p,b)}
src={f:v.decode('utf8','surrogateescape') for f,v in old.items()}
if all(marker in x for x in src.values()):
 print('RETURN_JC_COMPACT_ALREADY_INSTALLED')
 if mode=='apply':subprocess.run(['php',str(Path(__file__).with_name('verify.php'))],cwd=root,check=True)
 sys.exit(0)
assert not any(marker in x for x in src.values())
assert 'AM_PAID_MULTI_RETURN_JC_V2' in src[p] and 'AM_PAID_MULTI_RETURN_JC_V2' in src[b]
def style(s,cls):
 # Scoped overrides only; checkbox stays native and keyboard accessible.
 return '''
{{-- AM_RETURN_JC_COMPACT_CONFIRM_V1 --}}
<style>
''' + cls + '''{
 display:flex!important;flex-direction:row!important;align-items:flex-start!important;
 justify-content:flex-start!important;gap:10px!important;
 padding:10px 12px!important;margin:8px 0!important;
 width:100%!important;min-width:0!important;height:auto!important;
 border:1px solid #dce5ed!important;border-radius:8px!important;
 background:#f7f9fc!important;box-sizing:border-box!important;
 text-align:left!important;cursor:pointer;font-size:12px!important;
 line-height:1.5!important;font-weight:500!important;color:#33465a!important;
}
''' + cls + ''' > input[type="checkbox"]{
 appearance:auto!important;-webkit-appearance:checkbox!important;
 flex:0 0 16px!important;display:inline-block!important;
 width:16px!important;height:16px!important;min-width:16px!important;min-height:16px!important;
 max-width:16px!important;max-height:16px!important;
 padding:0!important;margin:2px 0 0!important;border:0!important;
 border-radius:0!important;box-shadow:none!important;accent-color:#19466f;
 position:static!important;transform:none!important;cursor:pointer;box-sizing:border-box!important;
}
''' + cls + ''' > span{
 display:block!important;flex:1 1 0!important;min-width:0!important;
 margin:0!important;padding:0!important;white-space:normal!important;
 text-align:left!important;font-size:12px!important;line-height:1.5!important;
 font-weight:500!important;overflow-wrap:anywhere;
}
''' + cls + ''':focus-within{outline:2px solid #9bbbd8;outline-offset:1px}
</style>
'''
candidate={}
for f,cls in [(p,'.am62-dialog label.am62-ack'),(b,'label.am63-consent')]:
 s=src[f]
 assert s.count('name="confirmed_advance"')==1 and s.count('name="confirmed_finance"')==1
 # Append after current stylesheet(s) in this Blade section, before confirmation markup.
 a=s.index('name="confirmed_finance"')
 matches=list(re.finditer(r'</style>',s[:a],re.I))
 assert matches,'No stylesheet before confirmations'
 k=matches[-1].end()
 new=s[:k]+style(s,cls)+s[k:]
 assert new.count('@csrf')==s.count('@csrf') and new.count('method="post"')==s.count('method="post"')
 assert new.count('name="confirmed_advance"')==1 and new.count('name="confirmed_finance"')==1
 candidate[f]=new
with tempfile.TemporaryDirectory() as d:
 for i,(f,s) in enumerate(candidate.items()):
  t=Path(d)/(str(i)+'.blade.php');t.write_bytes(s.encode('utf8','surrogateescape'));compiled=Path(d)/(str(i)+'.php')
  code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
  subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True)
  subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('RETURN_JC_COMPACT_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent))
for f in old:shutil.copy2(f,backup/f.name)
def write(f,data):
 fd,tmp=tempfile.mkstemp(dir=f.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(data)
  os.chmod(tmp,f.stat().st_mode&0o777);os.replace(tmp,f)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for f,s in candidate.items():write(f,s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(Path(__file__).with_name('verify.php'))],cwd=root,check=True)
except BaseException:
 for f,v in old.items():write(f,v)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('RETURN_JC_COMPACT_ROLLED_BACK');raise
print('RETURN_JC_COMPACT_INSTALLED_NO_FINANCIAL_WRITES')

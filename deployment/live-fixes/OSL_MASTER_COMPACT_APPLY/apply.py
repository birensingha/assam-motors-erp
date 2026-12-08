#!/usr/bin/env python3
"""Compact bulk CSV confirmation and submit controls; staging presentation only."""
from pathlib import Path
import os,sys,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/osl-masters/index.blade.php'
old=p.read_bytes()
s=old.decode('utf8','surrogateescape')
marker='AM_OSL_BULK_COMPACT_APPLY_V1'
if marker in s:
 print('OSL_BULK_COMPACT_ALREADY_INSTALLED');sys.exit(0)
assert 'AM_OSL_MASTER_BULK_CASE_V1' in s
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:100]
 return s.replace(a,b,1)
s=once(s,'<label style="flex-direction:row;align-items:center"><input type="checkbox" name="confirm" value="1">Confirm Apply</label>',
'''<label class="am233-confirm-apply"><input type="checkbox" name="confirm" value="1"><span>Confirm Apply</span></label>''')
s=once(s,'<button type="submit" class="btn primary">Process CSV</button>','<button type="submit" class="btn primary am233-process-csv">Process CSV</button>')
s=once(s,'.am233-bulk-preview{max-height:260px;overflow:auto}',r'''.am233-bulk-preview{max-height:260px;overflow:auto}
/* AM_OSL_BULK_COMPACT_APPLY_V1 */
.am233-bulk{align-items:flex-end!important;gap:8px!important}
.am233-bulk > label.am233-confirm-apply{
 display:inline-flex!important;flex-direction:row!important;align-items:center!important;
 justify-content:flex-start!important;gap:6px!important;flex:0 0 auto!important;
 width:auto!important;min-width:0!important;height:30px!important;
 margin:0!important;padding:0 2px!important;white-space:nowrap!important;
 font-size:11px!important;line-height:1.2!important;box-sizing:border-box!important;
 cursor:pointer;
}
.am233-bulk > label.am233-confirm-apply > input[type="checkbox"]{
 appearance:auto!important;-webkit-appearance:checkbox!important;
 width:14px!important;height:14px!important;min-width:14px!important;min-height:14px!important;
 max-width:14px!important;max-height:14px!important;flex:0 0 14px!important;
 padding:0!important;margin:0!important;border:0!important;border-radius:0!important;
 box-sizing:border-box!important;accent-color:#175ba1;cursor:pointer;
}
.am233-bulk > button.am233-process-csv{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 flex:0 0 auto!important;width:auto!important;min-width:0!important;
 height:30px!important;min-height:30px!important;padding:0 10px!important;margin:0!important;
 border-radius:5px!important;font-size:11px!important;line-height:1.2!important;
 white-space:nowrap!important;box-sizing:border-box!important;
}''')
data=s.encode('utf8','surrogateescape')
with tempfile.TemporaryDirectory() as d:
 t=Path(d)/'index.blade.php';t.write_bytes(data);compiled=Path(d)/'compiled.php'
 script=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
 subprocess.run(['php','-r',script,str(t),str(compiled)],cwd=root,check=True)
 subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('OSL_BULK_COMPACT_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists()
backup.mkdir(parents=True)
shutil.copy2(p,backup/p.name)
def write(b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 write(data)
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 assert p.read_bytes()==data
except BaseException:
 write(old)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 raise
print('OSL_BULK_COMPACT_INSTALLED_NO_DATA_WRITES')

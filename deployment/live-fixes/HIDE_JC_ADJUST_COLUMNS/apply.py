#!/usr/bin/env python3
"""Hide only the Job Card Register adjust-columns toolbar. Keep saved widths and configuration."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/partials/am-column-widths.blade.php'
old=p.read_bytes();s=old.decode('utf8','surrogateescape')
marker='AM_HIDE_JC_REGISTER_ADJUST_COLUMNS_V1'
verify=Path(__file__).with_name('verify.php')
if marker in s:
 if mode=='apply':subprocess.run(['php',str(verify)],cwd=root,check=True)
 print('JC_ADJUST_BUTTON_ALREADY_HIDDEN');sys.exit(0)
a=" root.querySelectorAll('table').forEach(register);\n if(!registry.size||bar)return;"
assert s.count(a)==1 and 'AM_ERP_MODULE_REPORT_WIDTHS_V2' in s
s=s.replace(a," root.querySelectorAll('table').forEach(register);\n // "+marker+": preserve stored layouts, omit only the register toolbar.\n if(route==='erp.job-cards.index')return;\n if(!registry.size||bar)return;",1)
with tempfile.TemporaryDirectory() as d:
 t=Path(d)/'candidate.blade.php';t.write_bytes(s.encode('utf8','surrogateescape'));compiled=Path(d)/'compiled.php'
 code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();$r=app('router')->getRoutes()->getByName('erp.job-cards.index');if(!$r||$r->uri()!=='erp/job-cards')exit(7);file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
 subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True)
 subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
 js=s.split('<script id="am-column-widths-script">',1)[1].split('</script>',1)[0]
 f=Path(d)/'columns.js';f.write_text(js)
 if shutil.which('node'):subprocess.run(['node','--check',str(f)],check=True)
print('JC_ADJUST_BUTTON_PREFLIGHT_PASS')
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
 print('JC_ADJUST_BUTTON_ROLLED_BACK');raise
print('JC_ADJUST_BUTTON_HIDDEN_ON_REGISTER_ONLY_NO_DB_WRITES')

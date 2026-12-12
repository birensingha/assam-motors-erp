#!/usr/bin/env python3
"""Restore exactly the eight pre-update OSL files. Never delete purchase data."""
from pathlib import Path
import os,sys,tempfile,subprocess,shutil,hashlib
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
marker=b'AM_OSL_DIRECT_VEHICLE_V1'
paths=['app/Services/PurchaseService.php','app/Http/Controllers/Web/AdminPurchasePageController.php','app/Http/Controllers/Web/AdminOslPurchaseBatchController.php','resources/views/purchases/osl-create.blade.php','public/js/am232-osl-purchase.js','resources/views/purchases/osl-batch-edit.blade.php','resources/views/purchases/show.blade.php','resources/views/purchases/print.blade.php']
current={p:(root/p).read_bytes() for p in paths}
verify=Path(__file__).with_name('rollback-verify.php')
subprocess.run(['php',str(verify),'guard'],cwd=root,check=True)
if not any(marker in b for b in current.values()):
 print('OSL_ROLLBACK_ALREADY_RESTORED')
 subprocess.run(['php',str(verify),'verify'],cwd=root,check=True)
 sys.exit(0)
assert all(marker in b for b in current.values()),'Mixed source state; refusing to overwrite unrelated changes'
parent=root/'storage/app/am-backups'
backups=[d for d in parent.glob(marker.decode()+'-*') if d.is_dir() and all((d/Path(p).name).is_file() for p in paths)]
assert len(backups)==1,'Expected one complete original deployment backup'
backup=backups[0]
original={p:(backup/Path(p).name).read_bytes() for p in paths}
assert not any(marker in b for b in original.values()),'Backup contains new code'
print('OSL_ROLLBACK_ORIGINAL_BACKUP='+backup.name)
with tempfile.TemporaryDirectory() as d:
 for i,(p,b) in enumerate(original.items()):
  t=Path(d)/(str(i)+'-'+Path(p).name);t.write_bytes(b)
  if p.endswith('.blade.php'):
   compiled=Path(d)/(str(i)+'.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
  if p.endswith('.php'):subprocess.run(['php','-l',str(t)],cwd=root,check=True)
  elif shutil.which('node'):subprocess.run(['node','--check',str(t)],cwd=root,check=True)
# Save current code too, in case verification fails.
rescue=Path(tempfile.mkdtemp(prefix='OSL_ROLLBACK_RESCUE-',dir=parent))
for p,b in current.items():(rescue/Path(p).name).write_bytes(b)
def write(p,b):
 f=root/p;fd,tmp=tempfile.mkstemp(dir=f.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,f.stat().st_mode&0o777);os.replace(tmp,f)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,b in original.items():
  assert (root/p).read_bytes()==current[p],'Concurrent file update'
  write(p,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(verify),'verify'],cwd=root,check=True)
 for p,b in original.items():
  assert (root/p).read_bytes()==b,'Restored file differs from original backup'
  print('OSL_ROLLBACK_EXACT_MATCH '+p+' '+hashlib.sha256(b).hexdigest())
except BaseException:
 for p,b in current.items():write(p,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('OSL_ROLLBACK_ABORTED_RESCUE_RESTORED');raise
print('OSL_ROLLBACK_SUCCESS_ORIGINAL_FILES_RESTORED_NO_DATA_DELETED')

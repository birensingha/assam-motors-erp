#!/usr/bin/env python3
"""Correct incompatible system actor on midnight pause; preserve auto-pause reason."""
from pathlib import Path
import os,sys,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'app/Services/RotWorkflowService.php'
old=p.read_bytes()
s=old.decode('utf8','surrogateescape')
marker='AM_ROT_MIDNIGHT_ACTOR_SCHEMA_COMPAT_20261209'
if marker in s:print('JC_ROT_ACTOR_ALREADY_INSTALLED');sys.exit(0)
assert 'AM_ROT_MIDNIGHT_AUTO_PAUSE_V1' in s
anchor="            $rot->last_action_by = 'system';"
assert s.count(anchor)==1,'Source drift'
s=s.replace(anchor,"            // "+marker+"\n            // Nullable legacy admin/staff ENUM: no human actor for a scheduler action.\n            // AUTO_MIDNIGHT_PAUSE history remains the authoritative system attribution.\n            $rot->last_action_by = null;",1)
schema=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();$c=\Illuminate\Support\Facades\DB::selectOne("SELECT COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='rot_sessions' AND COLUMN_NAME='last_action_by'");if(!$c||$c->IS_NULLABLE!=='YES'||$c->COLUMN_TYPE!=="enum('admin','staff')")exit(1);echo "JC_ROT_ACTOR_SCHEMA_COMPAT_PASS\n";"""
subprocess.run(['php','-r',schema],cwd=root,check=True)
data=s.encode('utf8','surrogateescape')
with tempfile.TemporaryDirectory() as d:
 t=Path(d)/p.name;t.write_bytes(data);subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('JC_ROT_ACTOR_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent));shutil.copy2(p,backup/p.name)
def write(b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
write(data)
assert p.read_bytes()==data
print('JC_ROT_ACTOR_PATCH_INSTALLED_NO_SCHEMA_CHANGE')

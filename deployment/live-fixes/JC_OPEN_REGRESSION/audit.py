#!/usr/bin/env python3
from pathlib import Path
import re,sys,subprocess
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'app/Http/Controllers/Web/AdminJobCardPageController.php'
lines=p.read_text(errors='replace').splitlines()
for i in range(315,min(350,len(lines))):print('JC_SHOW',i+1,lines[i])
for p in (root/'app').rglob('*.php'):
 s=p.read_text(errors='replace')
 if 'Midnight ROT pause failed' in s or ('last_action_by' in s and re.search(r'midnight',s,re.I)):
  print('ROT_SOURCE',p.relative_to(root))
  if len(s)<45000:print(s)
  else:
   lines=s.splitlines();ix=set()
   for i,l in enumerate(lines):
    if re.search(r'midnight|last_action_by',l,re.I):ix.update(range(max(0,i-8),min(len(lines),i+10)))
   for i in sorted(ix):print(i+1,lines[i])
code=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo 'ROT_ACTOR_SCHEMA='.json_encode(\Illuminate\Support\Facades\DB::select("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='last_action_by'")).PHP_EOL;
echo 'ROT_ACTOR_VALUES='.json_encode(\Illuminate\Support\Facades\DB::table('rot_sessions')->selectRaw('last_action_by, COUNT(*) AS n')->groupBy('last_action_by')->get()).PHP_EOL;
"""
subprocess.run(['php','-r',code],cwd=root,check=True)
print('JC_ROT_SCHEMA_AUDIT_COMPLETE')

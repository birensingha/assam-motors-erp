#!/usr/bin/env python3
from pathlib import Path
import sys,re
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for i,l in enumerate((root/'routes/web.php').read_text(errors='replace').splitlines(),1):
 if re.search(r'osl.master|oslMaster|masters.*osl|bulk|import',l,re.I):print('ROUTE',i,l)
for p in (root/'app/Http/Controllers').rglob('*.php'):
 s=p.read_text(errors='replace')
 if 'workshop_osl_master' not in s and not re.search(r'function\s+\w*oslMaster',s,re.I):continue
 print('CONTROLLER',p.relative_to(root))
 if 'QuickMaster' in p.name:print(s);continue
 lines=s.splitlines()
 ix=set()
 for i,l in enumerate(lines):
  if re.search(r'function\s+\w*(?:osl|master|import|bulk)\w*\s*\(',l,re.I):
   end=next((j for j in range(i+1,len(lines)) if re.match(r'\s*(public|private|protected)\s+function\s+',lines[j])),len(lines))
   if re.search(r'workshop_osl_master|osl.master|oslMaster', '\n'.join(lines[i:end]),re.I):ix.update(range(i,end))
 for i in sorted(ix):print(f'{i+1}: {lines[i]}')
for p in (root/'resources/views').rglob('*.blade.php'):
 if not re.search(r'osl|master',p.name,re.I):continue
 s=p.read_text(errors='replace')
 if re.search(r'OSL Master|osl.master',s,re.I) and ('osl_name' in s or 'oslMaster' in s):
  print('VIEW',p.relative_to(root))
  if len(s)<35000:print(s)
  else:
   for i,l in enumerate(s.splitlines(),1):
    if re.search(r'osl_name|uppercase|toUpperCase|import|bulk|osl.master',l,re.I):print(i,l)
# Only exception headlines and first application stack frame; never dump request data or credentials.
for p in sorted((root/'storage/logs').glob('laravel*.log'),key=lambda p:p.stat().st_mtime,reverse=True)[:3]:
 s=p.open('rb');s.seek(max(0,p.stat().st_size-2000000));lines=s.read().decode('utf8','replace').splitlines();s.close()
 for i,l in enumerate(lines):
  if re.search(r'^\[\d{4}-.*(?:ERROR|CRITICAL)',l) and re.search(r'osl|master',l,re.I):
   msg=l.split(' {"',1)[0]
   if 'SQLSTATE' in msg:msg=msg.split('(Connection:',1)[0].split('(SQL:',1)[0]
   print('ERROR_HEAD',msg[:700])
   for x in lines[i+1:i+25]:
    if re.search(r'/app/Http/Controllers/|/storage/framework/views/',x):
     print('APP_FRAME',x.split('):',1)[0][:500]);break
print('OSL_MASTER_SOURCE_AUDIT_COMPLETE_NO_WRITES')

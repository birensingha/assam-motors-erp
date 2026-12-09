#!/usr/bin/env python3
from pathlib import Path
import re,sys
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for p in sorted((root/'storage/logs').glob('laravel*.log'),key=lambda p:p.stat().st_mtime,reverse=True)[:3]:
 with p.open('rb') as f:
  f.seek(max(0,p.stat().st_size-3000000));lines=f.read().decode('utf8','replace').splitlines()
 matches=[]
 for i,l in enumerate(lines):
  if re.match(r'^\[\d{4}-.*(?:ERROR|CRITICAL):',l):
   msg=l.split(' {"',1)[0].split('(Connection:',1)[0].split('(SQL:',1)[0]
   frames=[x.split('):',1)[0][:400] for x in lines[i+1:i+35] if '/app/Http/Controllers/' in x or '/storage/framework/views/' in x]
   matches.append((msg[:700],frames[:3]))
 for msg,frames in matches[-18:]:print('ERROR_HEAD',msg);print('APP_FRAMES',frames)
for i,l in enumerate((root/'routes/web.php').read_text(errors='replace').splitlines(),1):
 if re.search(r'job-cards.*(?:index|show|credit-correction)|name\(.erp.job-cards.(?:index|show)',l):print('ROUTE',i,l[:700])
for rel in ['resources/views/job-cards/index.blade.php','resources/views/job-cards/show.blade.php','resources/views/job-cards/credit-correction.blade.php']:
 p=root/rel
 print('VIEW',rel,p.exists())
 for i,l in enumerate(p.read_text(errors='replace').splitlines(),1):
  if re.search(r'AM_PAID_|am63CanPaidReturn|am63CanReturn|am62CanReview|data-post=',l):print(i,l[:1200])
print('JC_OPEN_LOG_AUDIT_COMPLETE')

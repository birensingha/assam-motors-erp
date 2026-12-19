#!/usr/bin/env python3
"""Staging print-only adjustment: increase clearance before existing signature."""
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
paths=['invoices/print.blade.php','invoices/direct-print.blade.php','direct-osl-sales/print.blade.php','estimates/print.blade.php','job-cards/summary-print.blade.php','money-receipts/print.blade.php','procurement/grn-print.blade.php','purchase-returns/print.blade.php']
paths=[root/'resources/views'/p for p in paths]
old={p:p.read_text() for p in paths}
a='max-width:190mm;margin:10mm auto 0;padding:0 0 2mm'
b='max-width:190mm;margin:20mm auto 0;padding:0 0 2mm'
new={}
for p,s in old.items():
 if s.count(a)!=1 or s.count('class="am-print-signoff"')!=1 or 'height:30mm;min-height:30mm' not in s:raise RuntimeError('STOP footer source mismatch '+str(p.name))
 new[p]=s.replace(a,b,1)
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(p,s):
 with tempfile.NamedTemporaryFile(mode='w',dir=p.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,p.stat().st_mode & 0o777);os.replace(tmp,p)
with tempfile.TemporaryDirectory() as td:
 d=Path(td)
 for i,(p,s) in enumerate(new.items()):
  f=d/(str(i)+'.blade.php');f.write_text(s);c=d/(str(i)+'.php')
  run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(c)])
  run(['php','-l',str(c)])
 backup=Path(tempfile.mkdtemp(prefix='print-signoff-lower-',dir=root/'storage/app'))
 for p,s in old.items():
  if p.read_text()!=s:raise RuntimeError('STOP concurrent edit')
  f=backup/p.relative_to(root);f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,f)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','view:clear'])
  for p,s in new.items():
   if p.read_text()!=s:raise RuntimeError('STOP installed source mismatch')
  print('PRINT_SIGNOFF_LOWER_STAGING_PASS; EIGHT_TEMPLATES; GAP_20MM; STAMP_30MM; NO_DB_WRITES',flush=True)
 except Exception:
  for p,s in old.items():put(p,s)
  run(['php','artisan','view:clear']);print('PRINT_SIGNOFF_LOWER_ROLLBACK',flush=True);raise

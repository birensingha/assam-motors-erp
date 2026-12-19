#!/usr/bin/env python3
"""GRN vendor copy only: compact signature spacing, preserve stamp clearance."""
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
p=root/'resources/views/procurement/grn-print.blade.php'
old=p.read_text()
a='max-width:190mm;margin:20mm auto 0;padding:0 0 2mm'
b='max-width:190mm;margin:5mm auto 0;padding:0 0 2mm'
c='height:30mm;min-height:30mm'
d='height:18mm;min-height:18mm'
if old.count(a)!=1 or old.count(c)!=1 or old.count('class="am-print-signoff"')!=1:raise RuntimeError('STOP footer source mismatch')
new=old.replace(a,b,1).replace(c,d,1)
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(s):
 with tempfile.NamedTemporaryFile(mode='w',dir=p.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,p.stat().st_mode & 0o777);os.replace(tmp,p)
with tempfile.TemporaryDirectory() as td:
 f=Path(td)/'candidate.blade.php';f.write_text(new);compiled=Path(td)/'compiled.php'
 run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)])
 run(['php','-l',str(compiled)])
 if p.read_text()!=old:raise RuntimeError('STOP concurrent edit')
 backup=Path(tempfile.mkdtemp(prefix='grn-compact-signoff-',dir=root/'storage/app'));shutil.copy2(p,backup/p.name)
 try:
  put(new);run(['php','artisan','view:clear'])
  if p.read_text()!=new:raise RuntimeError('STOP installed source mismatch')
  print('GRN_COMPACT_SIGNOFF_STAGING_PASS; GAP_5MM; STAMP_18MM; GRN_ONLY; NO_DB_WRITES',flush=True)
 except Exception:
  put(old);run(['php','artisan','view:clear']);print('GRN_COMPACT_SIGNOFF_ROLLBACK',flush=True);raise

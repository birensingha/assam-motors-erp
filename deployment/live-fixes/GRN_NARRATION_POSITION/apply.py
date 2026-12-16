#!/usr/bin/env python3
"""Move existing GRN narration below the received items table; staging only."""
from pathlib import Path
import sys,tempfile,subprocess,os,shutil,re
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
p=root/'resources/views/procurement/receive.blade.php'
old=p.read_text()
pattern=r'<label style="grid-column:1 / -1">Narration / Remarks\s*<textarea name="notes"[^>]*>.*?</textarea>\s*</label>'
hits=list(re.finditer(pattern,old,re.S))
if len(hits)!=1:raise RuntimeError('STOP narration anchor mismatch')
block=hits[0].group()
if old.count('name="notes"')!=1 or "{{ old('notes') }}" not in block:raise RuntimeError('STOP existing notes binding mismatch')
new=old[:hits[0].start()]+old[hits[0].end():]
if new.count('id="am260-grn-rows"')!=1:raise RuntimeError('STOP inventory tbody mismatch')
start=new.index('id="am260-grn-rows"')
match=re.search(r'</table>\s*</div>',new[start:])
if not match:raise RuntimeError('STOP inventory close missing')
end=start+match.end()
new=new[:end]+'\n      <div style="margin:12px 0">\n        '+block.replace('style="grid-column:1 / -1"','style="display:block"')+'\n      </div>'+new[end:]
if not new.index('id="am260-grn-rows"')<new.index('name="notes"')<new.index('name="opening_acknowledged"')<new.index('type="submit"'):raise RuntimeError('STOP narration position')
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
with tempfile.TemporaryDirectory() as t:
 d=Path(t);f=d/'candidate.blade.php';f.write_text(new);compiled=d/'compiled.php'
 run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)])
 run(['php','-l',str(compiled)])
 if p.read_text()!=old:raise RuntimeError('STOP concurrent edit')
 backup=Path(tempfile.mkdtemp(prefix='grn-narration-position-',dir=root/'storage/app'));shutil.copy2(p,backup/p.name)
 def put(s):
  with tempfile.NamedTemporaryFile(mode='w',dir=p.parent,delete=False) as w:
   w.write(s);tmp=Path(w.name)
  os.chmod(tmp,p.stat().st_mode & 0o777);os.replace(tmp,p)
 try:
  put(new);run(['php','artisan','view:clear'])
  print(run(['php',str(Path(__file__).resolve().parent/'verify.php')]),flush=True)
 except Exception:
  put(old);run(['php','artisan','view:clear']);print('GRN_NARRATION_POSITION_ROLLBACK',flush=True);raise
 print('GRN_NARRATION_POSITION_STAGING_PASS; NO_DB_WRITES',flush=True)

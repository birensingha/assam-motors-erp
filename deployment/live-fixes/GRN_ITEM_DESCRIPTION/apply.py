#!/usr/bin/env python3
"""GRN inward item description; preserve all stock, billing and item master logic."""
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
here=Path(__file__).resolve().parent
C='app/Http/Controllers/Web/AdminProcurementGrnController.php'
R='resources/views/procurement/receive.blade.php'
S='resources/views/procurement/grn-show.blade.php'
P='resources/views/procurement/grn-print.blade.php'
old={p:(root/p).read_text() for p in [C,R,S,P]}
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP anchor mismatch '+a[:110])
 return s.replace(a,b,1)
def method(s,start,end,fn):
 a=s.index(start);b=s.index(end,a+len(start))
 return s[:a]+fn(s[a:b])+s[b:]
c=once(old[C],"'po_line_id'=>(int)($line['po_line_id']??0)];","'po_line_id'=>(int)($line['po_line_id']??0),\n                 'item_description'=>$mode==='receipt'?(trim((string)($line['item_description']??''))?:null):null];")
def post(s):
 s=once(s,"'lines.*.part_search_label'=>['nullable','string','max:220'],","'lines.*.part_search_label'=>['nullable','string','max:220'],\n           'lines.*.item_description'=>['nullable','string','max:500'],")
 return once(s,"'provisional_unit_cost'=>$l['unit_cost'],","'provisional_unit_cost'=>$l['unit_cost'],\n                    'item_description'=>$l['item_description'],")
c=method(c,'    public function postReceipt(','    private function pendingRows(',post)
c=once(c,"'l.id','l.part_master_id','l.qty_received','l.qty_billed',","'l.id','l.part_master_id','l.qty_received','l.qty_billed','l.item_description',")
c=once(c,"'l.qty_received','l.qty_billed','p.part_code','p.part_name','p.unit'","'l.qty_received','l.qty_billed','l.item_description','p.part_code','p.part_name','p.unit'")
r=once(old[R],'<th style="width:42%">Part Code / Name</th><th>Current ERP Stock</th>','<th style="width:30%">Part Code / Name</th><th style="width:25%">Item Description / Remarks</th><th>Current ERP Stock</th>')
r=once(r,'<td class="{{ $line->stock_qty===null || $line->stock_qty<0?', '''<td><input type="text" name="lines[{{ $idx }}][item_description]" maxlength="500" placeholder="Optional item details" value="{{ old('lines.'.$idx.'.item_description') }}" style="width:100%;min-width:140px"></td>
              <td class="{{ $line->stock_qty===null || $line->stock_qty<0?''')
r=once(r,'<td class="muted">From Parts Master</td>','''<td><input type="text" name="lines[0][item_description]" maxlength="500" placeholder="Optional item details" value="{{ old('lines.0.item_description') }}" style="width:100%;min-width:140px"></td>
            <td class="muted">From Parts Master</td>''')
# Existing row cloning already renumbers and clears every input.
if "el.name.replace(/\\[\\d+\\]/" not in r or "el.value=el.name&&el.name.includes('[unit_cost]')?'0':'';" not in r:raise RuntimeError('STOP row clone changed')
s=once(old[S],'<div class="small">{{ $line->part_code }} / {{ $line->unit }}</div></td>','''<div class="small">{{ $line->part_code }} / {{ $line->unit }}</div>@if(trim((string)$line->item_description)!=='')<div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $line->item_description }}</div>@endif</td>''')
p=once(old[P],'<td><strong>{{ $line->part_name }}</strong></td>','''<td><strong>{{ $line->part_name }}</strong>@if(trim((string)$line->item_description)!=='')<div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $line->item_description }}</div>@endif</td>''')
new={C:c,R:r,S:s,P:p}
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(p,s):
 dest=root/p
 with tempfile.NamedTemporaryFile(mode='w',dir=dest.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,dest.stat().st_mode & 0o777);os.replace(tmp,dest)
with tempfile.TemporaryDirectory() as td:
 d=Path(td)
 for i,(p,s) in enumerate(new.items()):
  f=d/(str(i)+'.php');f.write_text(s)
  if p.endswith('.blade.php'):
   compiled=d/('compiled'+str(i)+'.php')
   run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)]);f=compiled
  run(['php','-l',str(f)])
 backup=Path(tempfile.mkdtemp(prefix='grn-item-description-',dir=root/'storage/app'))
 for p,s in old.items():
  if (root/p).read_text()!=s:raise RuntimeError('STOP concurrent edit')
  f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,f)
 print('GRN_ITEM_DESCRIPTION_PREFLIGHT_PASS',flush=True)
 # Additive schema only. No existing receipt values are changed; retain nullable column if source rollback is needed.
 print(run(['php',str(here/'schema.php'),str(backup)]),flush=True)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','view:clear'])
  out=run(['php',str(here/'verify.php')]);print(out,flush=True)
  if 'GRN_ITEM_DESCRIPTION_POST_ROLLBACK_PASS' not in out:raise RuntimeError('STOP missing post test')
 except Exception:
  for p,s in old.items():put(p,s)
  run(['php','artisan','view:clear']);print('GRN_ITEM_DESCRIPTION_SOURCE_ROLLBACK; NULLABLE_COLUMN_RETAINED',flush=True);raise
 print('GRN_ITEM_DESCRIPTION_STAGING_PASS; NO_TEST_ROWS_RETAINED',flush=True)

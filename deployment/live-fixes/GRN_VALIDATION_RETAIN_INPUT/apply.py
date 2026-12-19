#!/usr/bin/env python3
"""Restore submitted GRN inputs after validation errors. No accounting/schema changes."""
from pathlib import Path
import sys,re,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
R='resources/views/procurement/receive.blade.php'
C='app/Http/Controllers/Web/AdminProcurementGrnController.php'
old={p:(root/p).read_text() for p in [R,C]}
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP anchor '+a[:100])
 return s.replace(a,b,1)
r=old[R];c=old[C]
# Recover the PO context even if a validation redirect loses its query string.
a=c.index('    public function newReceipt(');b=c.index('    public function postReceipt(',a)
method=c[a:b]
method=once(method,"$poId=max(0,(int)$request->query('po_id',0));","$poId=max(0,(int)$request->query('po_id',old('po_id',0)));")
c=c[:a]+method+c[b:]
# Replay all entered rows (including an invalid/unmatched search), preserving submitted indices.
start=r.index('<tbody id="am260-grn-rows">')
end=r.index('</tbody>',start)
body=r[start:end]
a=body.index('@else',body.index('@endforeach'))
b=body.index('@endif',a)
normal=body[a:b]
if normal.count('<tr class="line">')!=1:raise RuntimeError('STOP normal row layout')
normal=once(normal,'@else',r"""@else
          @php
            $amOldLines=old('lines',[]);
            $amOldLines=is_array($amOldLines)?array_slice(array_filter($amOldLines,'is_array'),0,100,true):[];
            $amOldLines=array_filter($amOldLines,fn($row,$key)=>ctype_digit((string)$key)&&strlen((string)$key)<=9,ARRAY_FILTER_USE_BOTH);
            $amOldLines=$amOldLines?:[0=>[]];
            $amPartLookup=$parts->keyBy('id');
          @endphp
          @foreach($amOldLines as $idx=>$amRow)
          @php
            $amVal=fn($key,$fallback='')=>is_scalar($amRow[$key]??null)?(string)$amRow[$key]:$fallback;
            $amPart=$amPartLookup->get((int)$amVal('part_master_id'));
            $amLabel=$amVal('part_search_label',$amPart?($amPart->part_code.' | '.$amPart->part_name):'');
          @endphp""")
normal=normal.replace('lines[0][','lines[{{ $idx }}][')
normal=once(normal,'placeholder="Type Part Code / Name; select option">','placeholder="Type Part Code / Name; select option" value="{{ $amLabel }}">')
normal=once(normal,'class="part-id">','class="part-id" value="{{ $amVal(\'part_master_id\') }}">')
normal=once(normal,"{{ old('lines.0.item_description') }}","{{ $amVal('item_description') }}")
normal=once(normal,'class="qty" placeholder="0.000">','class="qty" placeholder="0.000" value="{{ $amVal(\'qty\') }}">')
normal=once(normal,'[unit_cost]" value="0">','[unit_cost]" value="{{ $amVal(\'unit_cost\',\'0\') }}">')
normal=once(normal,'</tr>','</tr>\n          @endforeach')
body=body[:a]+normal+body[b:]
# PO rows recover by immutable PO line ID (not positional index).
body=once(body,'@foreach($orderLines as $idx=>$line)',r"""@foreach($orderLines as $idx=>$line)
            @php
              $amSubmitted=old('lines',[]);
              $amSubmitted=is_array($amSubmitted)?$amSubmitted:[];
              $amPrevious=collect($amSubmitted)->first(fn($x)=>is_array($x)&&(string)($x['po_line_id']??'')===(string)$line->id)??[];
              $amPoVal=fn($key,$fallback='')=>is_scalar($amPrevious[$key]??null)?(string)$amPrevious[$key]:$fallback;
            @endphp""")
body=once(body,"{{ old('lines.'.$idx.'.item_description') }}","{{ $amPoVal('item_description') }}")
body=once(body,"value=\"{{ number_format((float)$line->qty_ordered-(float)$line->qty_received,3,'.','') }}\"","value=\"{{ $amPoVal('qty',number_format((float)$line->qty_ordered-(float)$line->qty_received,3,'.','')) }}\"")
body=once(body,"value=\"{{ number_format((float)$line->expected_unit_cost,2,'.','') }}\"","value=\"{{ $amPoVal('unit_cost',number_format((float)$line->expected_unit_cost,2,'.','')) }}\"")
r=r[:start]+body+r[end:]
# Native old input is authoritative after a rejected submission; leave existing draft storage intact.
r=once(r,'id="am260-grn-form">','id="am260-grn-form" data-grn-validation-replay="{{ session()->hasOldInput() ? \'1\' : \'0\' }}">')
r=once(r,'var next=1;',r"""var form=document.getElementById('am260-grn-form');
  var next=1;
  var template=tbody.querySelector('.line').cloneNode(true);
  function refreshNext(){
    Array.from(tbody.querySelectorAll('input[name]')).forEach(function(el){
      var m=el.name.match(/^lines\[(\d+)\]/);if(m)next=Math.max(next,Number(m[1])+1);
    });
  }
  refreshNext();""")
r,n=re.subn(r"var first=tbody\.querySelector\('\.line'\);\s*if\(!first\)\{location\.reload\(\);return;\}\s*var clone=first\.cloneNode\(true\);","refreshNext();\n     var clone=template.cloneNode(true);",r,count=1)
if n!=1:raise RuntimeError('STOP row clone source mismatch')
r=once(r,"window.am260CheckRows=function(){if(!tbody.children.length)location.reload();};","window.am260CheckRows=function(){if(!tbody.children.length)am260AddGrnRow();};")
# If a typed part is unmatched, do not silently drop the row on submission.
r,n=re.subn(r"Array\.from\(tbody\.querySelectorAll\('\.part-search'\)\)\.forEach\(sync\);\s*var selected=",r"""Array.from(tbody.querySelectorAll('.part-search')).forEach(sync);
      var invalid=Array.from(tbody.querySelectorAll('.line')).find(function(row){
        var label=row.querySelector('.part-search'), id=row.querySelector('.part-id'),qty=row.querySelector('.qty');
        return !Number(id.value)&&(label.value.trim()!==''||Number(qty.value)>0);
      });
      if(invalid){e.preventDefault();invalid.querySelector('.part-search').focus();alert('Select a valid Part for this row. Your entries have been retained.');return;}
      var selected=""",r,count=1)
if n!=1:raise RuntimeError("STOP submit handler mismatch")
r=once(r,"@if($errors->any())<div class=\"errors\"><strong>Please correct:</strong>","@if($errors->any())<div class=\"errors\"><strong>Please correct:</strong><p>Your submitted GRN entries are retained below. Correct the indicated problem and save again.</p>")
# Numeric invalid values are preserved if HTML number inputs accept them; validation rules unchanged.
new={R:r,C:c}
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(p,s):
 dest=root/p
 with tempfile.NamedTemporaryFile(mode='w',dir=dest.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,dest.stat().st_mode & 0o777);os.replace(tmp,dest)
with tempfile.TemporaryDirectory() as td:
 d=Path(td)
 for i,(p,s) in enumerate(new.items()):
  f=d/(str(i)+'.php');f.write_text(s)
  if p==R:
   compiled=d/'compiled.php'
   run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)]);f=compiled
  run(['php','-l',str(f)])
 backup=Path(tempfile.mkdtemp(prefix='grn-validation-retain-',dir=root/'storage/app'))
 for p,s in old.items():
  if (root/p).read_text()!=s:raise RuntimeError('STOP concurrent edit')
  f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,f)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','view:clear'])
  out=run(['php',str(Path(__file__).resolve().parent/'verify.php')]);print(out,flush=True)
  if 'GRN_RETAIN_INPUT_RENDER_PASS' not in out:raise RuntimeError('STOP missing render test')
 except Exception:
  for p,s in old.items():put(p,s)
  run(['php','artisan','view:clear']);print('GRN_RETAIN_INPUT_ROLLBACK',flush=True);raise
 print('GRN_RETAIN_INPUT_STAGING_PASS; NO_DB_WRITES',flush=True)

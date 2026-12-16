#!/usr/bin/env python3
"""Add audited remove-item control using original GRN quantity reversal, never hard delete."""
from pathlib import Path
import sys,os,tempfile,subprocess
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
here=Path(__file__).resolve().parent
marker='AM_GRN_REMOVE_ITEM_V1'
paths=['resources/views/procurement/grn-edit.blade.php','app/Http/Controllers/Web/AdminProcurementGrnController.php','resources/views/procurement/grn-show.blade.php','resources/views/procurement/grn-print.blade.php']
old={p:(root/p).read_bytes() for p in paths}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
if all(marker in s for s in src.values()):
 if mode=='apply':subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
 print('GRN_REMOVE_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in src.values()),'Partial install'
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]+' count='+str(s.count(a))
 return s.replace(a,b,1)
edit,ctrl,show,pr=paths
s=src[edit]
s=once(s,'<th>Safety</th></tr></thead>','<th>Safety</th><th>Action</th></tr></thead>')
s=once(s,'         @php $isBilled=(float)$line->qty_billed>0.0005; @endphp\n         <tr>',r"""         @php
          $isBilled=(float)$line->qty_billed>0.0005;
          $amRemoved=(float)old('lines.'.$line->id.'.qty',$line->qty_received)<=0.0005 && !$isBilled;
         @endphp
         <tr class="am-grn-existing-row {{ $amRemoved?'am-grn-removed':'' }}">""")
s=once(s,'               @else <small>Qty 0 = reverse entire received amount, if unused stock allows</small>@endif</td>',r"""               @else <small>Qty 0 = reverse entire received amount, if unused stock allows</small>@endif</td>
           <td>
            @if(!$isBilled && (float)$line->qty_received>0.0005 && !$receipt->po_id)
             <button type="button" class="am-grn-remove" data-original-qty="{{ number_format((float)$line->qty_received,3,'.','') }}">{{ $amRemoved?'Undo':'Delete' }}</button>
            @elseif($amRemoved)
             <small>Removed — audit retained</small>
            @else
             <small>Protected</small>
            @endif
           </td>""")
s=once(s,'</style>',r"""
/* AM_GRN_REMOVE_ITEM_V1 */
.am264 .am-grn-remove{border:1px solid #d5a0a0;background:#fff4f4;color:#a52b2b;font-size:11px;font-weight:750;padding:5px 9px;border-radius:5px;cursor:pointer;white-space:nowrap}
.am264 tr.am-grn-removed{background:#f5f5f5!important;color:#737373}
.am264 tr.am-grn-removed .strong{text-decoration:line-through;color:#737373}
</style>""")
s=once(s," const options=Array.from(document.querySelectorAll('#am264-edit-part-master option'));",r""" const options=Array.from(document.querySelectorAll('#am264-edit-part-master option'));
 form.querySelectorAll('.am-grn-existing-row').forEach(row=>{
   const button=row.querySelector('.am-grn-remove'),qty=row.querySelector('input[type="number"][name$="[qty]"]');
   if(!button||!qty)return;
   const refresh=()=>{const removed=Number(qty.value)===0&&qty.value.trim()!=='';row.classList.toggle('am-grn-removed',removed);button.textContent=removed?'Undo':'Delete';};
   button.addEventListener('click',()=>{
    if(Number(qty.value)===0){qty.value=button.dataset.originalQty;}
    else {if(!confirm('Remove this incorrect item? Stock will be reversed only when you save the audited correction.'))return;qty.value='0';}
    qty.dispatchEvent(new Event('input',{bubbles:true}));refresh();
   });
   qty.addEventListener('input',refresh);refresh();
 });""")
src[edit]=s
s=src[ctrl]
a="""                if($edit['delta']<0){
                    // Current available stock is the unconsumed portion."""
b=r"""                if($edit['delta']<0){
                    // AM_GRN_REMOVE_ITEM_V1: prohibit reversal after linked issue/fitting.
                    if($receipt->job_card_id && DB::table('job_card_parts')
                        ->where('job_card_id',$receipt->job_card_id)->where('part_master_id',$edit['part_id'])
                        ->whereRaw("UPPER(TRIM(COALESCE(issue_status,''))) IN ('ISSUED','FITTED')")
                        ->exists())
                        throw ValidationException::withMessages(['lines'=>'Part already issued/fitted to linked Job Card: '.$master->part_name.'. Reconcile the issue before removing received stock.']);
                    // Current available stock is the unconsumed portion."""
s=once(s,a,b)
src[ctrl]=s
# Filter only rendered active line loops, keep controller/audit data and historical records unchanged.
for p in (show,pr):
 s=src[p]
 # Exact loop is resolved against the existing view, no arbitrary code changes.
 import re
 matches=list(re.finditer(r'@(foreach|forelse)\(\$lines as \$line\)',s))
 assert len(matches)==1,'Active lines loop drift '+p
 m=matches[0]
 s=s[:m.start()]+'{{-- '+marker+' --}}\n@'+m.group(1)+"($lines->filter(fn($line)=>(float)$line->qty_received>0.0005 || (float)$line->qty_billed>0.0005) as $line)"+s[m.end():]
 src[p]=s
with tempfile.TemporaryDirectory() as d:
 for i,(p,s) in enumerate(src.items()):
  t=Path(d)/(str(i)+'-'+Path(p).name);t.write_bytes(s.encode('utf8','surrogateescape'))
  if p.endswith('.blade.php'):
   compiled=Path(d)/(str(i)+'.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('GRN_REMOVE_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent))
for p,b in old.items():
 dst=backup/p;dst.parent.mkdir(parents=True,exist_ok=True);dst.write_bytes(b)
def write(p,b):
 f=root/p;fd,tmp=tempfile.mkstemp(dir=f.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,f.stat().st_mode&0o777);os.replace(tmp,f)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,s in src.items():
  assert (root/p).read_bytes()==old[p],'Concurrent source edit'
  write(p,s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
except BaseException:
 for p,b in old.items():write(p,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('GRN_REMOVE_ROLLED_BACK');raise
print('GRN_REMOVE_INSTALLED_NO_REAL_STOCK_CHANGED')

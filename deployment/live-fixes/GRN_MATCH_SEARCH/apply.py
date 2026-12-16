#!/usr/bin/env python3
"""Search GRNs across vendors, then filter pending matching items without losing selections."""
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
C='app/Http/Controllers/Web/AdminProcurementGrnController.php';V='resources/views/procurement/match-bill.blade.php'
old={p:(root/p).read_text() for p in [C,V]}
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP anchor '+a[:100])
 return s.replace(a,b,1)
c=old[C]
anchor='    public function newBill(Request $request): View'
helper=r"""    // Read-only lookup, including fully matched receipts; no cross-vendor posting.
    private function grnBillLookup(string $search,int $vendorId): \Illuminate\Support\Collection
    {
        if($search==='')return collect();
        $needle='%'.str_replace(['!','%','_'],['!!','!%','!_'],mb_strtolower($search)).'%';
        $compact=preg_replace('/[^a-z0-9]/','',mb_strtolower($search));
        $q=DB::table('am260_grn_lines as l')
            ->join('am260_grns as g','g.id','=','l.grn_id')
            ->join('workshop_vendors as v','v.id','=','g.vendor_id')
            ->join('parts_master as p','p.id','=','l.part_master_id')
            ->leftJoin('job_cards as jc','jc.id','=','l.job_card_id')
            ->leftJoin('am260_purchase_orders as po','po.id','=','g.po_id')
            ->when($vendorId,fn($q)=>$q->where('g.vendor_id',$vendorId))
            ->where(function($q)use($needle,$compact){
                foreach(['p.part_name','p.part_code','l.item_description','jc.vehicle_reg_no','jc.job_no','g.grn_no','g.challan_no','po.po_no','v.vendor_name'] as $field)
                    $q->orWhereRaw("LOWER(COALESCE($field,'')) LIKE ? ESCAPE '!'",[$needle]);
                if($compact!==''){
                    foreach(['jc.vehicle_reg_no','jc.job_no','g.grn_no'] as $field)
                        $q->orWhereRaw("REGEXP_REPLACE(LOWER(COALESCE($field,'')), '[^a-z0-9]', '') LIKE ?",['%'.$compact.'%']);
                }
            });
        return $q->orderByDesc('g.receipt_date')->orderByDesc('l.id')->limit(101)
            ->get(['l.id','l.grn_id','l.qty_received','l.qty_billed','l.item_description','g.vendor_id','g.grn_no','g.challan_no','g.receipt_date','g.status','v.vendor_name','p.part_name','p.part_code','jc.job_no','jc.vehicle_reg_no']);
    }

"""
c=once(c,anchor,helper+anchor)
a=c.index(anchor);b=c.index('    private function price(',a);m=c[a:b]
m=once(m,"$all['pending']=$this->pendingRows($vendorId);",r"""$all['pending']=$this->pendingRows($vendorId);
        $raw=$request->query('q','');
        $all['grnSearch']=is_string($raw)?mb_substr(trim($raw),0,100):'';
        $all['grnLookup']=$this->grnBillLookup($all['grnSearch'],$vendorId);""")
c=c[:a]+m+c[b:]
v=old[V]
v=once(v,'grid-template-columns:minmax(250px,490px) auto','grid-template-columns:minmax(190px,1fr) minmax(220px,1.4fr) auto')
v=once(v,'<select name="vendor_id" required>','<select name="vendor_id">')
v=once(v,'<option value="">Choose Vendor</option>','<option value="">All Vendors — Search GRN</option>')
v=once(v,'<div style="display:flex;align-items:end"><button class="btn" type="submit">Show Pending Challans</button></div>',r"""<label>Search GRN / Item / Vehicle / Job Card
          <input type="search" name="q" maxlength="100" value="{{ $grnSearch }}" placeholder="Part name, AS01FQ6349, JC No., GRN or Challan">
        </label>
        <div style="display:flex;align-items:end;gap:6px"><button class="btn primary" type="submit">Search / Show Pending</button><a class="btn" href="{{ route('erp.procurement.bill.create') }}">Clear</a></div>""")
anchor='   @if($selectedVendor)'
lookup=r"""   @if($grnSearch!=='' && !$selectedVendor)
   <section class="panel">
     <h3 style="margin:0 0 9px">GRN Search Results — {{ $grnSearch }}</h3>
     @if($grnLookup->count()>100)<p class="muted">First 100 matching items shown. Refine your search.</p>@endif
     <div class="wrap"><table><thead><tr><th>Vendor</th><th>GRN / Challan / Date</th><th>Vehicle / Job Card</th><th>Part / Description</th><th>Pending Qty</th><th>Action</th></tr></thead><tbody>
     @forelse($grnLookup->take(100) as $hit)
       @php $due=round((float)$hit->qty_received-(float)$hit->qty_billed,3); @endphp
       <tr><td>{{ $hit->vendor_name }}</td>
       <td>{{ $hit->grn_no }}<div class="muted">{{ $hit->challan_no }} · {{ $hit->receipt_date }}</div></td>
       <td>{{ $hit->vehicle_reg_no?:'STOCK' }}<div class="muted">{{ $hit->job_no?:'—' }}</div></td>
       <td>{{ $hit->part_name }}<div class="muted">{{ $hit->part_code }} · {{ $hit->item_description }}</div></td>
       <td>{{ number_format(max(0,$due),3) }}<div class="muted">{{ $hit->status }} · {{ $due>0.0005?'Pending':'No bill pending' }}</div></td>
       <td><a class="btn" href="{{ route('erp.procurement.grn.show',['grn'=>$hit->grn_id]) }}" target="_blank" rel="noopener">Open GRN</a>
       @if($due>0.0005 && $hit->status==='RECEIVED')<a class="btn primary" href="{{ route('erp.procurement.bill.create',['vendor_id'=>$hit->vendor_id,'q'=>$grnSearch]) }}">Match Vendor Bill</a>@endif</td></tr>
     @empty<tr><td colspan="6" style="text-align:center;padding:20px">No matching GRN found. Try another part, vehicle, Job Card or challan number.</td></tr>@endforelse
     </tbody></table></div>
   </section>
   @endif
"""
v=once(v,anchor,lookup+anchor)
v=once(v,'<h3 style="margin:0 0 9px;color:#184966">Pending GRN Items — Select for This Bill</h3>',r"""<h3 style="margin:0 0 9px;color:#184966">Pending GRN Items — Select for This Bill</h3>
         <div style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-bottom:10px">
           <label style="flex:1;min-width:240px">Filter Pending Items (no reload)
             <input id="am-grn-match-filter" type="search" maxlength="100" value="{{ $grnSearch }}" placeholder="Part, description, vehicle, Job Card, GRN, challan">
           </label>
           <button class="btn" type="button" id="am-grn-match-clear">Clear Filter</button>
           <span id="am-grn-match-count" role="status" class="muted"></span>
         </div>
         <p class="muted">Tick only the items on this supplier invoice. Selected items remain visible while filtering. Unticked items will not be posted.</p>""")
v=once(v,'<tr data-bill-row>',r"""<tr data-bill-row data-grn-search="{{ implode(' ',[$l->part_name,$l->part_code,$l->item_description??'',$l->vehicle_reg_no??'',$l->job_no??'',$l->grn_no,$l->challan_no,$l->po_no??'']) }}">""")
v=once(v,'[selected]" value="1" checked','[selected]" value="1" @checked(old(\'lines.\'.$l->id.\'.selected\')===\'1\')')
v=once(v,'{{ $l->part_code }}</small></td>','{{ $l->part_code }}</small>@if($l->item_description)<div class="muted">{{ $l->item_description }}</div>@endif</td>')
v=once(v,'   function calculate(){',r"""   var filter=document.getElementById('am-grn-match-filter');
   var count=document.getElementById('am-grn-match-count');
   var rows=Array.from(form.querySelectorAll('[data-bill-row]'));
   function normalize(s){return String(s||'').toLowerCase().trim();}
   function compact(s){return normalize(s).replace(/[^a-z0-9]/g,'');}
   function syncRows(){
     var term=normalize(filter.value),flat=compact(term),visible=0,selected=0;
     rows.forEach(function(row){
       var check=row.querySelector('input[type=checkbox]');
       var hit=!term||normalize(row.dataset.grnSearch).includes(term)||(flat&&compact(row.dataset.grnSearch).includes(flat));
       if(check.checked)selected++;
       row.hidden=!(hit||check.checked);
       if(!row.hidden)visible++;
       row.querySelectorAll('input[type=number]').forEach(function(input){input.disabled=!check.checked;});
     });
     count.textContent=visible+' of '+rows.length+' items visible · '+selected+' selected';
   }
   filter.addEventListener('input',syncRows);
   document.getElementById('am-grn-match-clear').addEventListener('click',function(){filter.value='';syncRows();filter.focus();});
   form.addEventListener('change',syncRows);
   form.addEventListener('submit',function(e){
     var selected=rows.filter(function(row){return row.querySelector('input[type=checkbox]').checked;}).length;
     if(selected<1||selected>100){e.preventDefault();alert('Select 1–100 pending GRN items for this supplier invoice.');}
   });
   syncRows();
   function calculate(){""")
v=once(v,'form.addEventListener(\'input\',calculate);',"form.addEventListener('input',calculate);")
# Explicit default selection is deliberately off; stock posting code is untouched.
new={C:c,V:v}
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(p,s):
 dest=root/p
 with tempfile.NamedTemporaryFile(mode='w',dir=dest.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,dest.stat().st_mode & 0o777);os.replace(tmp,dest)
with tempfile.TemporaryDirectory() as td:
 d=Path(td)
 for i,(p,s) in enumerate(new.items()):
  f=d/(str(i)+'.php');f.write_text(s)
  if p==V:
   compiled=d/'compiled.php'
   run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)]);f=compiled
  run(['php','-l',str(f)])
 backup=Path(tempfile.mkdtemp(prefix='grn-match-search-',dir=root/'storage/app'))
 for p,s in old.items():
  if (root/p).read_text()!=s:raise RuntimeError('STOP concurrent edit')
  f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,f)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','view:clear'])
  out=run(['php',str(Path(__file__).resolve().parent/'verify.php')]);print(out,flush=True)
  if 'GRN_MATCH_SEARCH_RENDER_PASS' not in out:raise RuntimeError('STOP missing verification')
 except Exception:
  for p,s in old.items():put(p,s)
  run(['php','artisan','view:clear']);print('GRN_MATCH_SEARCH_ROLLBACK',flush=True);raise
 print('GRN_MATCH_SEARCH_STAGING_PASS; NO_DB_WRITES',flush=True)

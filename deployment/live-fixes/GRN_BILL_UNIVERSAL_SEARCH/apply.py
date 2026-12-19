#!/usr/bin/env python3
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
C='app/Http/Controllers/Web/AdminProcurementGrnController.php';V='resources/views/procurement/match-bill.blade.php'
old={p:(root/p).read_text() for p in [C,V]}
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP anchor '+a[:90])
 return s.replace(a,b,1)
c=old[C]
a=c.index('    private function pendingRows(');b=c.index('    private function price(',a)
block=c[a:b]
block=once(block,"$all['pending']=$this->pendingRows($vendorId);",r"""$all['pending']=$this->pendingRows($vendorId);
        $search=trim(mb_substr((string)$request->query('q',''),0,150));
        $all['grnSearch']=$search;
        $all['grnMatches']=collect();
        if($search!==''){
            $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],$search).'%';
            $vehicle=preg_replace('/[^A-Za-z0-9]/','',$search);
            $query=DB::table('am260_grn_lines as l')
              ->join('am260_grns as g','g.id','=','l.grn_id')
              ->join('workshop_vendors as v','v.id','=','g.vendor_id')
              ->join('parts_master as p','p.id','=','l.part_master_id')
              ->leftJoin('job_cards as jc','jc.id','=','l.job_card_id')
              ->where(function($q)use($pattern,$vehicle){
                  foreach(['g.grn_no','g.challan_no','v.vendor_name','p.part_name','p.part_code','l.item_description','jc.job_no','jc.vehicle_reg_no'] as $column)
                      $q->orWhereRaw("LOWER(COALESCE($column,'')) LIKE LOWER(?) ESCAPE '!'",[$pattern]);
                  if($vehicle!=='')$q->orWhereRaw("REPLACE(REPLACE(UPPER(COALESCE(jc.vehicle_reg_no,'')),' ',''),'-','') LIKE ?",['%'.strtoupper($vehicle).'%']);
              });
            if($vendorId)$query->where('g.vendor_id',$vendorId);
            $all['grnMatches']=$query->orderByDesc('g.receipt_date')->orderByDesc('g.id')->orderBy('l.id')->limit(201)
              ->get(['l.id','l.qty_received','l.qty_billed','l.item_description','g.id as grn_id','g.grn_no','g.challan_no','g.receipt_date','g.vendor_id','g.status','v.vendor_name','p.part_name','p.part_code','jc.job_no','jc.vehicle_reg_no']);
        }""")
c=c[:a]+block+c[b:]
v=old[V]
v=once(v,'<div class="grid" style="grid-template-columns:minmax(250px,490px) auto">','<div class="grid" style="grid-template-columns:minmax(220px,1fr) minmax(260px,1.5fr) auto">')
v=once(v,'<select name="vendor_id" required>','<select name="vendor_id">')
v=once(v,'<div style="display:flex;align-items:end"><button class="btn" type="submit">Show Pending Challans</button></div>',r'''<label>Search GRN / Vehicle / Job Card / Item
           <input type="search" name="q" value="{{ $grnSearch }}" maxlength="150" placeholder="Vehicle No., JC, Part, GRN, Challan, Vendor">
         </label>
         <div style="display:flex;align-items:end;gap:6px"><button class="btn" type="submit">Search / Show Pending</button><a class="btn" href="{{ route('erp.procurement.bill.create') }}">Clear</a></div>''')
v=once(v,'   @if($selectedVendor)',r'''   @if($grnSearch!=='')
   <section class="panel">
     <h3>GRN Search Results — {{ $grnSearch }}</h3>
     <p class="muted">Includes previously billed receipts for reference. Open GRN to inspect, or select its vendor to match pending quantities only.</p>
     @if($grnMatches->count()>200)<p class="muted">Showing first 200 matching lines. Refine your search for more precise results.</p>@endif
     <div class="wrap"><table><thead><tr><th>Receipt Date / GRN</th><th>Vendor / Challan</th><th>Vehicle / Job Card</th><th>Part / Description</th><th>Received</th><th>Pending Bill</th><th>Status / Action</th></tr></thead><tbody>
       @forelse($grnMatches->take(200) as $m)
       @php $left=max(0,round((float)$m->qty_received-(float)$m->qty_billed,3)); @endphp
       <tr><td>{{ $m->receipt_date }}<br><a href="{{ route('erp.procurement.grn.show',['grn'=>$m->grn_id]) }}">{{ $m->grn_no }}</a></td>
       <td>{{ $m->vendor_name }}<br>{{ $m->challan_no }}</td><td>{{ $m->vehicle_reg_no?:'STOCK' }}<br>{{ $m->job_no }}</td>
       <td>{{ $m->part_name }}<br>{{ $m->part_code }}<br>{{ $m->item_description }}</td>
       <td>{{ number_format((float)$m->qty_received,3) }}</td><td>{{ number_format($left,3) }}</td>
       <td>{{ $m->status }} · {{ $left>0.0005?'Bill pending':'Fully matched' }}
       @if($left>0.0005 && $m->status==='RECEIVED')<br><a class="btn" href="{{ route('erp.procurement.bill.create',['vendor_id'=>$m->vendor_id,'q'=>$grnSearch]) }}">Match Vendor Bill</a>@endif</td></tr>
       @empty<tr><td colspan="7">No GRN items match this search.</td></tr>@endforelse
     </tbody></table></div>
   </section>
   @endif
   @if($selectedVendor)''')
# On a search-linked vendor selection, do not default-select unrelated items.
v=once(v,'value="1" checked style="width:18px;height:18px"','value="1" @checked($grnSearch===\'\' || $grnMatches->contains(\'id\',$l->id)) style="width:18px;height:18px"')
v=once(v,'{{ $l->part_code }}</small></td>','{{ $l->part_code }}</small>@if(!empty($l->item_description))<small style="display:block">{{ $l->item_description }}</small>@endif</td>')
v=once(v,'Pehle Vendor select kijiye. Us Vendor ke unbilled challans automatically load honge.','Search by Vehicle, Job Card or Part, or select a Vendor to load unbilled challans.')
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
 backup=Path(tempfile.mkdtemp(prefix='grn-bill-search-',dir=root/'storage/app'))
 for p,s in old.items():
  if (root/p).read_text()!=s:raise RuntimeError('STOP concurrent edit')
  f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,f)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','view:clear'])
  out=run(['php',str(Path(__file__).resolve().parent/'verify.php')]);print(out,flush=True)
  if 'GRN_BILL_SEARCH_RENDER_PASS' not in out:raise RuntimeError('STOP missing verification')
 except Exception:
  for p,s in old.items():put(p,s)
  run(['php','artisan','view:clear']);print('GRN_BILL_SEARCH_ROLLBACK',flush=True);raise
 print('GRN_BILL_SEARCH_STAGING_PASS; NO_DB_WRITES',flush=True)

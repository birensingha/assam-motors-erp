#!/usr/bin/env python3
"""Unified purchase register with full filtered totals and existing bill identity."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
ctl=root/'app/Http/Controllers/Web/AdminPurchasePageController.php'
svc=root/'app/Services/PurchaseService.php'
view=root/'resources/views/purchases/index.blade.php'
old={p:p.read_bytes() for p in (ctl,svc,view)}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
marker='AM_UNIFIED_PURCHASE_REGISTER_V1'
if all(marker in s for s in src.values()):
 print('PURCHASE_REGISTER_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in src.values())
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]
 return s.replace(a,b,1)
c=once(src[ctl],"""        $filters = [
            'type' => (string)$request->query('type',''),
            'q' => (string)$request->query('q',''),
            'limit' => 250,
        ];
        return view('purchases.index', [
            'rows' => $this->am253Rows($service->historyBills($filters), $filters),
            'filters' => $filters,
        ]);""",r"""        // AM_UNIFIED_PURCHASE_REGISTER_V1: read-only filters and full-result totals.
        $data=$request->validate([
            'q'=>['nullable','string','max:120'],
            'type'=>['nullable','in:PART,OSL,all,part,osl,'],
            'document'=>['nullable','in:all,purchase,return'],
            'from'=>['nullable','date_format:Y-m-d'],
            'to'=>['nullable','date_format:Y-m-d'],
            'page'=>['nullable','integer','min:1'],
        ]);
        $type=strtoupper((string)($data['type']??''));
        $filters=[
            'type'=>in_array($type,['PART','OSL'],true)?$type:'',
            'q'=>trim((string)($data['q']??'')),
            'document'=>$data['document']??'all',
            'from'=>$data['from']??'','to'=>$data['to']??'',
            'register_all'=>true,
        ];
        if($filters['from']!=='' && $filters['to']!=='' && $filters['from']>$filters['to'])
            throw \Illuminate\Validation\ValidationException::withMessages(['from'=>'From date must be before or equal to To date.']);
        $bills=$filters['document']==='return'?[]:$service->historyBills($filters);
        $all=$this->am253Rows($bills,$filters);
        $gross=0;$returns=0;
        foreach($all as $r){
            if(!empty($r['return_id'])){
                if(($r['return_status']??'')==='POSTED')$returns+=abs((float)$r['total_amount']);
            }else $gross+=(float)$r['total_amount'];
        }
        $page=(int)($data['page']??1);$perPage=50;
        $rows=new \Illuminate\Pagination\LengthAwarePaginator(
            array_slice($all,($page-1)*$perPage,$perPage),count($all),$perPage,$page,
            ['path'=>$request->url(),'query'=>$request->query()]);
        return view('purchases.index', [
            'rows'=>$rows,'filters'=>$filters,
            'summary'=>['document_count'=>count($all),'gross_total'=>round($gross,2),
                'return_total'=>round($returns,2),'net_total'=>round($gross-$returns,2)],
        ]);""")
c=once(c,"        $returns=DB::table('am_purchase_returns');",r"""        $returns=DB::table('am_purchase_returns');
        if(in_array($filters['type']??'',['PART','OSL'],true))$returns->where('purchase_type',$filters['type']);
        if(!empty($filters['from']))$returns->whereDate('return_date','>=',$filters['from']);
        if(!empty($filters['to']))$returns->whereDate('return_date','<=',$filters['to']);""")
c=once(c,"                  ->orWhere('reason','like',$like);",r"""                  ->orWhere('reason','like',$like)
                  ->orWhereExists(function($items)use($like){
                    $items->selectRaw('1')->from('am_purchase_return_lines as rl')
                      ->leftJoin('job_cards as rjc','rjc.id','=','rl.job_card_id')
                      ->leftJoin('workshop_purchases as rp','rp.id','=','rl.purchase_id')
                      ->leftJoin('parts_master as rpm','rpm.id','=','rp.part_master_id')
                      ->leftJoin('workshop_osl_master as rom','rom.id','=','rp.osl_master_id')
                      ->whereColumn('rl.return_id','am_purchase_returns.id')
                      ->where(function($q)use($like){
                        $q->where('rl.item_description','like',$like)
                          ->orWhere('rjc.job_no','like',$like)->orWhere('rjc.vehicle_reg_no','like',$like)
                          ->orWhere('rjc.customer_name','like',$like)
                          ->orWhere('rp.purchase_no','like',$like)->orWhere('rp.supplier_invoice','like',$like)
                          ->orWhere('rpm.part_code','like',$like)->orWhere('rpm.part_name','like',$like)
                          ->orWhere('rom.osl_code','like',$like)->orWhere('rom.osl_name','like',$like);
                      });
                  });""")
c=once(c,"        foreach($returns->orderByDesc('id')->limit(250)->get() as $r){",r"""        if(($filters['document']??'all')!=='purchase'){
        $returns->orderByDesc('id');
        if(empty($filters['register_all']))$returns->limit(250);
        foreach($returns->cursor() as $r){""")
c=once(c,"        usort($bills,static function($a,$b){","        }\n        usort($bills,static function($a,$b){")
c=once(c,"        return array_slice($bills,0,250);","        return !empty($filters['register_all'])?$bills:array_slice($bills,0,250);")
s=src[svc]
start=s.index("    public function historyBills(array $filters = []): array")
a=s[:start];b=s[start:]
b=once(b,"        // PURCHASE_REGISTER_ONE_BILL_20261023: select whole bills before limiting.",r"""        // AM_UNIFIED_PURCHASE_REGISTER_V1: date filters select whole bills.
        if(!empty($filters['from']))$query->whereDate('p.purchase_date','>=',$filters['from']);
        if(!empty($filters['to']))$query->whereDate('p.purchase_date','<=',$filters['to']);
        // PURCHASE_REGISTER_ONE_BILL_20261023: select whole bills before limiting.""")
b=once(b,"""        $matches = $query->select([DB::raw($keySql.' AS register_bill_key'), DB::raw('MAX(p.id) AS latest_id')])
            ->groupByRaw($keySql)->orderByDesc('latest_id')->limit($limit)->get();""",r"""        $query->select([DB::raw($keySql.' AS register_bill_key'), DB::raw('MAX(p.id) AS latest_id')])
            ->groupByRaw($keySql)->orderByDesc('latest_id');
        if(empty($filters['register_all']))$query->limit($limit);
        $matches=$query->get();""")
b=once(b,"""        $allLines = $this->detailQuery()
            ->whereRaw("COALESCE(p.record_status,'ACTIVE') <> 'DELETED'")
            ->whereIn(DB::raw($keySql), $keys)
            ->orderBy('p.purchase_line_no')->orderBy('p.id')->get();""",r"""        $result = [];
        // Bound each IN query; keep full bills, including nonmatching item lines.
        foreach(array_chunk($keys,250) as $keys){
        $allLines = $this->detailQuery()
            ->whereRaw("COALESCE(p.record_status,'ACTIVE') <> 'DELETED'")
            ->whereIn(DB::raw($keySql), $keys)
            ->orderBy('p.purchase_line_no')->orderBy('p.id')->get();""")
b=once(b,"        $result = [];\n        foreach ($keys as $key) {","        foreach ($keys as $key) {")
b=once(b,"            $result[] = $row;\n        }\n        return $result;","            $result[] = $row;\n        }\n        }\n        return $result;")
s=a+b
v=once(src[view],'<form method="get" class="filterbar card compact p18-filter">\n    <input name="q" value="{{ $filters[\'q\'] }}" placeholder="Search purchase / invoice / vendor / JC / vehicle / item">\n    \n    <button class="btn">Search</button><a class="btn ghost" href="{{ route(\'erp.purchases.index\') }}">Reset</a>\n</form>',r"""{{-- AM_UNIFIED_PURCHASE_REGISTER_V1 --}}
<style>
.p18-purchase-register .am-purchase-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:10px 0 15px}
.p18-purchase-register .am-purchase-stat{padding:13px 15px;background:white;border:1px solid #dce8f2;border-radius:11px}
.p18-purchase-register .am-purchase-stat small{display:block;font-size:11px;color:#657e95;font-weight:700;margin-bottom:6px}
.p18-purchase-register .am-purchase-stat strong{font-size:19px;color:#123b65;font-variant-numeric:tabular-nums}
.p18-purchase-register .am-purchase-stat .negative{color:#a92c38}
.p18-purchase-register .p18-filter{align-items:end!important;gap:8px!important;padding:10px!important}
.p18-purchase-register .p18-filter label{display:flex;flex-direction:column;gap:4px;flex:1 1 125px;font-size:11px;font-weight:700;color:#415f7e;min-width:0}
.p18-purchase-register .p18-filter label.am-purchase-search{flex:2 1 240px}
.p18-purchase-register .p18-filter input,.p18-purchase-register .p18-filter select,.p18-purchase-register .p18-filter .btn{width:100%;min-height:36px!important;height:36px!important;padding:6px 9px!important;font-size:12px!important;box-sizing:border-box}
.p18-purchase-register .p18-filter .btn{width:auto!important;display:inline-flex;align-items:center;justify-content:center}
.p18-purchase-register .p18-hero{border-radius:12px!important;padding:14px 18px!important;box-shadow:none!important}
.p18-purchase-register .p18-heading h1{font-size:24px!important}
.p18-purchase-register .p18-register-table{border-radius:12px!important;box-shadow:none!important}
.p18-purchase-register .p18-register-table thead th{padding:10px 9px;font-size:11px;position:sticky;top:0;z-index:1}
.p18-purchase-register .p18-register-table tbody td{padding:10px 9px;font-size:12px}
@media(max-width:830px){.p18-purchase-register .am-purchase-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
<div class="am-purchase-stats">
 <div class="am-purchase-stat"><small>Total Documents</small><strong>{{ number_format($summary['document_count']) }}</strong></div>
 <div class="am-purchase-stat"><small>Gross Purchase</small><strong>₹{{ number_format($summary['gross_total'],2) }}</strong></div>
 <div class="am-purchase-stat"><small>Purchase Returns (Less)</small><strong class="negative">−₹{{ number_format($summary['return_total'],2) }}</strong></div>
 <div class="am-purchase-stat"><small>Net Purchase</small><strong>₹{{ number_format($summary['net_total'],2) }}</strong></div>
</div>
<form method="get" action="{{ route('erp.purchases.index') }}" class="filterbar card compact p18-filter">
 <label class="am-purchase-search">Search bill / vendor / JC / vehicle / item
  <input type="search" name="q" maxlength="120" value="{{ $filters['q'] }}" placeholder="Purchase / invoice / vendor / item">
 </label>
 <label>Purchase Type
  <select name="type">
   <option value="" @selected($filters['type']==='')>All Parts &amp; OSL</option>
   <option value="PART" @selected($filters['type']==='PART')>Parts Purchase</option>
   <option value="OSL" @selected($filters['type']==='OSL')>OSL Purchase</option>
  </select>
 </label>
 <label>Document Type
  <select name="document">
   <option value="all" @selected($filters['document']==='all')>Purchases &amp; Returns</option>
   <option value="purchase" @selected($filters['document']==='purchase')>Purchase Bills</option>
   <option value="return" @selected($filters['document']==='return')>Purchase Returns</option>
  </select>
 </label>
 <label>From<input type="date" name="from" value="{{ $filters['from'] }}"></label>
 <label>To<input type="date" name="to" value="{{ $filters['to'] }}"></label>
 <button type="submit" class="btn">Filter</button><a class="btn ghost" href="{{ route('erp.purchases.index') }}">Reset</a>
</form>""")
v=once(v,'<td>{{ $r[\'purchase_date\'] }}</td>',"<td>{{ $r['purchase_date'] ? date('d M Y',strtotime($r['purchase_date'])) : '—' }}</td>")
v=once(v,'<span class="badge" style="background:#fff0df;color:#934f17">PURCHASE RETURN</span>','<span class="badge" style="background:#fff0df;color:#934f17">{{ strtoupper((string)$r[\'purchase_type\'])===\'OSL\'?\'OSL RETURN\':\'PARTS RETURN\' }}</span>')
v=once(v,'{{ $r[\'purchase_type\'] }}</span><br>',"{{ strtoupper((string)$r['purchase_type'])==='PART'?'PARTS':$r['purchase_type'] }}</span><br>")
v=once(v,'</table>\n</div>\n</div>\n<!-- PURCHASE_REGISTER_ONE_BILL_20261023 -->',"""</table>
</div>
<div style="margin:12px 0">{{ $rows->links() }}</div>
<p style="font-size:11px;color:#607a93">Totals cover all matching documents, not just this page. Posted returns reduce purchase value; void returns contribute zero. Bill amounts are saved supplier amounts, not customer billing rates. One bill per row.</p>
</div>
<!-- PURCHASE_REGISTER_ONE_BILL_20261023 -->""")
candidate={ctl:c,svc:s,view:v}
with tempfile.TemporaryDirectory() as d:
 for p,data in candidate.items():
  t=Path(d)/p.name;t.write_bytes(data.encode('utf8','surrogateescape'))
  if p==view:
   compiled=Path(d)/'compiled.php'
   script=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',script,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('PURCHASE_REGISTER_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists()
backup.mkdir(parents=True)
for p in old:shutil.copy2(p,backup/p.name)
def write(p,b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,data in candidate.items():write(p,data.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 for p,data in candidate.items():assert p.read_bytes()==data.encode('utf8','surrogateescape')
except BaseException:
 for p,b in old.items():write(p,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 raise
print('PURCHASE_REGISTER_INSTALLED_NO_DATA_WRITES')

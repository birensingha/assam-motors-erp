#!/usr/bin/env python3
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve();here=Path(__file__).resolve().parent
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
C='app/Http/Controllers/Web/AdminCustomerChargeTransferController.php';V='resources/views/job-cards/customer-charge-transfer.blade.php'
old={p:(root/p).read_text() for p in [C,V]}
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP anchor '+a[:120])
 return s.replace(a,b,1)
c=old[C]
c=once(c,'    public function show(Request $r,int $job): View {',r"""    private function kind(object $line): string {
        return strtoupper(trim((string)($line->mechanic_name??'')))==='OSL' || str_starts_with(strtoupper((string)($line->rot_code??'')),'OSL-')?'OSL':'LABOUR';
    }
    private function items(int $job): \Illuminate\Support\Collection {
        $parts=DB::table('job_card_parts')->where('job_card_id',$job)->where('qty','>',0)->where('total','>',0)->orderBy('id')->get();
        $labour=DB::table('job_card_labour')->where('job_card_id',$job)->where('billing_included',1)->where('total','>',0)->orderBy('id')->get();
        $items=collect();
        foreach($parts as $l)$items->push((object)(['key'=>'PART:'.$l->id,'kind'=>'PART','id'=>$l->id,'code'=>$l->part_code,'description'=>$l->part_name,'qty'=>$l->qty,'status'=>$l->issue_status]+$this->quote($l)));
        foreach($labour as $l)$items->push((object)(['key'=>$this->kind($l).':'.$l->id,'kind'=>$this->kind($l),'id'=>$l->id,'code'=>$l->rot_code,'description'=>$l->description,'qty'=>1,'status'=>$l->execution_status]+$this->quote($l)));
        return $items;
    }
    public function show(Request $r,int $job): View {""")
c=once(c,"        $labour=DB::table('job_card_labour')->where('job_card_id',$job)->where('billing_included',1)->where('total','>',0)->orderBy('id')->get();\n        $quotes=$labour->mapWithKeys(fn($l)=>[$l->id=>$this->quote($l)]);","        $items=$this->items($job);")
c=once(c,"compact('card','original','labour','quotes','customers','drafts')","compact('card','original','items','customers','drafts')")
c=once(c,"'labour_id'=>['required','integer','min:1']","'line_key'=>['required','string','regex:/^(PART|LABOUR|OSL):[1-9][0-9]{0,9}$/D']")
c=once(c,"$this->fail('labour_id','Cancelled job cannot be transferred.');","$this->fail('line_key','Cancelled job cannot be transferred.');")
a=c.index("            $line=DB::table('job_card_labour')",c.index('public function store'));b=c.index('            $q=$this->quote($line);',a)
c=c[:a]+r"""            [$kind,$sourceId]=explode(':',$d['line_key'],2);
            $part=$kind==='PART';
            $line=DB::table($part?'job_card_parts':'job_card_labour')->where('id',(int)$sourceId)->where('job_card_id',$job)->lockForUpdate()->first();
            if(!$line||(float)$line->total<=0||($part?(int)$line->qty<=0:(!(int)$line->billing_included||$this->kind($line)!==$kind)))
                $this->fail('line_key','Choose an eligible billing line from this Job Card.');
            $sourceColumn=$part?'part_id':'labour_id';
            if(DB::table('customer_charge_transfer_drafts')->where('job_card_id',$job)->where($sourceColumn,$line->id)->where('status','DRAFT')->exists())
                $this->fail('line_key','A draft for this item already exists. Cancel it before creating another.');
"""+c[b:]
c=once(c,"'job_card_id'=>$job,'labour_id'=>$line->id,","'job_card_id'=>$job,'source_kind'=>$kind,'part_id'=>$part?$line->id:null,'labour_id'=>$part?null:$line->id,")
c=once(c,"'description'=>$line->description,\n                'rot_code'=>$line->rot_code,","'description'=>$part?$line->part_name:$line->description,\n                'rot_code'=>$part?null:$line->rot_code,'part_code'=>$part?$line->part_code:null,")
v=old[V]
v=once(v,"current labour taxable value","current item taxable value")
a=v.index('<div><label>Labour / ROT Line</label>');b=v.index('<div><label>Proposed Transfer',a)
v=v[:a]+r'''<div><label>Billing Item — Parts / Labour / OSL</label><input type="search" id="ct-item-find" placeholder="Search item name / code" autocomplete="off"><select name="line_key" id="ct-line" required style="margin-top:5px"><option value="">Select item</option>@foreach(['PART'=>'PARTS','LABOUR'=>'LABOUR / ROT','OSL'=>'OUTSIDE LABOUR'] as $kind=>$label)<optgroup label="{{ $label }}">@foreach($items->where('kind',$kind) as $item)<option value="{{ $item->key }}" data-taxable="{{ $item->taxable }}" data-gst="{{ $item->gst }}" data-gross="{{ $item->gross }}" @selected(old('line_key')===$item->key)>{{ $item->code }} · {{ $item->description }} · Qty {{ $item->qty }} · ₹{{ number_format($item->gross,2) }}</option>@endforeach</optgroup>@endforeach</select><small>Full line amount; includes all quantities on the selected line.</small></div>
'''+v[b:]
v=once(v,"@disabled(!$original || $labour->isEmpty())","@disabled(!$original || $items->isEmpty())")
v=once(v,"<th>Labour</th>","<th>Category / Item</th>")
v=once(v,"<td>{{ $d->description }}<br><small>{{ $d->reason }}</small></td>","<td><strong>{{ $d->source_kind??'LABOUR / OSL' }}</strong><br>{{ $d->part_code??$d->rot_code }} · {{ $d->description }}<br><small>{{ $d->reason }}</small></td>")
v=once(v,"l.addEventListener('change',calc);","document.getElementById('ct-item-find').addEventListener('input',e=>{const q=e.target.value.toLowerCase().trim();Array.from(l.options).forEach(o=>{o.hidden=!!o.value&&!o.selected&&!o.textContent.toLowerCase().includes(q);});});l.addEventListener('change',calc);")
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
 backup=Path(tempfile.mkdtemp(prefix='customer-transfer-all-items-',dir=root/'storage/app'))
 for p,s in old.items():
  if (root/p).read_text()!=s:raise RuntimeError('STOP concurrent edit')
  f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,f)
 print(run(['php',str(here/'schema.php')]),flush=True)
 try:
  for p,s in new.items():put(p,s)
  run(['php','artisan','view:clear'])
  out=run(['php',str(here/'verify.php')]);print(out,flush=True)
  if 'CUSTOMER_TRANSFER_ALL_ITEMS_TEST_PASS' not in out:raise RuntimeError('STOP missing verification')
 except Exception:
  for p,s in old.items():put(p,s)
  run(['php','artisan','view:clear']);print('CUSTOMER_TRANSFER_ALL_ITEMS_ROLLBACK; COMPATIBLE_SCHEMA_RETAINED',flush=True);raise
 print('CUSTOMER_TRANSFER_ALL_ITEMS_STAGING_PASS; FINANCIAL_POSTING_LOCKED',flush=True)

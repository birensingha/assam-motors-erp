#!/usr/bin/env python3
"""Vehicle-only OSL supplier cost reference, not a sale or stock movement.
No artificial JC, no new customer, and no invoice auto-posting."""
from pathlib import Path
import os,sys,re,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
paths=['app/Services/PurchaseService.php','app/Http/Controllers/Web/AdminPurchasePageController.php','app/Http/Controllers/Web/AdminOslPurchaseBatchController.php','resources/views/purchases/osl-create.blade.php','public/js/am232-osl-purchase.js','resources/views/purchases/osl-batch-edit.blade.php','resources/views/purchases/show.blade.php','resources/views/purchases/print.blade.php']
old={p:(root/p).read_bytes() for p in paths}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
marker='AM_OSL_DIRECT_VEHICLE_V1'
verify=Path(__file__).with_name('verify.php')
if all(marker in s for s in src.values()):
 print('OSL_DIRECT_VEHICLE_ALREADY_INSTALLED')
 if mode=='apply':subprocess.run(['php',str(verify),'verify'],cwd=root,check=True)
 sys.exit(0)
assert not any(marker in s for s in src.values()),'Partial installation'
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:130]+' count='+str(s.count(a))
 return s.replace(a,b,1)
service,create,edit,cv,js,ev,show,pr=paths
s=src[service]
s=once(s,'    public function saveOsl(array $data, string $actor): array\n',r"""    // AM_OSL_DIRECT_VEHICLE_V1: a vehicle reference is not a Job Card or invoice.
    public static function directVehicleNumber(mixed $value): ?string
    {
        $raw=trim((string)$value);
        if($raw==='')return null;
        $number=strtoupper(preg_replace('/[\s-]+/','',$raw));
        if(!preg_match('/^[A-Z0-9]{5,20}$/D',$number)||!preg_match('/[A-Z]/',$number)||!preg_match('/[0-9]/',$number))
            throw ValidationException::withMessages(['direct_vehicle_reg_no'=>'Enter a valid vehicle registration number (letters and digits).']);
        return $number;
    }

    public function saveOsl(array $data, string $actor): array
""")
s=once(s,"        if ($jobId <= 0) throw ValidationException::withMessages(['job_card_id' => 'Select Job Card for OSL purchase.']);",r"""        $directVehicle=self::directVehicleNumber($data['direct_vehicle_reg_no']??null);
        if ($directVehicle!==null && ($jobId>0 || (int)($data['labour_line_id']??0)>0))
            throw ValidationException::withMessages(['job_card_id'=>'Choose either an existing JC OSL line or a direct vehicle number, not both.']);
        if ($jobId <= 0 && $directVehicle===null) throw ValidationException::withMessages(['job_card_id'=>'Select a Job Card or enter the vehicle registration number.']);""")
s=once(s,"        return DB::transaction(function () use ($data, $jobId, $vendorId, $actor) {\n            $job = DB::table('job_cards')->where('id', $jobId)->lockForUpdate()->first();\n            if (!$job) throw ValidationException::withMessages(['job_card_id' => 'Linked Job Card not found.']);\n            $jobStatus = strtolower(trim((string)($job->status ?? 'open')));",r"""        return DB::transaction(function () use ($data, $jobId, $vendorId, $actor, $directVehicle) {
            $job = $directVehicle===null ? DB::table('job_cards')->where('id', $jobId)->lockForUpdate()->first() : null;
            if (!$job && $directVehicle===null) throw ValidationException::withMessages(['job_card_id' => 'Linked Job Card not found.']);
            $jobStatus = $directVehicle!==null ? 'direct_vehicle' : strtolower(trim((string)($job->status ?? 'open')));""")
s=once(s,"            $billingLocked = in_array($jobStatus, ['closed','invoiced'], true);",r"""            if($directVehicle!==null){
                if($saleRate<=0||$saleGst<0||$saleGst>100)
                    throw ValidationException::withMessages(['customer_rate'=>'Enter a valid customer rate and GST for direct vehicle OSL.']);
                $billingLocked=false;$created=false;$lineId=0;
                $customerAmount=round($qty*$saleRate,2);$billingStatus='DIRECT_PENDING';
            }else{
            $billingLocked = in_array($jobStatus, ['closed','invoiced'], true);""")
s=once(s,"            $money = \\App\\Services\\OslPurchaseTax::quote($qty, $cost, $discount, $gst, $gstMode);","            }\n            $money = \\App\\Services\\OslPurchaseTax::quote($qty, $cost, $discount, $gst, $gstMode);")
s=once(s,"'job_card_id' => $jobId, 'labour_line_id' => $lineId ?: null, 'osl_master_id' => $oslMasterId ?: null,","'job_card_id' => $jobId ?: null, 'labour_line_id' => $lineId ?: null, 'osl_master_id' => $oslMasterId ?: null,")
s=once(s,"$purchase->forceFill(['gst_mode'=>$gstMode])->save();","$purchase->forceFill(['gst_mode'=>$gstMode,'direct_vehicle_reg_no'=>$directVehicle])->save();")
s=once(s,"'job_no' => $job->job_no, 'job_status' => $jobStatus,","'job_no' => $job?->job_no, 'job_status' => $jobStatus, 'direct_vehicle_reg_no'=>$directVehicle,")
assert s.count("'jc.vehicle_reg_no', 'jc.vehicle_make'")==2 and s.count("'jc.vehicle_reg_no','jc.vehicle_make'")==1
s=s.replace("'jc.vehicle_reg_no', 'jc.vehicle_make'","DB::raw('COALESCE(jc.vehicle_reg_no,p.direct_vehicle_reg_no) as vehicle_reg_no'), 'jc.vehicle_make'").replace("'jc.vehicle_reg_no','jc.vehicle_make'","DB::raw('COALESCE(jc.vehicle_reg_no,p.direct_vehicle_reg_no) as vehicle_reg_no'),'jc.vehicle_make'")
assert s.count("->orWhere('jc.vehicle_reg_no', 'like', $like)")==2
s=s.replace("->orWhere('jc.vehicle_reg_no', 'like', $like)","->orWhere('jc.vehicle_reg_no', 'like', $like)->orWhere('p.direct_vehicle_reg_no','like',$like)")
src[service]=s
s=src[create]
s=once(s,"            return (int)($line['job_card_id'] ?? 0) > 0","            // AM_OSL_DIRECT_VEHICLE_V1\n            return trim((string)($line['direct_vehicle_reg_no']??''))!=='' || (int)($line['job_card_id'] ?? 0) > 0")
s=once(s,"            'lines.*.job_card_id' => ['required','integer','min:1'],","            'lines.*.job_card_id' => ['nullable','integer','min:1'],\n            'lines.*.direct_vehicle_reg_no'=>['nullable','string','max:40'],")
src[create]=s
s=src[edit]
s=once(s,"use App\\Services\\OslPurchaseTax;","use App\\Services\\OslPurchaseTax;\nuse App\\Services\\PurchaseService;")
s=once(s,"        if(!$jobIds)throw ValidationException::withMessages(['purchase'=>'OSL Purchase is not linked to a Job Card. Editing blocked.']);",r"""        // AM_OSL_DIRECT_VEHICLE_V1: only unsold vehicle-only cost rows can be edited/voided.
        foreach($lines as $line){
            if((int)$line->job_card_id<=0 && (empty($line->direct_vehicle_reg_no)||(int)$line->labour_line_id>0||$line->customer_billing_status!=='DIRECT_PENDING'))
                throw ValidationException::withMessages(['purchase'=>'Unlinked or billed OSL line is protected.']);
        }""")
s=once(s,"            $jid=(int)$line->job_card_id;\n            if(!array_key_exists",r"""            $jid=(int)$line->job_card_id;
            if($jid<=0 && !empty($line->direct_vehicle_reg_no) && (int)$line->labour_line_id===0 && $line->customer_billing_status==='DIRECT_PENDING')continue;
            if(!array_key_exists""")
s=once(s,"          'lines.*.job_card_id'=>['required','integer','min:1'],\n          'lines.*.labour_line_id'=>['required','integer','min:1'],",r"""          'lines.*.job_card_id'=>['nullable','integer','min:1'],
          'lines.*.labour_line_id'=>['nullable','integer','min:1'],
          'lines.*.direct_vehicle_reg_no'=>['nullable','string','max:40'],
          'lines.*.customer_rate'=>['nullable','numeric','min:0','lte:10000000'],
          'lines.*.customer_gst_percent'=>['nullable','numeric','between:0,100'],""")
s=once(s,"            $jid=(int)$line['job_card_id'];$labourId=(int)$line['labour_line_id'];",r"""            $jid=(int)($line['job_card_id']??0);$labourId=(int)($line['labour_line_id']??0);
            $directVehicle=PurchaseService::directVehicleNumber($line['direct_vehicle_reg_no']??null);
            if(($directVehicle!==null && ($jid>0||$labourId>0))||($directVehicle===null && ($jid<=0||$labourId<=0)))
                throw ValidationException::withMessages(['lines'=>"Line {$num}: select an existing JC OSL line or enter a vehicle number."]);
            if($oldRow && (($directVehicle!==null)!==(!empty($oldRow->direct_vehicle_reg_no))))
                throw ValidationException::withMessages(['lines'=>"Line {$num}: Existing JC/direct vehicle billing mode cannot be switched."]);
            if($directVehicle!==null && $oldRow && $oldRow->customer_billing_status!=='DIRECT_PENDING')
                throw ValidationException::withMessages(['lines'=>"Line {$num}: Billed direct vehicle purchase is protected."]);""")
s=once(s,"            if($this->jobProtected($jid,true)){",r"""            if($directVehicle!==null){
              $customerRate=(float)($line['customer_rate']??0);$customerGst=(float)($line['customer_gst_percent']??0);
              if($customerRate<=0)throw ValidationException::withMessages(['lines'=>"Line {$num}: Enter positive customer rate."]);
              $billing=null;
            }else{
            if($this->jobProtected($jid,true)){""")
s=once(s,"            $masterId=(int)($line['osl_master_id']??0);","            }\n            $masterId=(int)($line['osl_master_id']??0);")
s=once(s,"              'job_card_id'=>$jid,'labour_line_id'=>$labourId,","              'job_card_id'=>$jid?:null,'labour_line_id'=>$labourId?:null,'direct_vehicle_reg_no'=>$directVehicle,")
s=once(s,"              'customer_rate'=>$oldRow?$oldRow->customer_rate:(float)$billing->labour_rate,\n              'customer_gst_percent'=>$oldRow?$oldRow->customer_gst_percent:(float)$billing->gst_percent,\n              'customer_amount'=>$oldRow?$oldRow->customer_amount:(float)$billing->total,",r"""              'customer_rate'=>$directVehicle!==null?$customerRate:($oldRow?$oldRow->customer_rate:(float)$billing->labour_rate),
              'customer_gst_percent'=>$directVehicle!==null?$customerGst:($oldRow?$oldRow->customer_gst_percent:(float)$billing->gst_percent),
              'customer_amount'=>$directVehicle!==null?round((float)$line['qty']*$customerRate,2):($oldRow?$oldRow->customer_amount:(float)$billing->total),""")
s=once(s,"'billing_line_created'=>0,'customer_billing_status'=>'OPEN_LINKED',","'billing_line_created'=>0,'customer_billing_status'=>$directVehicle!==null?'DIRECT_PENDING':'OPEN_LINKED',")
s=once(s,"'OSL supplier bill updated with line-wise audit. Customer billing remains under linked Job Card control.'","'OSL supplier bill updated with line-wise audit. JC links and direct vehicle references retained; no automatic customer invoice.'")
src[edit]=s
s=src[cv]
s=once(s,'placeholder="Search JC / vehicle / customer..."><select name="lines[__INDEX__][job_card_id]"',r"""placeholder="Search JC / type vehicle no..."><input type="hidden" class="am-direct-vehicle" name="lines[__INDEX__][direct_vehicle_reg_no]"><select name="lines[__INDEX__][job_card_id]" """.rstrip())
# repair only exact generated whitespace between name and class (original space retained)
s=once(s,"    set('.osl-master', data.osl_master_id ?? '');","    set('.am-direct-vehicle',data.direct_vehicle_reg_no??'');\n    if(data.direct_vehicle_reg_no && !jobSelect?.value)jobFilter.value=String(data.direct_vehicle_reg_no);\n    set('.osl-master', data.osl_master_id ?? '');")
s=once(s,"!row.querySelector('.job-card').value || (!row.querySelector('.osl-master').value","(!row.querySelector('.job-card').value && !row.querySelector('.am-direct-vehicle').value) || (!row.querySelector('.osl-master').value")
s=once(s,"else if(i.classList.contains('job-filter') || i.classList.contains('description'))","else if(i.classList.contains('job-filter') || i.classList.contains('description') || i.classList.contains('am-direct-vehicle'))")
s=once(s,"{{-- AM232_OSL_ESTIMATE_JC_LINK:", "{{-- "+marker+" --}}\n{{-- AM232_OSL_ESTIMATE_JC_LINK:")
src[cv]=s
s=src[js]
s=once(s,"const normalize=x=>clean(x).replace(/[^a-z0-9]+/g,'');",r"""const normalize=x=>clean(x).replace(/[^a-z0-9]+/g,'');
// AM_OSL_DIRECT_VEHICLE_V1
const plate=x=>{const p=String(x||'').trim().toUpperCase().replace(/[\s-]+/g,'');return /^[A-Z0-9]{5,20}$/.test(p)&&/[A-Z]/.test(p)&&/[0-9]/.test(p)?p:'';};""")
s=once(s," const billing=row.querySelector('.am146-jc-link');"," const billing=row.querySelector('.am146-jc-link'),direct=row.querySelector('.am-direct-vehicle');")
s=once(s," if(!filter||!job||!master||!billing)return;"," if(!filter||!job||!master||!billing||!direct)return;")
s=once(s,"  job.value=o.value;filter.value=o.label;","  direct.value='';job.value=o.value;filter.value=o.label;")
s=once(s," function show(){",r""" function selectDirect(value){
  const p=plate(value);if(!p)return;
  direct.value=p;job.value='';filter.value=p;
  job.dispatchEvent(new Event('change',{bubbles:true}));
  billing.value='';billing.dispatchEvent(new Event('change',{bubbles:true}));
  refreshOsl();close();row.dispatchEvent(new Event('input',{bubbles:true}));
 }
 function show(){""")
s=once(s,"  menu.hidden=false;filter.setAttribute('aria-expanded','true');",r"""  const p=plate(filter.value);
  if(p){
   const b=document.createElement('button');b.type='button';b.className='am232-job-choice';b.textContent='Use vehicle directly: '+p+' (No JC)';
   b.addEventListener('pointerdown',e=>e.preventDefault());b.addEventListener('click',()=>selectDirect(p));menu.append(b);
  }
  menu.hidden=false;filter.setAttribute('aria-expanded','true');""")
s=once(s,"  if(!id){\n   note.textContent='Select Job Card first to load its OSL work.';",r"""  if(!id && direct.value){
   match.hidden=true;master.hidden=false;master.style.display='';
   billing.value='';billing.dispatchEvent(new Event('change',{bubbles:true}));
   note.textContent='Direct vehicle OSL — customer sale pending; no Job Card or stock entry.';return;
  }
  if(!id){
   note.textContent='Select Job Card or enter vehicle number.';""")
s=once(s," filter.addEventListener('input',()=>{\n   // No stale",r""" filter.addEventListener('input',()=>{
   if(direct.value && plate(filter.value)!==direct.value){direct.value='';refreshOsl();}
   // No stale""")
s=once(s," const invalid=[...body.querySelectorAll('tr.osl-line')].find(row=>!row.querySelector('.job-card')?.value);",r""" const invalid=[...body.querySelectorAll('tr.osl-line')].find(row=>row.dataset.amOslAutoBlank!=='1'&&!row.querySelector('.job-card')?.value&&!plate(row.querySelector('.am-direct-vehicle')?.value));""")
s=once(s,"alert('Select a valid Job Card / Vehicle from the dropdown for each OSL line.');","alert('Select a Job Card or use the vehicle number directly for each OSL line.');")
src[js]=s
s=src[ev]
s=once(s,"{{-- AM_OSL_LINE_LEVEL_EDIT_V1 --}}","{{-- AM_OSL_LINE_LEVEL_EDIT_V1 --}}\n  {{-- AM_OSL_DIRECT_VEHICLE_V1 --}}")
s=once(s,"                <span class=\"am241-line-jc\">{{ $job->job_no ?? 'JC #'.$line->job_card_id }}\n",r"""                @if(!empty($line->direct_vehicle_reg_no))
                 <input name="lines[{{ $i }}][direct_vehicle_reg_no]" class="am241-direct-plate" value="{{ old('lines.'.$i.'.direct_vehicle_reg_no',$line->direct_vehicle_reg_no) }}" maxlength="40" required style="text-transform:uppercase" aria-label="Direct vehicle registration number">
                 <small class="am241-muted">Direct vehicle · No JC</small>
                @else
                <span class="am241-line-jc">{{ $job->job_no ?? 'JC #'.$line->job_card_id }}
""")
s=once(s,"                <small class=\"am241-muted\">Linked OSL #{{ $line->labour_line_id }}</small>","                <small class=\"am241-muted\">Linked OSL #{{ $line->labour_line_id }}</small>\n                @endif")
for key,field in [('rate','labour_rate'),('gst','gst_percent')]:
 a='<td><input type="number" readonly aria-label="JC customer '+('rate' if key=='rate' else 'GST')+' (change in Job Card)"'
 assert s.count(a)==1
 actual='customer_rate' if key=='rate' else 'customer_gst_percent'
 s=s.replace(a, '<td><input type="number" @if(!empty($line->direct_vehicle_reg_no)) name="lines[{{ $i }}]['+actual+']" min="'+('0.01' if key=='rate' else '0')+'" step="0.01" required @else readonly @endif aria-label="Customer '+key+'"',1)
s=once(s,'      <select name="lines[__INDEX__][labour_line_id]" class="am241-billing-choice" required>',r"""      <input type="text" class="am241-vehicle-picker" list="am241-vehicle-options" autocomplete="off" placeholder="Search JC / type vehicle no." aria-label="Job Card or vehicle number">
      <input type="hidden" name="lines[__INDEX__][direct_vehicle_reg_no]" class="am241-direct-plate">
      <select name="lines[__INDEX__][labour_line_id]" class="am241-billing-choice" hidden style="display:none!important">""")
s=once(s,'      <small class="am241-muted">Select unpurchased JC OSL work</small>','      <small class="am241-muted">Select JC work or type vehicle number</small>')
s=once(s,'<td><input readonly class="am241-customer-rate" value="JC"></td>\n    <td><input readonly class="am241-customer-gst" value="JC"></td>',r"""<td><input readonly class="am241-customer-rate" name="lines[__INDEX__][customer_rate]" value="" inputmode="decimal"></td>
    <td><input readonly class="am241-customer-gst" name="lines[__INDEX__][customer_gst_percent]" value="" inputmode="decimal"></td>""")
s=once(s,'</template>\n<script>',r"""</template>
<datalist id="am241-vehicle-options">
@foreach($eligibleLabour as $l)
 @php $j=$allJobs->get((int)$l->job_card_id); @endphp
 <option value="{{ $j->job_no ?? 'JC #'.$l->job_card_id }} — {{ $j->vehicle_reg_no ?? '' }} — {{ $l->description }}"></option>
@endforeach
</datalist>
<script>""")
s=once(s,"body.addEventListener('input',calculate);",r"""const directPlate=x=>{const p=String(x||'').trim().toUpperCase().replace(/[\s-]+/g,'');return /^[A-Z0-9]{5,20}$/.test(p)&&/[A-Z]/.test(p)&&/[0-9]/.test(p)?p:'';};
function syncVehicle(row){
 const input=row.querySelector('.am241-vehicle-picker'),choice=row.querySelector('.am241-billing-choice');
 if(!input||!choice)return;
 const exact=[...choice.options].find(o=>o.value&&o.textContent.trim()===input.value.trim());
 const p=exact?'':directPlate(input.value);
 choice.value=exact?exact.value:'';
 row.querySelector('.am241-direct-plate').value=p;
 setBilling(row);
 if(exact){const d=row.querySelector('[name$="[description]"]');if(d&&!d.value)d.value=exact.dataset.description||'';}
}
body.addEventListener('input',e=>{if(e.target.matches('.am241-vehicle-picker'))syncVehicle(e.target.closest('tr'));calculate();});""")
s=once(s," row.querySelector('.am241-billing-choice')?.focus();"," row.querySelector('.am241-vehicle-picker')?.focus();")
s=once(s,"  row.querySelector('.am241-customer-rate').value=item?Number(item.rate||0).toFixed(2):'JC';\n  row.querySelector('.am241-customer-gst').value=item?Number(item.gst||0).toFixed(2):'JC';",r"""  const direct=!!row.querySelector('.am241-direct-plate')?.value;
  for(const [cls,val] of [['.am241-customer-rate',item?.rate],['.am241-customer-gst',item?.gst]]){
   const el=row.querySelector(cls);el.readOnly=!direct;el.required=direct;
   if(!direct)el.value=item?Number(val||0).toFixed(2):'';
   else if(el.value==='')el.value=cls.includes('gst')?'18':'';
  }""")
s=once(s,"  if(row.dataset.existing==='0')keys.push('labour_line_id');","  keys.push('direct_vehicle_reg_no','customer_rate','customer_gst_percent');\n  if(row.dataset.existing==='0')keys.push('labour_line_id');")
s=once(s,"  setBilling(row);\n }\n if(Object.keys(retryLines",r"""  if(row.dataset.existing==='0'){
   const input=row.querySelector('.am241-vehicle-picker'),choice=row.querySelector('.am241-billing-choice');
   input.value=draft.direct_vehicle_reg_no||choice.selectedOptions[0]?.textContent.trim()||'';
  }
  setBilling(row);
 }
 if(Object.keys(retryLines""")
s=once(s,"   setBilling(row);\n   if(!choice?.value||!row.querySelector('.am241-job-id').value||seen.has(choice.value)){",r"""   syncVehicle(row);
   const plate=row.querySelector('.am241-direct-plate')?.value;
   if(plate){
    const rate=Number(row.querySelector('.am241-customer-rate').value),gst=Number(row.querySelector('.am241-customer-gst').value);
    if(!(rate>0)||!Number.isFinite(gst)||gst<0||gst>100){e.preventDefault();message('Enter valid customer rate and GST for direct vehicle OSL.',row.querySelector('.am241-customer-rate'));return;}
    continue;
   }
   if(!choice?.value||!row.querySelector('.am241-job-id').value||seen.has(choice.value)){""")
s=once(s,"message('Select a valid, unique Job Card OSL work line.',choice)","message('Select a valid, unique JC OSL line or enter the vehicle number.',row.querySelector('.am241-vehicle-picker'))")
# Existing billed direct rows are not created by this change. Preserve protected direct ref if a future module creates one.
s=once(s,'                <small class="am241-muted">Invoice / JC protected</small></td>','                @if(!empty($line->direct_vehicle_reg_no))<input type="hidden" name="lines[{{ $i }}][direct_vehicle_reg_no]" value="{{ $line->direct_vehicle_reg_no }}">@endif\n                <small class="am241-muted">Invoice / JC protected</small></td>')
src[ev]=s
src[show]=once(src[show],"@else<span class=\"badge stock\">STOCK</span>@endif",r"""@elseif(!empty($line['direct_vehicle_reg_no'])){{-- AM_OSL_DIRECT_VEHICLE_V1 --}}<strong>{{ $line['direct_vehicle_reg_no'] }}</strong><br><small>Direct OSL · Sale Pending</small>@else<span class="badge stock">STOCK</span>@endif""")
src[pr]=once(src[pr],"{{ $line['job_no'] ? $line['job_no'].' / '.$line['vehicle_reg_no'] : 'STOCK' }}",r"""{{-- AM_OSL_DIRECT_VEHICLE_V1 --}}{{ $line['job_no'] ? $line['job_no'].' / '.$line['vehicle_reg_no'] : (!empty($line['direct_vehicle_reg_no']) ? $line['direct_vehicle_reg_no'].' / DIRECT OSL' : 'STOCK') }}""")
with tempfile.TemporaryDirectory() as d:
 for i,(p,s) in enumerate(src.items()):
  t=Path(d)/(str(i)+'-'+Path(p).name);t.write_bytes(s.encode('utf8','surrogateescape'))
  if p.endswith('.blade.php'):
   compiled=Path(d)/(str(i)+'.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
  if p.endswith('.php'):subprocess.run(['php','-l',str(t)],cwd=root,check=True)
  elif shutil.which('node'):subprocess.run(['node','--check',str(t)],cwd=root,check=True)
print('OSL_DIRECT_VEHICLE_PREFLIGHT_PASS')
subprocess.run(['php',str(verify),'schema-check'],cwd=root,check=True)
if mode=='check':sys.exit(0)
backupdir=root/'storage/app/am-backups';backupdir.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=backupdir))
for p in old:shutil.copy2(root/p,backup/Path(p).name)
def write(p,b):
 f=root/p;fd,tmp=tempfile.mkstemp(dir=f.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,f.stat().st_mode&0o777);os.replace(tmp,f)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 subprocess.run(['php',str(verify),'schema-apply'],cwd=root,check=True)
 for p,s in src.items():write(p,s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(verify),'verify'],cwd=root,check=True)
except BaseException:
 for p,b in old.items():write(p,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('OSL_DIRECT_VEHICLE_CODE_ROLLED_BACK_NULLABLE_COLUMN_MAY_REMAIN');raise
print('OSL_DIRECT_VEHICLE_PURCHASE_INSTALLED_VERIFIED_NO_SALE_POSTED')

#!/usr/bin/env python3
"""Extend current OSL purchase selector to posted direct invoice lines, no new JC."""
from pathlib import Path
import sys,subprocess,tempfile,os,stat
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
here=Path(__file__).resolve().parent
paths=['app/Services/PurchaseService.php','app/Http/Controllers/Web/AdminPurchasePageController.php','resources/views/purchases/osl-create.blade.php','public/js/am232-osl-purchase.js','resources/views/purchases/show.blade.php','resources/views/purchases/print.blade.php']
old={p:(root/p).read_bytes() for p in paths}
src={p:b.decode() for p,b in old.items()}
def once(s,a,b):
    if s.count(a)!=1:raise RuntimeError('STOP source anchor '+a[:100]+' count '+str(s.count(a)))
    return s.replace(a,b,1)
service,controller,view,js,show,printview=paths
s=src[controller]
s=once(s,"        $presetJobId = max(0,(int)$request->query('job_card_id',0));",r"""        // DIRECT_OSL_PURCHASE_REFERENCE_V1: negative selector tokens are UI-only.
        // A direct invoice is never stored as a job_card_id or labour_line_id.
        $directChoices=DB::table('direct_osl_invoice_lines as d')
            ->join('invoices as i','i.id','=','d.invoice_id')
            ->join('direct_invoice_requests as r','r.invoice_id','=','i.id')
            ->where('r.source_kind','DIRECT_OSL')->whereNull('i.job_card_id')
            ->whereIn('i.status',['issued','part_paid','paid'])
            ->whereNotExists(function($q){$q->selectRaw('1')->from('workshop_purchases as p')->whereColumn('p.direct_osl_invoice_line_id','d.id');})
            ->orderByDesc('i.id')->orderBy('d.id')
            ->get(['i.id as invoice_id','i.invoice_no','i.vehicle_reg_no','i.customer_name','d.id','d.osl_name','d.osl_master_id','d.qty','d.rate','d.gst_percent','d.taxable_amount','d.total_amount']);
        foreach($directChoices->groupBy('invoice_id') as $invoiceId=>$group){
            $i=$group->first();
            $jobs[]=['id'=>-(int)$invoiceId,'job_no'=>$i->invoice_no.' (Direct OSL)','vehicle_reg_no'=>$i->vehicle_reg_no,'customer_name'=>$i->customer_name];
            foreach($group as $d){
                $oslBillingOptions->push((object)['id'=>(int)$d->id,'job_card_id'=>-(int)$invoiceId,'description'=>$d->osl_name,
                    'standard_hours'=>$d->qty,'labour_rate'=>$d->rate,'gst_percent'=>$d->gst_percent,
                    'total'=>$d->taxable_amount,'direct_osl'=>true,'osl_master_id'=>$d->osl_master_id,'sale_total'=>$d->total_amount]);
            }
        }
        $presetJobId = max(0,(int)$request->query('job_card_id',0));""")
# normalize collection or array, because searchJobs returns array as evidenced by Blade array rows.
s=s.replace("        foreach($directChoices->groupBy('invoice_id')", "        $jobs=collect($jobs)->values()->all();\n        foreach($directChoices->groupBy('invoice_id')",1)
s=once(s,"return (int)($line['job_card_id'] ?? 0) > 0","return (int)($line['job_card_id'] ?? 0) !== 0")
s=once(s,"        $payload = [\n            'vendor_id' => $request->input('vendor_id'),\n            'supplier_invoice' => $request->input('supplier_invoice'),\n            'purchase_date' => $request->input('purchase_date'),\n            'notes' => $request->input('notes'),\n            'lines' => $lines,\n        ];",r"""        foreach($lines as &$line){
            // Never accept arbitrary direct link fields from a submitted form.
            unset($line['direct_osl_invoice_id'],$line['direct_osl_invoice_line_id']);
            $ref=filter_var($line['job_card_id']??null,FILTER_VALIDATE_INT);
            if($ref!==false && $ref<0){
                $line['direct_osl_invoice_id']=-$ref;
                $line['direct_osl_invoice_line_id']=$line['labour_line_id']??null;
                $line['job_card_id']=null;$line['labour_line_id']=null;
            }
        }
        unset($line);
        $payload = [
            'vendor_id' => $request->input('vendor_id'),
            'supplier_invoice' => $request->input('supplier_invoice'),
            'purchase_date' => $request->input('purchase_date'),
            'notes' => $request->input('notes'),
            'lines' => $lines,
        ];""")
# Scope validator replacement to storeOsl in case similar parts forms exist.
a=s.index("    public function storeOsl(");b=s.index("    public function partSearch(",a)
ss=s[a:b]
ss=once(ss,"'lines.*.job_card_id' => ['required','integer','min:1'],",r"""'lines.*.job_card_id' => ['nullable','integer','min:1'],
            'lines.*.direct_osl_invoice_id'=>['nullable','integer','min:1'],
            'lines.*.direct_osl_invoice_line_id'=>['nullable','integer','min:1'],""")
s=s[:a]+ss+s[b:];src[controller]=s
s=src[service]
s=once(s,"        if ($jobId <= 0) throw ValidationException::withMessages(['job_card_id' => 'Select Job Card for OSL purchase.']);",r"""        $directId=(int)($data['direct_osl_invoice_id']??0);
        $directLineId=(int)($data['direct_osl_invoice_line_id']??0);
        if(($directId>0)!==($directLineId>0) || ($directId>0 && ($jobId>0 || (int)($data['labour_line_id']??0)>0)))
            throw ValidationException::withMessages(['job_card_id'=>'Select one valid JC or Direct OSL invoice item.']);
        if ($jobId <= 0 && $directId<=0) throw ValidationException::withMessages(['job_card_id' => 'Select Job Card or Direct OSL invoice.']);""")
s=once(s,"        return DB::transaction(function () use ($data, $jobId, $vendorId, $actor) {\n            $job = DB::table('job_cards')->where('id', $jobId)->lockForUpdate()->first();\n            if (!$job) throw ValidationException::withMessages(['job_card_id' => 'Linked Job Card not found.']);\n            $jobStatus = strtolower(trim((string)($job->status ?? 'open')));",r"""        return DB::transaction(function () use ($data, $jobId, $vendorId, $actor, $directId, $directLineId) {
            $directInvoice=null;$directLine=null;
            if($directId>0){
                $directInvoice=DB::table('invoices')->where('id',$directId)->lockForUpdate()->first();
                if(!$directInvoice || $directInvoice->job_card_id!==null || !in_array(strtolower((string)$directInvoice->status),['issued','part_paid','paid'],true)
                   || !DB::table('direct_invoice_requests')->where('invoice_id',$directId)->where('source_kind','DIRECT_OSL')->exists())
                    throw ValidationException::withMessages(['job_card_id'=>'Select a posted, non-reversed Direct OSL invoice.']);
                $directLine=DB::table('direct_osl_invoice_lines')->where('id',$directLineId)->where('invoice_id',$directId)->lockForUpdate()->first();
                if(!$directLine)throw ValidationException::withMessages(['labour_line_id'=>'Select the OSL item from this invoice.']);
                if(DB::table('workshop_purchases')->where('direct_osl_invoice_line_id',$directLineId)->exists())
                    throw ValidationException::withMessages(['labour_line_id'=>'This Direct OSL line was already purchased. Open its original supplier purchase for correction.']);
            }
            $job=$directId>0?null:DB::table('job_cards')->where('id',$jobId)->lockForUpdate()->first();
            if (!$job && $directId<=0) throw ValidationException::withMessages(['job_card_id' => 'Linked Job Card not found.']);
            $jobStatus=$directId>0?'direct_osl':strtolower(trim((string)($job->status??'open')));""")
# A direct purchase must use the original service identity, not a different OSL Master.
s=once(s,"            $osl = null;\n            if ($oslMasterId > 0) {",r"""            if($directLine){
                $oslMasterId=(int)$directLine->osl_master_id;
                $desc=(string)$directLine->osl_name;
                $saleRate=(float)$directLine->rate;
                $saleGst=(float)$directLine->gst_percent;
                if(abs($qty-(float)$directLine->qty)>0.0001)
                    throw ValidationException::withMessages(['qty'=>'Purchase quantity must match the selected Direct OSL invoice item.']);
            }
            $osl = null;
            if ($oslMasterId > 0 && !$directLine) {""")
s=once(s,"            $billingLocked = in_array($jobStatus, ['closed','invoiced'], true);",r"""            if($directLine){
                $billingLocked=true;$created=false;$lineId=0;
                $customerAmount=(float)$directLine->taxable_amount;
                $billingStatus='DIRECT_OSL_LINKED';
            }else{
            $billingLocked = in_array($jobStatus, ['closed','invoiced'], true);""")
s=once(s,"            $money = \\App\\Services\\OslPurchaseTax::quote($qty, $cost, $discount, $gst, $gstMode);","            }\n            $money = \\App\\Services\\OslPurchaseTax::quote($qty, $cost, $discount, $gst, $gstMode);")
s=once(s,"'job_card_id' => $jobId, 'labour_line_id' => $lineId ?: null, 'osl_master_id' => $oslMasterId ?: null,","'job_card_id' => $jobId ?: null, 'labour_line_id' => $lineId ?: null, 'osl_master_id' => $oslMasterId ?: null,")
s=once(s,"            $purchase->forceFill(['gst_mode'=>$gstMode])->save();",r"""            $extra=['gst_mode'=>$gstMode];
            if($directLine)$extra+=['direct_osl_invoice_id'=>$directId,'direct_osl_invoice_line_id'=>$directLineId,
                'direct_vehicle_reg_no'=>$directInvoice->vehicle_reg_no];
            $purchase->forceFill($extra)->save();""")
s=once(s,"'job_no' => $job->job_no, 'job_status' => $jobStatus,","'job_no' => $job?->job_no, 'job_status' => $jobStatus, 'direct_osl_invoice_id'=>$directId?:null,")
# Include plate in existing register/detail search and display without pretending a JC exists.
if s.count("'jc.vehicle_reg_no', 'jc.vehicle_make'")!=2 or s.count("'jc.vehicle_reg_no','jc.vehicle_make'")!=1:raise RuntimeError('STOP purchase register columns drift')
s=s.replace("'jc.vehicle_reg_no', 'jc.vehicle_make'","DB::raw('COALESCE(jc.vehicle_reg_no,p.direct_vehicle_reg_no) as vehicle_reg_no'), 'jc.vehicle_make'").replace("'jc.vehicle_reg_no','jc.vehicle_make'","DB::raw('COALESCE(jc.vehicle_reg_no,p.direct_vehicle_reg_no) as vehicle_reg_no'),'jc.vehicle_make'")
if s.count("->orWhere('jc.vehicle_reg_no', 'like', $like)")!=2:raise RuntimeError('STOP purchase search drift')
s=s.replace("->orWhere('jc.vehicle_reg_no', 'like', $like)","->orWhere('jc.vehicle_reg_no', 'like', $like)->orWhere('p.direct_vehicle_reg_no','like',$like)")
src[service]=s
s=src[view]
s=once(s,'JOB CARD / VEHICLE','JOB CARD / VEHICLE / INVOICE') if s.count('JOB CARD / VEHICLE')==1 else s
# Preserve original row and all existing controls; only extend search text.
s=once(s,'placeholder="Search JC / vehicle / customer..."','placeholder="Search JC / vehicle / invoice / customer..."')
src[view]=s
s=src[js]
s=once(s,"filter.placeholder='Select Job Card / Vehicle (type to search)';","filter.placeholder='Search JC / Vehicle / Direct OSL Invoice';")
s=once(s,"empty.textContent='No matching Job Card / Vehicle'","empty.textContent='No matching Job Card / Vehicle / Direct OSL Invoice'")
s=once(s,"match.setAttribute('aria-label','OSL job work from this Job Card');","match.setAttribute('aria-label','OSL work from selected reference');")
s=once(s,"const p=new Option('Select OSL Work from this Job Card','');","const p=new Option(Number(id)<0?'Select OSL Work from Direct Invoice':'Select OSL Work from this Job Card','');")
s=once(s,"note.textContent='Only this Job Card’s transferred Estimate/OSL billing lines are selectable.';","note.textContent=Number(id)<0?'Direct OSL invoice — supplier cost only; customer sale already posted.':'Only this Job Card’s transferred Estimate/OSL billing lines are selectable.';")
s=once(s,"  master.value=mm?.value||'';\n  description.value=String(x.description||'');","  master.value=x.direct_osl?([...master.options].some(o=>o.value===String(x.osl_master_id))?String(x.osl_master_id):''):(mm?.value||'');\n  description.value=String(x.description||'');\n  if(x.direct_osl){const qty=row.querySelector('.qty');if(qty)qty.value=String(x.standard_hours||1);}")
# clear stale line/price when direct invoice changes; keep original JC handling.
s=once(s,"  job.value=o.value;filter.value=o.label;","  match.value='';job.value=o.value;filter.value=o.label;")
# Add keyboard arrow navigation on existing dropdown (the old Enter behavior remains as default).
s=once(s,"   if(e.key==='Escape')close();\n   if(e.key==='Enter'){\n    const first=menu.querySelector('button.am232-job-choice');",r"""   if(e.key==='Escape')close();
   if((e.key==='ArrowDown'||e.key==='ArrowUp')&&!menu.hidden){
     const choices=[...menu.querySelectorAll('button.am232-job-choice')];
     if(choices.length){e.preventDefault();const i=choices.findIndex(b=>b.dataset.active==='1');const n=i<0?(e.key==='ArrowDown'?0:choices.length-1):(i+(e.key==='ArrowDown'?1:-1)+choices.length)%choices.length;
       choices.forEach((b,k)=>{b.dataset.active=k===n?'1':'0';b.style.background=k===n?'#dceeff':'';});choices[n].scrollIntoView({block:'nearest'});}
   }
   if(e.key==='Enter'){
    const first=menu.querySelector('button.am232-job-choice[data-active="1"]')||menu.querySelector('button.am232-job-choice');""")
src[js]=s
src[show]=once(src[show],'@else<span class="badge stock">STOCK</span>@endif',r"""@elseif(!empty($line['direct_osl_invoice_id']))<a href="{{ route('erp.invoices.show',$line['direct_osl_invoice_id']) }}"><strong>Direct OSL Invoice #{{ $line['direct_osl_invoice_id'] }}</strong></a><br><small>{{ $line['direct_vehicle_reg_no'] }}</small>@else<span class="badge stock">STOCK</span>@endif""")
src[printview]=once(src[printview],"{{ $line['job_no'] ? $line['job_no'].' / '.$line['vehicle_reg_no'] : 'STOCK' }}",r"""{{ $line['job_no'] ? $line['job_no'].' / '.$line['vehicle_reg_no'] : (!empty($line['direct_osl_invoice_id']) ? 'Direct OSL Invoice #'.$line['direct_osl_invoice_id'].' / '.$line['direct_vehicle_reg_no'] : 'STOCK') }}""")
def run(args):
    r=subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=180)
    if r.returncode:
        for line in (r.stdout+r.stderr).splitlines():
            if line.startswith(('DIRECT_OSL_PURCHASE_','STOP ')) or 'Parse error' in line:print(line[:250],flush=True)
        raise RuntimeError('Validation failed '+args[0])
    return r.stdout
with tempfile.TemporaryDirectory() as td:
    d=Path(td)
    for i,(p,s) in enumerate(src.items()):
        f=d/(str(i)+'-'+Path(p).name);f.write_text(s)
        if p.endswith('.blade.php'):
            c=d/(str(i)+'.php');php=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
            run(['php','-r',php,str(f),str(c)]);f=c
        if p.endswith('.php'):run(['php','-l',str(f)])
        else:
            import shutil
            if shutil.which('node'):run(['node','--check',str(f)])
    print('DIRECT_OSL_PURCHASE_PREFLIGHT_PASS',flush=True)
    if '--apply' not in sys.argv:raise SystemExit(0)
    backup=Path(tempfile.mkdtemp(prefix='direct-osl-purchase-reference-',dir=root/'storage/app'))
    for p,b in old.items():
        if (root/p).read_bytes()!=b:raise RuntimeError('Concurrent source change')
        f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(b);os.chmod(f,0o600)
    def put(p,data):
        f=root/p;fd,n=tempfile.mkstemp(dir=f.parent)
        try:
            with os.fdopen(fd,'wb') as h:h.write(data)
            os.chmod(n,stat.S_IMODE(f.stat().st_mode));os.replace(n,f)
        finally:
            if os.path.exists(n):os.unlink(n)
    try:
        print(run(['php',str(here/'verify.php'),'schema',str(backup)]),flush=True)
        for p,s in src.items():put(p,s.encode())
        run(['php','artisan','view:clear'])
        print(run(['php',str(here/'verify.php'),'test',str(backup)]),flush=True)
    except BaseException:
        for p,b in old.items():put(p,b)
        subprocess.run(['php','artisan','view:clear'],cwd=root)
        print('DIRECT_OSL_PURCHASE_ROLLBACK_RESTORED; ADDITIVE_NULLABLE_COLUMNS_MAY_REMAIN',flush=True);raise
    print('DIRECT_OSL_PURCHASE_STAGING_PASS; NO_TEST_ROWS_RETAINED; BACKUP='+str(backup),flush=True)

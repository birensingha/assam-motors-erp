#!/usr/bin/env python3
"""OSL supplier bill: retain protected customer-linked lines, edit eligible lines.
Staging only; preserve payments, returns, customer billing and whole-bill void guards.
"""
from pathlib import Path
import sys,os,subprocess,tempfile,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
ctl=root/'app/Http/Controllers/Web/AdminOslPurchaseBatchController.php'
view=root/'resources/views/purchases/osl-batch-edit.blade.php'
old={p:p.read_text() for p in (ctl,view)}
marker='AM_OSL_LINE_LEVEL_EDIT_V1'
if all(marker in s for s in old.values()):
 print('OSL_LINE_EDIT_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in old.values())
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:110]
 return s.replace(a,b,1)
s=old[ctl]
s=once(s,'    private function assertSafe(array $lines,string $batchNo): void','    // AM_OSL_LINE_LEVEL_EDIT_V1: supplier document protection is separate from JC line protection.\n    private function assertSupplierSafe(array $lines,string $batchNo): void')
a="        $jobIds=array_values(array_unique(array_filter(array_map(static fn($p)=>(int)$p->job_card_id,$lines))));"
s=once(s,a,"    }\n\n    private function assertSafe(array $lines,string $batchNo): void\n    {\n        $this->assertSupplierSafe($lines,$batchNo);\n"+a)
anchor='    public function edit(Request $request,int $purchase): View'
helpers=r"""    private function jobProtected(int $id,bool $lock=false): bool
    {
        if($id<=0)return true;
        $q=DB::table('job_cards')->where('id',$id);
        if($lock)$q->lockForUpdate();
        $job=$q->first();
        if(!$job || in_array(strtolower(trim((string)$job->status)),['closed','invoiced','cancelled'],true) || !empty($job->invoice_id))return true;
        if(Schema::hasTable('invoices') && Schema::hasColumn('invoices','job_card_id')){
            $q=DB::table('invoices')->where('job_card_id',$id);
            if(Schema::hasColumn('invoices','status'))$q->whereRaw("UPPER(COALESCE(status,'ACTIVE')) NOT IN ('CANCELLED','VOID','CREDIT_NOTED')");
            if($q->exists())return true;
        }
        return false;
    }

    private function protectedIds(array $lines,bool $lock=false): array
    {
        $ids=[];$jobs=[];
        foreach($lines as $line){
            $jid=(int)$line->job_card_id;
            if(!array_key_exists($jid,$jobs))$jobs[$jid]=$this->jobProtected($jid,$lock);
            if($jobs[$jid])$ids[]=(int)$line->id;
        }
        return $ids;
    }

    // Protected rows are retained byte-for-byte, never re-priced or re-linked.
    private function assertProtectedLine(object $old,array $line): void
    {
        foreach(['job_card_id','labour_line_id','osl_master_id'] as $key){
            if((int)($line[$key]??0)!==(int)($old->$key??0))
                throw ValidationException::withMessages(['lines'=>'Protected OSL line cannot be re-linked.']);
        }
        foreach(['qty','unit_cost','discount_percent','gst_percent'] as $key){
            if(abs((float)$line[$key]-(float)$old->$key)>0.0000001)
                throw ValidationException::withMessages(['lines'=>'Protected OSL line cannot be re-priced.']);
        }
        if((string)$line['description']!==(string)$old->description ||
            strtoupper((string)$line['gst_mode'])!==strtoupper((string)($old->gst_mode?:'EXTRA')))
            throw ValidationException::withMessages(['lines'=>'Protected OSL line cannot be edited.']);
    }

"""
s=once(s,anchor,helpers+anchor)
s=once(s,"        try { $this->assertSafe($lines,$batchNo); }\n        catch(ValidationException $e){$blocked=collect($e->errors())->flatten()->first();}","""        try { $this->assertSupplierSafe($lines,$batchNo); }
        catch(ValidationException $e){$blocked=collect($e->errors())->flatten()->first();}
        $protectedIds=$this->protectedIds($lines);
        $voidBlocked=$blocked ?: ($protectedIds?'Linked customer Job Card is financially protected.':null);
        $eligibleLabour=$labour->filter(function($l){
            return !$this->jobProtected((int)$l->job_card_id) &&
                !DB::table('workshop_purchases')->where('purchase_type','OSL')
                  ->where('job_card_id',$l->job_card_id)->where('labour_line_id',$l->id)->exists();
        })->values();""")
# Avoid N+1 and allow eligible older job cards; build a set once, preserve current billing display.
s=once(s,"""        $jobs=DB::table('job_cards')->whereNotIn('status',['cancelled'])
            ->orderByDesc('id')->limit(200)->get(['id','job_no','customer_name','vehicle_reg_no']);""","""        $jobsQuery=DB::table('job_cards as j')->whereRaw("LOWER(TRIM(j.status)) NOT IN ('cancelled','closed','invoiced')")
            ->where(function($q){$q->whereNull('j.invoice_id')->orWhere('j.invoice_id',0);})->whereExists(function($q){
                $q->selectRaw('1')->from('job_card_labour as l')->whereColumn('l.job_card_id','j.id')
                    ->whereRaw("UPPER(COALESCE(l.mechanic_name,''))='OSL'")->where('l.billing_included',1)
                    ->whereNotExists(function($p){
                        $p->selectRaw('1')->from('workshop_purchases as w')->where('w.purchase_type','OSL')
                          ->whereColumn('w.job_card_id','l.job_card_id')->whereColumn('w.labour_line_id','l.id');
                    });
            });
        if(Schema::hasTable('invoices') && Schema::hasColumn('invoices','job_card_id')){
            $hasStatus=Schema::hasColumn('invoices','status');
            $jobsQuery->whereNotExists(function($q)use($hasStatus){
                $q->selectRaw('1')->from('invoices as i')->whereColumn('i.job_card_id','j.id');
                if($hasStatus)$q->whereRaw("UPPER(COALESCE(i.status,'ACTIVE')) NOT IN ('CANCELLED','VOID','CREDIT_NOTED')");
            });
        }
        $jobs=$jobsQuery->orderByDesc('j.id')->get(['j.id','j.job_no','j.customer_name','j.vehicle_reg_no']);""")
s=once(s,"""        $eligibleLabour=$labour->filter(function($l){
            return !$this->jobProtected((int)$l->job_card_id) &&
                !DB::table('workshop_purchases')->where('purchase_type','OSL')
                  ->where('job_card_id',$l->job_card_id)->where('labour_line_id',$l->id)->exists();
        })->values();""","""        $eligibleLabour=DB::table('job_card_labour as l')->whereIn('l.job_card_id',$jobs->pluck('id')->all())
            ->whereRaw("UPPER(COALESCE(l.mechanic_name,''))='OSL'")->where('l.billing_included',1)
            ->whereNotExists(function($p){
                $p->selectRaw('1')->from('workshop_purchases as w')->where('w.purchase_type','OSL')
                  ->whereColumn('w.job_card_id','l.job_card_id')->whereColumn('w.labour_line_id','l.id');
            })->get(['l.id','l.job_card_id','l.description','l.labour_rate','l.gst_percent','l.standard_hours','l.total']);""")
s=once(s,"'allJobs','labour','blocked','oldTotals'","'allJobs','labour','eligibleLabour','blocked','voidBlocked','protectedIds','oldTotals'")
s=once(s,"          $this->assertSafe($old,$batchNo);","""          $this->assertSupplierSafe($old,$batchNo);
          $protectedIds=$this->protectedIds($old,true);
          if($protectedIds){
              // A mixed bill retains supplier identity/header while protected rows exist.
              $base=$header?:$anchor;
              if((int)$data['vendor_id']!==(int)$base->vendor_id ||
                 substr((string)$data['purchase_date'],0,10)!==substr((string)$base->purchase_date,0,10) ||
                 trim((string)($data['supplier_invoice']??''))!==trim((string)($base->supplier_invoice??'')) ||
                 trim((string)($data['notes']??''))!==trim((string)($base->notes??'')))
                  throw ValidationException::withMessages(['purchase'=>'Bill header is protected while an invoice-linked line exists. Add or edit eligible lines only.']);
          }""")
s=once(s,"          foreach(array_values($data['lines']) as $i=>$line){","""          if($protectedIds){
              $base=$header?:$anchor;
              $details['vendor_name']=$base->supplier_name;
              $details['purchase_date']=$base->purchase_date;
              $details['supplier_invoice']=$base->supplier_invoice;
              $details['notes']=$base->notes;
          }
          $lastLineNo=$batchNo!==''?(int)DB::table('workshop_purchases')->where('purchase_batch_no',$batchNo)->max('purchase_line_no'):0;
          foreach(array_values($data['lines']) as $i=>$line){""")
s=once(s,"            $job=DB::table('job_cards')->where('id',$jid)->lockForUpdate()->first();\n            if(!$job||in_array(strtolower((string)$job->status),['closed','invoiced','cancelled'],true)||!empty($job->invoice_id)){","""            if($oldRow && in_array($id,$protectedIds,true)){
              $this->assertProtectedLine($oldRow,$line);
              $key=$jid.':'.$labourId;
              if(isset($seen[$key]))throw ValidationException::withMessages(['lines'=>"Line {$num}: Duplicate protected OSL billing line."]);
              $seen[$key]=true;
              $newIds[]=$id;
              continue;
            }
            if($this->jobProtected($jid,true)){""")
s=once(s,"'notes'=>$details['notes'],'purchase_line_no'=>$num,","'notes'=>$details['notes'],'purchase_line_no'=>$oldRow?(int)$oldRow->purchase_line_no:++$lastLineNo,")
# Existing customer billing snapshots must not be rewritten when correcting supplier costing.
s=once(s,"""              'customer_rate'=>(float)$billing->labour_rate,
              'customer_gst_percent'=>(float)$billing->gst_percent,
              'customer_amount'=>(float)$billing->total,""","""              'customer_rate'=>$oldRow?$oldRow->customer_rate:(float)$billing->labour_rate,
              'customer_gst_percent'=>$oldRow?$oldRow->customer_gst_percent:(float)$billing->gst_percent,
              'customer_amount'=>$oldRow?$oldRow->customer_amount:(float)$billing->total,""")
s=once(s,"            if(isset($used[$line->id]))continue;","""            if(isset($used[$line->id]))continue;
            if(in_array((int)$line->id,$protectedIds,true))throw ValidationException::withMessages(['lines'=>'Protected OSL line cannot be removed from this bill.']);""")
# UI: render protected row values as immutable controls with canonical hidden values.
v=old[view]
v=once(v,'$labourForJs=$labour->map','$billHeader=$header?:$anchor;\n$labourForJs=$eligibleLabour->map')
v=once(v,'  @if($blocked)\n    <div class="am241-error" role="alert">','''  {{-- AM_OSL_LINE_LEVEL_EDIT_V1 --}}
  @if(!$blocked && $protectedIds)
    <div class="am241-note"><strong>Line-wise protection:</strong> Invoice-linked lines and bill header are retained. Other OSL lines can be edited, removed or added.</div>
  @endif
  @if($blocked)
    <div class="am241-error" role="alert">''')
v=once(v,'<label>Vendor *<select name="vendor_id" required>','''<label>Vendor *
          @if($protectedIds)<input type="hidden" name="vendor_id" value="{{ $billHeader->vendor_id }}">@endif
          <select name="vendor_id" required @if($protectedIds) disabled @endif>''')
v=once(v,'name="purchase_date" value="{{ old(\'purchase_date\',substr((string)$anchor->purchase_date,0,10)) }}" required','name="purchase_date" value="{{ $protectedIds ? substr((string)$billHeader->purchase_date,0,10) : old(\'purchase_date\',substr((string)$anchor->purchase_date,0,10)) }}" required @if($protectedIds) readonly @endif')
v=once(v,'value="{{ old(\'supplier_invoice\',$anchor->supplier_invoice) }}" placeholder','value="{{ $protectedIds ? $billHeader->supplier_invoice : old(\'supplier_invoice\',$anchor->supplier_invoice) }}" @if($protectedIds) readonly @endif placeholder')
v=once(v,'<tr class="am241-line" data-existing="1">','''@if(in_array((int)$line->id,$protectedIds,true))
            <tr class="am241-line" data-existing="1" data-protected="1" style="background:#f5f7fa">
              <td class="am241-number">{{ $i+1 }}</td>
              <td><input type="hidden" name="lines[{{ $i }}][purchase_id]" value="{{ $line->id }}">
                <input type="hidden" name="lines[{{ $i }}][job_card_id]" value="{{ $line->job_card_id }}">
                <input type="hidden" name="lines[{{ $i }}][labour_line_id]" value="{{ $line->labour_line_id }}">
                <span class="am241-line-jc">{{ $job->job_no ?? 'JC #'.$line->job_card_id }} <small>{{ $job->vehicle_reg_no ?? '' }}</small></span>
                <small class="am241-muted">Invoice / JC protected</small></td>
              <td><input type="hidden" name="lines[{{ $i }}][osl_master_id]" value="{{ $line->osl_master_id }}"><span>{{ $masters->firstWhere('id',$line->osl_master_id)->osl_name ?? 'Existing OSL' }}</span></td>
              <td><input readonly name="lines[{{ $i }}][description]" value="{{ $line->description }}"></td>
              <td><input readonly class="am241-qty" name="lines[{{ $i }}][qty]" value="{{ $line->qty }}"></td>
              <td><input readonly class="am241-rate" name="lines[{{ $i }}][unit_cost]" value="{{ $line->unit_cost }}"></td>
              <td><input readonly class="am241-disc" name="lines[{{ $i }}][discount_percent]" value="{{ $line->discount_percent }}"></td>
              <td><input type="hidden" class="am241-mode" name="lines[{{ $i }}][gst_mode]" value="{{ $gstMode }}">{{ $gstMode }}</td>
              <td><input readonly class="am241-gst" name="lines[{{ $i }}][gst_percent]" value="{{ $line->gst_percent }}"></td>
              <td><input readonly value="{{ $line->customer_rate }}"></td>
              <td><input readonly value="{{ $line->customer_gst_percent }}"></td>
              <td><strong class="am241-line-total">₹{{ number_format((float)$line->total_amount,2) }}</strong>
                <input type="hidden" class="am241-stored-total" value="{{ $line->total_amount }}">
                <input type="hidden" class="am241-stored-discount" value="{{ $line->discount_amount }}">
                <input type="hidden" class="am241-stored-taxable" value="{{ $line->taxable_amount }}">
                <input type="hidden" class="am241-stored-gst" value="{{ $line->gst_amount }}"></td>
              <td><span title="Protected line cannot be removed">🔒</span></td>
            </tr>
            @else
            <tr class="am241-line" data-existing="1">''')
v=once(v,"            </tr>\n          @endforeach","            </tr>\n            @endif\n          @endforeach")
v=once(v,'<textarea name="notes" maxlength="800"','<textarea name="notes" @if($protectedIds) readonly @endif maxlength="800"')
v=once(v,"{{ old('notes',$anchor->notes) }}","{{ $protectedIds ? $billHeader->notes : old('notes',$anchor->notes) }}")
# Whole bill void remains independently blocked.
start=v.index('<div class="am241-void">');end=v.index('<template id="am241-new-line">')
v=v[:start]+v[start:end].replace('$blocked','$voidBlocked')+v[end:]
v=once(v,'@foreach($labour as $l)','@foreach($eligibleLabour as $l)')
v=once(v,"    const gstInput=find(row,'.am241-gst');","""    if(row.dataset.protected==='1'){
      gross+=r2(qty*rate);discount+=n(row,'.am241-stored-discount');
      taxable+=n(row,'.am241-stored-taxable');gst+=n(row,'.am241-stored-gst');pre+=n(row,'.am241-stored-total');
      return;
    }
    const gstInput=find(row,'.am241-gst');""")
# Keep available choices clear; don't silently choose a duplicate newly added item.
v=once(v,"    const opt=e.target.selectedOptions[0];","""    const opt=e.target.selectedOptions[0];
    if(e.target.value && [...body.querySelectorAll('.am241-billing-choice')].some(x=>x!==e.target && x.value===e.target.value)){
      alert('This OSL work is already selected.');e.target.value=''; 
    }""")
v=once(v,"row.querySelector('.am241-job-id').value=opt?.dataset.job||'';","row.querySelector('.am241-job-id').value=e.target.value?(opt?.dataset.job||''):'';")
candidate={ctl:s,view:v}
with tempfile.TemporaryDirectory() as d:
 t=Path(d);p=t/'controller.php';p.write_text(s)
 subprocess.run(['php','-l',str(p)],cwd=root,check=True)
 blade=t/'edit.blade.php';blade.write_text(v);compiled=t/'compiled.php'
 script=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
 subprocess.run(['php','-r',script,str(blade),str(compiled)],cwd=root,check=True)
 subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('OSL_LINE_EDIT_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists()
backup.mkdir(parents=True)
for p in old:shutil.copy2(p,backup/p.name)
def write(p,data):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'w') as f:f.write(data)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,data in candidate.items():write(p,data)
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 for p,data in candidate.items():assert p.read_text()==data
except BaseException:
 for p,data in old.items():write(p,data)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 raise
print('OSL_LINE_EDIT_PATCH_APPLIED_NO_DATA_WRITES')

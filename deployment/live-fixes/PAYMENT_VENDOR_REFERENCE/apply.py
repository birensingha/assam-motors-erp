#!/usr/bin/env python3
"""Expose vendor Expense Voucher against-reference selection; reuse guarded single-expense posting."""
from pathlib import Path
import os,sys,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
marker='AM_VENDOR_EXPENSE_REFERENCE_V1'
paths=['resources/views/payments/create.blade.php','app/Services/ExpensePaymentService.php','app/Http/Controllers/Web/AdminExpensePaymentPageController.php']
old={p:(root/p).read_bytes() for p in paths}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
here=Path(__file__).resolve().parent
if all(marker in s for s in src.values()):
 if mode=='apply':subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
 print('VENDOR_EXPENSE_REFERENCE_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in src.values())
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]+' count='+str(s.count(a))
 return s.replace(a,b,1)
view,service,ctrl=paths
s=src[service]
s=once(s,"'e.total_amount','e.payee_name','e.vendor_id','e.job_card_id','jc.job_no','jc.vehicle_reg_no','v.vendor_name']);","'e.total_amount','e.payee_name','e.vendor_id','e.staff_id','e.job_card_id','jc.job_no','jc.vehicle_reg_no','v.vendor_name']);")
s=once(s,"'outstanding'=>$out,'payee'=>$e->payee_name ?: $e->vendor_name,'job_no'=>$e->job_no","'outstanding'=>$out,'payee'=>$e->payee_name ?: $e->vendor_name,'vendor_id'=>(int)$e->vendor_id,'staff_id'=>(int)$e->staff_id,'bill_date'=>$e->expense_date,'job_no'=>$e->job_no")
a="            $resolved=$this->resolveSource($type,(string)($data['source_key'] ?? ''),$data);"
s=once(s,a,r"""            // AM_VENDOR_EXPENSE_REFERENCE_V1: selected Vendor Expense reference is authoritative.
            // Lock the original expense before checking repeat submission or current balance.
            if(!empty($data['vendor_expense_only'])){
                if($type!=='EXPENSE_VOUCHER')throw ValidationException::withMessages(['source_type'=>'Select an Expense Voucher.']);
                $expenseId=$this->keyId((string)($data['source_key']??''),'EXPENSE_VOUCHER');
                $vendorId=(int)($data['vendor_id']??0);
                $e=WorkshopExpense::query()->where('record_status','ACTIVE')->lockForUpdate()->find($expenseId);
                if(!$e || $vendorId<=0 || (int)$e->vendor_id!==$vendorId || (int)($e->staff_id??0)>0
                    || !DB::table('workshop_vendors')->where('id',$vendorId)->where('active',1)->exists())
                    throw ValidationException::withMessages(['source_key'=>'Choose an active unpaid Expense Voucher of the selected vendor.']);
                if(substr((string)$data['payment_date'],0,10)<substr((string)$e->expense_date,0,10))
                    throw ValidationException::withMessages(['payment_date'=>'Payment Date cannot precede the Expense Date.']);
                $requestKey=(string)($data['request_key']??'');
                if(!\Illuminate\Support\Str::isUuid($requestKey))
                    throw ValidationException::withMessages(['request_key'=>'Invalid voucher request identity.']);
                $existing=WorkshopPaymentVoucher::query()->where('request_key',$requestKey)->first();
                if($existing){
                    if($existing->record_status==='ACTIVE' && $existing->source_type==='EXPENSE_VOUCHER'
                       && (int)$existing->source_id===$expenseId && (int)$existing->vendor_id===$vendorId
                       && abs((float)$existing->amount-$amount)<0.009) return $existing;
                    throw ValidationException::withMessages(['request_key'=>'Request identity already used. Reload the Payment Voucher.']);
                }
            }
"""+a+"""
            if(!empty($data['vendor_expense_only']) && ($resolved['outstanding']<=0.009 || $amount>$resolved['outstanding']+0.0001))
                throw ValidationException::withMessages(['amount'=>'Payment exceeds the current outstanding Expense Voucher amount.']);""")
src[service]=s
s=src[ctrl]
a="        // FIX133 one financial voucher with audited per-bill allocations."
s=once(s,a,r"""        // AM_VENDOR_EXPENSE_REFERENCE_V1: same Payment Voucher, one linked vendor expense.
        if($request->boolean('am_vendor_expense_ref')){
            $data=$request->validate([
                'source_type'=>['required','in:EXPENSE_VOUCHER'],
                'source_key'=>['required','regex:/^EXPENSE_VOUCHER::[1-9][0-9]*$/D'],
                'vendor_id'=>['required','integer','min:1','exists:workshop_vendors,id'],
                'request_key'=>['required','uuid'],
                'payment_date'=>['required','date_format:Y-m-d'],
                'amount'=>['required','numeric','gt:0','max:99999999.99'],
                'payment_mode'=>['required','in:Cash,UPI,Bank Transfer,Cheque,Card'],
                'account_name'=>['nullable','string','max:120'],
                'reference_no'=>['nullable','string','max:150'],
                'notes'=>['nullable','string','max:2000'],
            ]);
            if($request->boolean('multi_bill')||$request->filled('vendor_debits')||$request->filled('allocations'))
                return back()->withErrors(['source_key'=>'Choose one Expense Voucher or Parts/OSL allocations separately.'])->withInput();
            $data['vendor_expense_only']=true;
            $payment=$service->savePayment($data,$this->actorName($user));
            return redirect()->route('erp.payments.show',$payment->id)->with('success','Payment Voucher posted against selected Vendor Expense Voucher.');
        }
"""+a)
src[ctrl]=s
s=src[view]
s=once(s,"@if(request('source')==='EXPENSE_VOUCHER' || old('source_type')==='EXPENSE_VOUCHER')\n<option value=\"EXPENSE_VOUCHER\">Against Reference — Expense Voucher (opened from Expenses)</option>\n@endif","<option value=\"EXPENSE_VOUCHER\">Against Reference — Expense Voucher</option>")
# Keep the canonical vendor selector usable even with no purchase invoices.
a=" bills.forEach(s=>{\n   const v=String(s.vendor_id);\n   if(!vendorById.has(v))vendorById.set(v,String(s.payee||'Vendor '+v));\n });"
s=once(s,a,a+r"""
 // AM_VENDOR_EXPENSE_REFERENCE_V1: all actual vendor IDs remain selectable.
 const masterVendor=$('payment-vendor');
 if(masterVendor)[...masterVendor.options].filter(o=>o.value).forEach(o=>{
   if(!vendorById.has(o.value))vendorById.set(o.value,o.textContent.trim());
 });""")
a="<script>window.AM_PAYMENT_SOURCES=@json($sources);window.AM_PAYMENT_PRESET=@json(['source'=>request('source'),'id'=>request('id')]);</script>"
s=once(s,a,"""<script>window.AM_PAYMENT_SOURCES=@json($sources);window.AM_PAYMENT_PRESET={{ \\Illuminate\\Support\\Js::from(['source'=>request('source'),'id'=>request('id'),'vendorExpense'=>old('am_vendor_expense_ref')?old('source_key'):null,'vendorId'=>old('am_vendor_expense_ref')?old('vendor_id'):null]) }};</script>""")
a=" let active=null,matching=[],focused=-1;"
s=once(s,a,a+r"""
 // AM_VENDOR_EXPENSE_REFERENCE_V1: single expense reference uses existing source_key.
 const allSources=Array.isArray(window.AM_PAYMENT_SOURCES)?window.AM_PAYMENT_SOURCES:[];
 const expensePanel=document.createElement('div');expensePanel.id='am-vendor-expense-reference';
 expensePanel.hidden=true;expensePanel.style.cssText='padding:10px;border:1px solid #bfd4e6;border-radius:7px;margin-bottom:8px;background:#fff';
 const expLabel=document.createElement('label');expLabel.textContent='Against Reference — Bill / Expense Voucher';
 const expChoice=document.createElement('select');expChoice.id='am-vendor-expense-choice';expChoice.setAttribute('aria-label','Select vendor expense voucher');expChoice.style.cssText='width:100%;min-height:34px;border:1px solid #aac2d7;border-radius:5px;padding:5px;background:white';
 const expInfo=document.createElement('div');expInfo.id='am-vendor-expense-info';expInfo.setAttribute('role','status');expInfo.style.cssText='font-size:12px;margin-top:7px;color:#345f7c';
 const expFlag=document.createElement('input');expFlag.type='hidden';expFlag.name='am_vendor_expense_ref';expFlag.value='1';expFlag.disabled=true;
 expLabel.append(expChoice);expensePanel.append(expLabel,expInfo,expFlag);billSlot.prepend(expensePanel);
 let expenseKey='',expenseVendor='',expenseSync=false;
 const expenseMoney=n=>Number(n||0).toLocaleString('en-IN',{style:'currency',currency:'INR'});
 function vendorExpenses(id){return allSources.filter(s=>s.type==='EXPENSE_VOUCHER'&&String(s.vendor_id)===String(id)&&!Number(s.staff_id)&&Number(s.outstanding)>0.009).sort((a,b)=>String(a.bill_date).localeCompare(String(b.bill_date))||a.key.localeCompare(b.key));}
 function purchaseExists(id){return allSources.some(s=>['PURCHASE_INVOICE','OSL_JOB'].includes(s.type)&&String(s.vendor_id)===String(id)&&Number(s.outstanding)>0.009);}
 function eligibleExpense(s){return !!s&&!!date.value&&String(s.bill_date)<=date.value;}
 function selectedExpense(){return vendorExpenses(active?.id).find(s=>s.key===expenseKey);}
 function populateExpenses(vendorPayee,against){
   if(!vendorPayee||!against){expenseKey='';expenseVendor='';expensePanel.hidden=true;expFlag.disabled=true;return;}
   const expenses=vendorExpenses(active.id),purchases=purchaseExists(active.id);
   if(expenseVendor!==active.id){expenseKey='';expenseVendor=active.id;}
   if(!expenses.some(s=>s.key===expenseKey&&eligibleExpense(s)))expenseKey='';
   // Default to oldest eligible expense only for vendors without purchase bills.
   if(!expenseKey&&!purchases)expenseKey=expenses.find(eligibleExpense)?.key||'';
   expensePanel.hidden=!expenses.length;expChoice.replaceChildren(new Option(purchases?'Parts / OSL Purchase bills':'Select Expense Voucher',''));
   for(const e of expenses){
     const o=new Option(e.label+' · '+e.bill_date+(eligibleExpense(e)?'':' (after Payment Date)'),e.key);
     o.disabled=!eligibleExpense(e);expChoice.add(o);
   }
   expChoice.value=expenseKey;
   expInfo.textContent=expenseKey?'':(expenses.length&&!purchases?'No expense is eligible on the selected Payment Date.':'Select an Expense Voucher to pay it separately, or use Parts/OSL bills below.');
   expFlag.disabled=!expenseKey;
 }
 function refreshExpense(){
   if(expenseSync||expFlag.disabled)return;
   const e=selectedExpense(),n=Number(amount.value);
   const valid=eligibleExpense(e)&&vendor.value===active?.id&&source.value==='EXPENSE_VOUCHER'&&key.value===expenseKey&&!multi.checked&&Number.isFinite(n)&&n>0&&n<=Number(e.outstanding)+0.0001;
   const due=Number(e?.outstanding||0),allocated=valid?n:0;
   expInfo.textContent=e?'Outstanding '+expenseMoney(due)+' · Allocated '+expenseMoney(allocated)+' · Bill balance '+expenseMoney(Math.max(0,due-allocated)):'Select Expense Voucher.';
   if(e&&n>due)expInfo.textContent+=' — Amount exceeds outstanding.';
   amount.setCustomValidity(valid||!n?'':'Enter amount within the selected Expense Voucher outstanding.');
   save.disabled=!valid;save.textContent=valid?'✓ POST EXPENSE PAYMENT':'COMPLETE EXPENSE ALLOCATION';
   status.textContent='Against Reference · '+(e?.label||'Select Expense Voucher')+' · '+expenseMoney(allocated)+' allocated';
 }
 expChoice.addEventListener('change',()=>{expenseKey=expChoice.value;syncMode();});
 amount.addEventListener('input',refreshExpense);
""")
a="   setModeSource();\n   if(vendorPayee){\n     if(against){"
s=once(s,a,r"""   const previousAmount=amount.value;
   amount.setCustomValidity('');
   populateExpenses(vendorPayee,against);
   expenseSync=true;
   setModeSource();
   if(vendorPayee){
     if(against&&expenseKey){
       if(multi.checked){multi.checked=false;dispatch(multi);}
       source.value='EXPENSE_VOUCHER';dispatch(source);
       key.disabled=false;key.required=true;key.value=expenseKey;dispatch(key);
       const e=selectedExpense();
       amount.value=Number(previousAmount)>0?previousAmount:Number(e.outstanding).toFixed(2);
     }else if(against){""")
a="   if(blocked){save.disabled=true;save.textContent='POSTING LOCKED · '+(active?.group||'SELECT PAYEE');}\n   else{amount.dispatchEvent(new Event('input',{bubbles:true}));}"
s=once(s,a,r"""   expenseSync=false;
   if(blocked){save.disabled=true;save.textContent='POSTING LOCKED · '+(active?.group||'SELECT PAYEE');}
   else{
     if(expFlag.disabled&&Number(previousAmount)>0)amount.value=previousAmount;
     amount.dispatchEvent(new Event('input',{bubbles:true}));
     refreshExpense();
   }""")
a="   active=null;selected.textContent='No payee selected';\n   vendor.value='';staff.value='';customer.value='';"
s=once(s,a,r"""   active=null;selected.textContent='No payee selected';
   expenseKey='';expenseVendor='';expFlag.disabled=true;expensePanel.hidden=true;amount.setCustomValidity('');
   vendor.value='';staff.value='';customer.value='';multiVendor.value='';dispatch(multiVendor);""")
a=" date.addEventListener('change',()=>{if(active&&['NEW_REFERENCE','ADVANCE'].includes(mode.value))refInput.value=referenceNumber();});"
s=once(s,a,r""" date.addEventListener('change',()=>{
   if(active&&['NEW_REFERENCE','ADVANCE'].includes(mode.value))refInput.value=referenceNumber();
   else if(active&&['VENDOR','OSL_VENDOR'].includes(active.kind)&&mode.value==='AGAINST'&&vendorExpenses(active.id).length){
     if(expenseKey||!purchaseExists(active.id))syncMode();else populateExpenses(true,true);
   }
 });""")
a="   if(mode.value==='AGAINST'&&!multi.checked){e.preventDefault();e.stopImmediatePropagation();status.textContent='Choose at least one outstanding bill.';return;}"
s=once(s,a,r"""   if(mode.value==='AGAINST'&&!expFlag.disabled){
     refreshExpense();
     if(save.disabled){e.preventDefault();e.stopImmediatePropagation();return;}
     if(!window.confirm('Post '+expenseMoney(amount.value)+' against '+selectedExpense().label+'?')){e.preventDefault();e.stopImmediatePropagation();}
     return;
   }
   if(mode.value==='AGAINST'&&!multi.checked){e.preventDefault();e.stopImmediatePropagation();status.textContent='Choose at least one outstanding bill.';return;}""")
# preserve selected vendor and expense on deep link and after validation.
a=" status.textContent='Select a payee to view available payment references.';"
s=once(s,a,a+r"""
 const preset=window.AM_PAYMENT_PRESET||{};
 const wanted=preset.vendorExpense||(preset.source==='EXPENSE_VOUCHER'&&preset.id?'EXPENSE_VOUCHER::'+preset.id:'');
 const presetExpense=allSources.find(s=>s.key===wanted&&Number(s.vendor_id)>0&&!Number(s.staff_id));
 const presetVendor=entries.find(e=>e.kind==='VENDOR'&&e.id===String(presetExpense?.vendor_id||preset.vendorId||''));
 if(presetExpense&&presetVendor){
   mode.value='AGAINST';expenseVendor=presetVendor.id;expenseKey=presetExpense.key;choose(presetVendor);
 }
""")
# Prior debit usage remains available only for existing multi purchase/OSL settlements.
a="  const active=()=>mode.value==='AGAINST'&&vendor.value;"
s=once(s,a,"  const active=()=>mode.value==='AGAINST'&&vendor.value&&$('source-type')?.value!=='EXPENSE_VOUCHER';")
a="  vendor.addEventListener('change',render);\n  mode.addEventListener('change',render);"
s=once(s,a,a+"\n  $('source-type')?.addEventListener('change',render);")
src[view]=s
with tempfile.TemporaryDirectory() as d:
 for i,(p,s) in enumerate(src.items()):
  t=Path(d)/(str(i)+'-'+Path(p).name);t.write_bytes(s.encode('utf8','surrogateescape'))
  if p.endswith('.blade.php'):
   compiled=Path(d)/(str(i)+'.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
   if shutil.which('node'):
    for script in ['am226-vendor-only-inline','am237-unified-script','am238-debit-script']:
     f=Path(d)/(script+'.js');f.write_text(s.split('<script id="'+script+'">',1)[1].split('</script>',1)[0]);subprocess.run(['node','--check',str(f)],check=True)
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('VENDOR_EXPENSE_REFERENCE_PREFLIGHT_PASS')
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
  assert (root/p).read_bytes()==old[p],'Concurrent source modification'
  write(p,s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
except BaseException:
 for p,b in old.items():write(p,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('VENDOR_EXPENSE_REFERENCE_ROLLED_BACK');raise
print('VENDOR_EXPENSE_REFERENCE_INSTALLED_VERIFIED_NO_REAL_PAYMENT_POSTED')

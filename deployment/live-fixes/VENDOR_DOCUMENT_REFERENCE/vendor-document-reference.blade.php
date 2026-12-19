{{-- AM_VENDOR_DOCUMENT_REFERENCE_V1: no new cash for an existing debit. --}}
@php
$amRefSources=$amVendorDebitSources ?? [];
@endphp
<div id="am-doc-reference" style="margin:12px 0;padding:12px;border:1px solid #ccd8e4;border-radius:7px;background:#f8fafc">
    <strong>Bill-wise Adjustment</strong>
    <div style="display:flex;flex-wrap:wrap;align-items:end;gap:12px;margin-top:6px">
        <label style="flex:1;min-width:240px">Reference Type / Existing Payment
            <select name="am_match_source" id="am-match-source" style="width:100%">
                <option value="">New Reference / Keep Unpaid</option>
            </select>
        </label>
        <label style="min-width:150px">Adjustment Amount ₹
            <input name="am_match_amount" type="number" min="0.01" step="0.01" id="am-match-amount" value="{{ old('am_match_amount') }}" disabled>
        </label>
        <div style="min-width:155px"><small>Reference balance after adjustment</small><div id="am-match-left" style="font-weight:700">—</div></div>
    </div>
    <input type="hidden" name="am_match_key" value="{{ old('am_match_key', (string)\Illuminate\Support\Str::uuid()) }}">
    <small id="am-match-hint">Select the vendor to view available original payments. No new Cash / Bank payment will be created.</small>
    @error('am_match_source')<div style="color:#a21b1b">{{ $message }}</div>@enderror
    @error('am_match_amount')<div style="color:#a21b1b">{{ $message }}</div>@enderror
</div>
<script>
(function(){
 const box=document.getElementById('am-doc-reference'),form=box.closest('form');
 const vendor=form.querySelector('[name="vendor_id"]'), ref=box.querySelector('#am-match-source'), amount=box.querySelector('#am-match-amount');
 const hint=box.querySelector('#am-match-hint'),left=box.querySelector('#am-match-left');
 const payNow=form.querySelector('[name="pay_now"]'),staff=form.querySelector('[name="staff_id"]');
 const rows=@json($amRefSources),old=String(@json(old('am_match_source','')));
 let previousVendor=null;
 function choice(){
    return rows.find(x=>String(x.voucher_id)===ref.value && String(x.vendor_id)===String(vendor.value));
 }
 function refresh(){
    const s=choice(), active=!!s;
    amount.disabled=!active; amount.required=active;
    if(active){
       amount.max=Number(s.available).toFixed(2);
       const a=Number(amount.value||0), balance=Number(s.available)-a;
       left.textContent='₹'+balance.toFixed(2);
       amount.setCustomValidity(a>Number(s.available) ? 'Amount exceeds the available reference balance.' : '');
       hint.textContent='Against Reference · '+s.reference+' · Available ₹'+Number(s.available).toFixed(2)+' · No new cash payment.';
       if(payNow && payNow.checked){payNow.checked=false;payNow.dispatchEvent(new Event('change',{bubbles:true}));}
       if(payNow)payNow.disabled=true;
    } else {
       amount.value='';amount.setCustomValidity('');left.textContent='—';
       if(payNow)payNow.disabled=false;
       hint.textContent='Select an available existing payment to adjust. Leave blank to save unpaid.';
    }
 }
 function load(){
    const vendorId=String(vendor.value);
    if(previousVendor===vendorId)return;
    const preserve=previousVendor===null?old:'';
    previousVendor=vendorId;
    const priorAmount=amount.value;
    ref.replaceChildren(new Option('New Reference / Keep Unpaid',''));
    rows.filter(x=>String(x.vendor_id)===vendorId).forEach(x=>{
       const label='Against Reference · '+x.reference+' · ₹'+Number(x.available).toFixed(2);
       ref.add(new Option(label,String(x.voucher_id)));
    });
    ref.value=preserve;
    if(!ref.value)ref.value='';
    if(ref.value)amount.value=priorAmount;
    refresh();
    if(ref.options.length===1)hint.textContent=vendorId?'No unused vendor payment references available.':'Select a vendor first.';
 }
 vendor.addEventListener('change',load);
 ref.addEventListener('change',()=>{amount.value='';refresh();if(!amount.disabled)amount.focus();});
 amount.addEventListener('input',refresh);
 form.addEventListener('submit',e=>{
   if(ref.value && staff && staff.value){e.preventDefault();alert('Select Vendor only, not Staff, for this vendor payment adjustment.');}
 });
 load();
})();
</script>

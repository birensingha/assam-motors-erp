@extends('layouts.erp')
@section('title','Direct OSL Sales Invoice — Assam Motors')
@section('content')
<style>
.dosl{max-width:1500px;margin:auto;color:#163b60;font-size:12px}.dosl h1{font-size:20px;margin:0}.dosl h2{font-size:14px;margin:0 0 10px}.dosl-card{background:#fff;border:1px solid #d4e0ec;border-radius:8px;margin:10px 0;padding:12px}.dosl-head{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap}.dosl-fields{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.dosl label{display:flex;flex-direction:column;gap:4px;font-weight:600;min-width:0}.dosl input,.dosl select,.dosl textarea{min-width:0;width:100%;box-sizing:border-box;border:1px solid #b8cddd;border-radius:5px;background:white;color:#163b60;padding:6px 8px;font:inherit;height:34px}.dosl textarea{height:65px}.dosl-scroll{overflow:auto}.dosl-table{width:100%;min-width:940px;border-collapse:collapse}.dosl-table th{background:#173c64;color:white;padding:7px;text-align:left;white-space:nowrap}.dosl-table td{padding:4px;border-bottom:1px solid #dce5ee;vertical-align:middle}.dosl-table td:first-child{width:30px}.dosl-table td:nth-child(2){min-width:230px}.dosl-table td:nth-child(3){width:76px}.dosl-table td:nth-child(4){width:65px}.dosl-table td:nth-child(5){width:90px}.dosl-table td:nth-child(6){width:70px}.dosl-table td:nth-child(8){width:65px}.dosl-number{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}.dosl-btn{display:inline-flex;align-items:center;justify-content:center;min-height:34px;border:0;border-radius:5px;background:#174c83;color:#fff;padding:7px 12px;font-weight:700;cursor:pointer;text-decoration:none}.dosl-btn[disabled]{opacity:.55;cursor:not-allowed}.dosl-btn.light{background:#eef5fb;color:#174c83;border:1px solid #c6d7e7}.dosl-btn.red{background:#a33434}.dosl-foot{display:grid;grid-template-columns:1fr 300px;gap:16px}.dosl-totals div{display:flex;justify-content:space-between;padding:8px;border-bottom:1px solid #dce5ee}.dosl-totals div:last-child{background:#e5f3ec;color:#185638;font-size:16px;font-weight:700}.dosl-notice{background:#fff8e8;border:1px solid #e0cca0;padding:9px;margin:8px 0;border-radius:5px}.dosl-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:10px}@media(max-width:800px){.dosl-fields{grid-template-columns:repeat(2,minmax(0,1fr))}.dosl-foot{grid-template-columns:1fr}}
</style>
<div class="dosl">
<div class="dosl-card dosl-head"><div><h1>Direct OSL Sales Invoice</h1><small>Without Job Card · manual vehicle information · no inventory issue</small></div><a class="dosl-btn light" href="{{ route('erp.sales-register.index') }}">Sales Register</a></div>
@if(!$postingEnabled)<div class="dosl-notice">Preview only — invoice posting is locked until accounting and tax integration verification is complete.</div>@endif
@if($errors->any())<div class="dosl-notice">{{ $errors->first() }}</div>@endif
<form id="dosl-form" method="post" @if($postingEnabled) action="{{ route('erp.direct-osl-sales.store') }}" @endif>
@csrf
<input type="hidden" name="request_key" value="{{ old('request_key',$requestKey) }}">
<div class="dosl-card"><h2>Customer &amp; Invoice Details</h2>
<div class="dosl-fields">
<label>Customer Master *<select name="customer_id" required><option value="">Select Customer</option>@foreach($customers as $c)<option value="{{ $c->id }}" @selected((string)old('customer_id')===(string)$c->id)>{{ $c->name }} · {{ $c->phone ?: $c->customer_code }}</option>@endforeach</select></label>
<label>Invoice Date *<input type="date" name="invoice_date" required value="{{ old('invoice_date',now('Asia/Kolkata')->toDateString()) }}" max="{{ now('Asia/Kolkata')->toDateString() }}"></label>
<label>Place of Supply *<select name="place_of_supply" required><option value="">Confirm State</option>@foreach($states as $code=>$state)<option value="{{ $code }}" @selected((string)old('place_of_supply','18')===(string)$code)>{{ $code }} — {{ $state }}</option>@endforeach</select></label>
</div></div>
<div class="dosl-card"><h2>Vehicle Details — Manual Entry</h2>
<div class="dosl-fields">
<label>Registration No. *<input name="vehicle_reg_no" maxlength="40" required value="{{ old('vehicle_reg_no') }}" placeholder="Registration number"></label>
<label>Make<input name="vehicle_make" maxlength="100" value="{{ old('vehicle_make') }}"></label>
<label>Model<input name="vehicle_model" maxlength="100" value="{{ old('vehicle_model') }}"></label>
<label>Variant<input name="vehicle_variant" maxlength="100" value="{{ old('vehicle_variant') }}"></label>
<label>Kilometer (Optional)<input name="odometer_km" type="number" min="0" max="9999999" step="1" value="{{ old('odometer_km') }}"></label>
</div></div>
<div class="dosl-card"><div class="dosl-head"><h2>OSL Service Lines</h2><button type="button" class="dosl-btn" id="dosl-add">+ Add OSL Line</button></div>
<div class="dosl-scroll"><table class="dosl-table"><thead><tr><th>SL</th><th>OSL Service / Master</th><th>SAC</th><th>Qty</th><th>Rate ₹</th><th>Disc %</th><th>Taxable ₹</th><th>GST %</th><th>GST ₹</th><th>Final ₹</th><th></th></tr></thead><tbody id="dosl-lines"></tbody></table></div></div>
<div class="dosl-card dosl-foot"><label>Narration / Notes<textarea name="narration" maxlength="500">{{ old('narration') }}</textarea></label><div class="dosl-totals">
<div><span>Taxable Amount</span><strong id="dosl-net">0.00</strong></div>
<div><span>GST Amount</span><strong id="dosl-tax">0.00</strong></div>
<div><span>Round Off</span><strong id="dosl-round">0.00</strong></div>
<div><span>Grand Total ₹</span><strong id="dosl-grand">0.00</strong></div></div></div>
<div class="dosl-card"><label style="display:flex;flex-direction:row;align-items:center;gap:8px"><input type="checkbox" name="confirmed_tax" value="1" required style="width:16px;height:16px" @checked(old('confirmed_tax'))> Confirm customer GST details and place of supply are correct.</label></div>
<div class="dosl-actions"><a href="{{ route('erp.sales-register.index') }}" class="dosl-btn light">Cancel</a><button class="dosl-btn" id="dosl-save" type="submit" @disabled(!$postingEnabled)>Save &amp; Generate Invoice</button></div>
</form></div>
<template id="dosl-template"><tr>
<td data-sl></td><td><select name="items[ROW][osl_master_id]" data-master required><option value="">Select OSL Service</option>@foreach($services as $s)<option value="{{ $s->id }}" data-sac="{{ $s->sac_code }}" data-gst="{{ $s->gst_percent }}">{{ $s->osl_code }} · {{ $s->osl_name }}</option>@endforeach</select></td>
<td data-sac></td><td><input name="items[ROW][qty]" data-qty type="number" min="0.001" step="0.001" value="1" required></td>
<td><input name="items[ROW][rate]" data-rate type="number" min="0.01" step="0.01" required></td>
<td><input name="items[ROW][discount_percent]" data-disc type="number" min="0" max="100" step="0.01" value="0" required></td>
<td class="dosl-number" data-net></td><td class="dosl-number" data-taxpct></td><td class="dosl-number" data-tax></td><td class="dosl-number" data-total></td><td><button class="dosl-btn red" type="button" data-remove>×</button></td></tr></template>
<script>
(()=>{'use strict';
const body=document.getElementById('dosl-lines'),template=document.getElementById('dosl-template'),form=document.getElementById('dosl-form');
const enabled=@json($postingEnabled),saved=@json(old('items',[]));
let counter=0;
const round=n=>Math.round((n+Number.EPSILON)*100)/100;
const money=n=>Number(n).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
function calc(){
let net=0,tax=0;
[...body.rows].forEach((r,i)=>{const q=s=>r.querySelector(s),o=q('[data-master]').selectedOptions[0],pct=Number(o?.dataset.gst||0);
const gross=round(Number(q('[data-qty]').value||0)*Number(q('[data-rate]').value||0)),d=round(gross*Number(q('[data-disc]').value||0)/100),n=round(gross-d),g=round(n*pct/100);
q('[data-sl]').textContent=i+1;q('[data-sac]').textContent=o?.dataset.sac||'—';q('[data-taxpct]').textContent=pct.toFixed(2);
q('[data-net]').textContent=money(n);q('[data-tax]').textContent=money(g);q('[data-total]').textContent=money(n+g);net=round(net+n);tax=round(tax+g);
});const pre=round(net+tax),grand=Math.floor(pre+0.5);
for(const [id,n] of Object.entries({net,tax,round:round(grand-pre),grand}))document.getElementById('dosl-'+id).textContent=money(n);
}
function add(values={}){
if(body.rows.length>=40)return;const r=template.content.firstElementChild.cloneNode(true);r.querySelectorAll('[name]').forEach(el=>el.name=el.name.replace('ROW',counter));counter++;
for(const [key,selector] of Object.entries({osl_master_id:'[data-master]',qty:'[data-qty]',rate:'[data-rate]',discount_percent:'[data-disc]'})){if(values[key]!==undefined)r.querySelector(selector).value=values[key]}
r.querySelector('[data-remove]').onclick=()=>{if(body.rows.length>1){r.remove();calc()}};body.append(r);calc();
}
body.addEventListener('input',calc);body.addEventListener('change',calc);document.getElementById('dosl-add').onclick=()=>add();
form.addEventListener('submit',e=>{if(!enabled){e.preventDefault();return}if(!confirm('Post direct OSL invoice to Customer Ledger?'))e.preventDefault();else document.getElementById('dosl-save').disabled=true});
const rows=Object.values(saved);if(rows.length)rows.forEach(add);else add();
})();
</script>
@endsection

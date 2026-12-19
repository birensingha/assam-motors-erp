@extends('layouts.erp')
@section('title','Website PDI Pricing — Assam Motors')
@section('topbar_title','Website Service Pricing')
@section('content')
<div class="page-head"><div><h1>Website Service Pricing</h1><p>Manage PDI website bookings. Existing confirmed bookings retain their original amount.</p></div><a class="btn" href="{{ route('erp.configuration') }}">Back to Configuration</a></div>
@if(session('status'))<div role="status" style="padding:12px;background:#edf9f0;color:#175c38;margin-bottom:12px;border-radius:6px">{{ session('status') }}</div>@endif
@if($errors->any())<div role="alert" style="padding:12px;background:#fff0f0;color:#9b2424;margin-bottom:12px;border-radius:6px">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div style="max-width:810px;background:#fff;border:1px solid #dce2e9;padding:20px;border-radius:10px">
<h2 style="font-size:18px;margin-top:0">Pre-Delivery Inspection (PDI)</h2>
<form method="post" action="{{ route('erp.website-pdi-pricing.update') }}" id="pdiPricingForm">
@csrf
<input type="hidden" name="revision" value="{{ $rate['revision'] }}">
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;align-items:end">
<label style="display:grid;gap:6px;font-weight:600">Regular price (₹)<input required type="number" step=".01" min="1" max="1000000" name="regular_price" id="pdiRegular" value="{{ old('regular_price',number_format($rate['regular_paise']/100,2,'.','')) }}" style="padding:9px;border:1px solid #bbc5d3;border-radius:5px;width:100%"></label>
<label style="display:grid;gap:6px;font-weight:600">Discount (%)<input required type="number" step=".01" min="0" max="99.99" name="discount" id="pdiDiscount" value="{{ old('discount',number_format($rate['discount_bps']/100,2,'.','')) }}" style="padding:9px;border:1px solid #bbc5d3;border-radius:5px;width:100%"></label>
<label style="display:grid;gap:6px;font-weight:600">Website offer<select id="pdiOffer" name="offer_enabled" style="padding:9px;border:1px solid #bbc5d3;border-radius:5px"><option value="1" @selected((string)old('offer_enabled',$rate['offer_enabled']?'1':'0')==='1')>Enabled</option><option value="0" @selected((string)old('offer_enabled',$rate['offer_enabled']?'1':'0')==='0')>Disabled</option></select></label>
</div>
<div style="margin:18px 0;padding:16px;background:#edf5ff;border-radius:7px;display:flex;justify-content:space-between;align-items:center"><span>Final customer booking price<br><small>Website display and booking payable amount</small></span><strong id="pdiPayable" aria-live="polite" style="font-size:26px;color:#174783">₹{{ number_format($rate['payable_paise']/100,2) }}</strong></div>
<div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><button class="btn btn-primary" type="submit">Save Website Pricing</button><a href="{{ url('/legacy/index.html?book=pdi') }}" target="_blank" rel="noopener">Open website PDI booking ↗</a></div>
<small style="display:block;color:#5b6575;margin-top:12px">Website booking price is the final customer amount, not the ERP ROT/Labour Master base rate. Existing booking values and GST settings are not modified.</small>
</form>
</div>
@if(!empty($rate['history']))
<div style="max-width:810px;margin-top:18px;background:#fff;border:1px solid #dce2e9;padding:16px;border-radius:10px"><h3>Pricing change history</h3>
<div style="overflow:auto"><table style="width:100%;text-align:left;font-size:13px"><thead><tr><th>Changed (UTC)</th><th>Admin ID</th><th>Old payable</th><th>New payable</th></tr></thead><tbody>
@foreach(array_reverse($rate['history']) as $entry)<tr><td>{{ $entry['changed_at'] }}</td><td>{{ $entry['admin_id'] }}</td><td>₹{{ number_format($entry['before']['payable_paise']/100,2) }}</td><td>₹{{ number_format($entry['after']['payable_paise']/100,2) }}</td></tr>@endforeach
</tbody></table></div></div>
@endif
<script>
(function(){const f=document.getElementById('pdiPricingForm');if(!f)return;const update=()=>{const r=Math.round(Number(document.getElementById('pdiRegular').value)*100);const d=document.getElementById('pdiOffer').value==='1'?Math.round(Number(document.getElementById('pdiDiscount').value)*100):0;const amt=Math.floor((r*(10000-d)+5000)/10000);document.getElementById('pdiPayable').textContent=Number.isFinite(amt)&&amt>0?'₹'+(amt/100).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2}):'—';};f.addEventListener('input',update);update();})();
</script>
@endsection

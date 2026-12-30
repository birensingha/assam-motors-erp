{{-- AM297_PURCHASE_BILL_ALLOCATION --}}
@extends('layouts.erp')
@section('content')
<div class="page-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <div><h1 style="margin:0">Bill Allocation · Purchase</h1><p style="margin:4px 0;color:#64748b">Allocate existing Vendor Advance / On Account / New Reference payments to this bill. No new Cash / Bank payment.</p></div>
    <a class="btn" href="{{ route('erp.purchases.show',$bill['id']) }}">← Back to Purchase</a>
</div>
<div class="card" style="padding:18px;margin:14px 0">
    <h2 style="margin-top:0">Purchase Bill Details</h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
        <div><small>Bill No.</small><div><strong>{{ $bill['bill_no'] }}</strong></div></div>
        <div><small>Bill Type</small><div><strong>{{ $bill['type']==='OSL'?'Outside Labour':'Parts Purchase' }}</strong></div></div>
        <div><small>Vendor</small><div><strong>{{ $bill['vendor_name'] }}</strong></div><small>{{ $bill['vendor_code'] }}</small></div>
        <div><small>Purchase Date</small><div><strong>{{ $bill['purchase_date'] ?: '—' }}</strong></div></div>
        <div><small>Supplier Invoice</small><div><strong>{{ $bill['supplier_invoice'] ?: '—' }}</strong></div></div>
        <div><small>Job Card / Vehicle</small><div><strong>{{ $bill['job_no'] ?: '—' }} {{ $bill['vehicle_reg_no'] ? ' / '.$bill['vehicle_reg_no'] : '' }}</strong></div></div>
    </div>
    <hr>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px">
        <div><small>Bill Total</small><div><strong>₹{{ number_format($bill['total'],2) }}</strong></div></div>
        <div><small>Returns / Credit Notes</small><div><strong>₹{{ number_format($bill['returns'],2) }}</strong></div></div>
        <div><small>Already Paid / Allocated</small><div><strong>₹{{ number_format($bill['direct_paid']+$bill['allocated'],2) }}</strong></div></div>
        <div><small>Outstanding</small><div style="font-size:1.3rem;font-weight:800;color:#0b5b89">₹{{ number_format($bill['outstanding'],2) }}</div></div>
    </div>
</div>
@if(count($currentAllocations))
<div class="card" style="padding:18px;margin:14px 0">
    <h2 style="margin-top:0">Existing Bill Allocations</h2>
    <div style="overflow:auto"><table style="width:100%;border-collapse:collapse">
        <thead><tr><th style="text-align:left;padding:8px">Voucher</th><th style="text-align:right;padding:8px">Bill Amount</th><th style="text-align:left;padding:8px">Source</th><th style="text-align:left;padding:8px">Note</th></tr></thead>
        <tbody>@foreach($currentAllocations as $a)
            <tr style="border-top:1px solid #e2e8f0"><td style="padding:8px"><a href="{{ route('erp.payments.show',$a['id']) }}">{{ $a['voucher_no'] }}</a></td><td style="padding:8px;text-align:right">₹{{ number_format($a['amount'],2) }}</td><td style="padding:8px">{{ $a['source_payments'] }}</td><td style="padding:8px">{{ $a['notes'] }}</td></tr>
        @endforeach</tbody>
    </table></div>
</div>
@endif
<div class="card" style="padding:18px;margin:14px 0">
    <h2 style="margin-top:0">Allocate Existing Vendor Payment</h2>
    @if($bill['outstanding']<0.01)
        <p>This bill is already fully settled. There is no outstanding amount to allocate.</p>
    @elseif(!count($amVendorDebitSources))
        <p>No unused Advance / On Account / New Reference balance is currently available for this vendor.</p>
    @else
        <form id="am298-purchase-allocation" data-max="{{ $bill['outstanding'] }}" method="POST" action="{{ route('erp.vendor-bill-allocation.purchase.save',$bill['id']) }}">
            @csrf
            <input type="hidden" name="vendor_id" value="{{ $bill['vendor_id'] }}">
            @include('finance.vendor-document-reference')
            <label style="display:block;margin:12px 0"><span style="font-weight:700">Allocation Note (optional)</span><textarea name="reason" rows="2" maxlength="1000" style="width:100%;margin-top:5px" placeholder="e.g. Old advance adjusted against this supplier invoice">{{ old('reason') }}</textarea></label>
            <p style="color:#64748b;font-size:.9rem">Select more than one earlier payment and use full or partial balances. The total cannot exceed this bill's outstanding amount. Original payment date and amount remain unchanged.</p>
            <button type="submit" class="btn primary">Allocate Selected Payment(s)</button>
        </form>
        <script>
        (function(){const f=document.getElementById('am298-purchase-allocation');if(!f)return;f.addEventListener('submit',e=>{const t=f.querySelector('#am-match-total')?.textContent||'0';const n=Number(t.replace(/[^0-9.]/g,''))||0;const max=Number(f.dataset.max||0);if(n>max+0.009){e.preventDefault();alert('Selected payment total cannot exceed this Purchase Bill outstanding of ₹'+max.toFixed(2)+'.');}});})();
        </script>
    @endif
    @error('am_match_source')<p style="color:#b91c1c">{{ $message }}</p>@enderror
    @error('am_matches')<p style="color:#b91c1c">{{ $message }}</p>@enderror
    @error('allocations')<p style="color:#b91c1c">{{ $message }}</p>@enderror
</div>
@endsection
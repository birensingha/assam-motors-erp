{{-- AM297_PAYMENT_BILL_ALLOCATION --}}
@extends('layouts.erp')
@section('content')
<div class="page-head" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <div><h1 style="margin:0">Bill Allocation · Payment Voucher</h1><p style="margin:4px 0;color:#64748b">Open a posted payment and allocate or re-allocate its balance against Parts / OSL bills.</p></div>
    <a class="btn" href="{{ route('erp.payments.show',$payment['id']) }}">← Back to Payment</a>
</div>
<div class="card" style="padding:18px;margin:14px 0">
    <h2 style="margin-top:0">Existing Payment Details</h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px">
        <div><small>Voucher No.</small><div><strong>{{ $payment['voucher_no'] }}</strong></div></div>
        <div><small>Payment Date</small><div><strong>{{ $payment['payment_date'] }}</strong></div></div>
        <div><small>Vendor</small><div><strong>{{ $payment['payee_name'] }}</strong></div></div>
        <div><small>Payment Mode</small><div><strong>{{ $payment['payment_mode'] }}</strong></div></div>
        <div><small>Original Amount</small><div><strong>₹{{ number_format((float)$payment['amount'],2) }}</strong></div></div>
        <div><small>Allocation Mode</small><div><strong>{{ str_replace('_',' ',$mode) }}</strong></div></div>
    </div>
    <p style="margin:12px 0 0;color:#0b5b89;font-weight:700">Bill allocation changes never create a second Cash / Bank payment.</p>
</div>
@if(count($currentAllocations))
<div class="card" style="padding:18px;margin:14px 0">
    <h2 style="margin-top:0">Current Bill Allocation</h2>
    <div style="overflow:auto"><table style="width:100%;border-collapse:collapse">
        <thead><tr><th style="text-align:left;padding:8px">Purchase Bill</th><th style="text-align:right;padding:8px">Allocated</th></tr></thead>
        <tbody>@foreach($currentAllocations as $a)
            <tr style="border-top:1px solid #e2e8f0"><td style="padding:8px">{{ $a['label'] }}</td><td style="padding:8px;text-align:right">₹{{ number_format($a['amount'],2) }}</td></tr>
        @endforeach</tbody>
    </table></div>
</div>
@endif
@if(count($sourceUses))
<div class="card" style="padding:18px;margin:14px 0">
    <h2 style="margin-top:0">This Payment Already Used Against Bills</h2>
    <p style="color:#64748b">To change an earlier adjustment, open its zero-cash allocation voucher and use the existing audited Void action first. This restores the unused balance of the original payment.</p>
    @foreach($sourceUses as $use)
        <div style="padding:10px 0;border-top:1px solid #e2e8f0"><a href="{{ route('erp.payments.show',$use['settlement_id']) }}"><strong>{{ $use['voucher_no'] }}</strong></a> · ₹{{ number_format($use['amount'],2) }}<div style="font-size:.9rem;color:#64748b">{{ implode(', ',$use['bill_refs']) }}</div></div>
    @endforeach
</div>
@endif
@if($mode==='DEBIT_SOURCE')
<div class="card" style="padding:18px;margin:14px 0">
    <h2 style="margin-top:0">Allocate This Existing Payment Reference</h2>
    <p>Available unallocated balance: <strong>₹{{ number_format($availableAmount,2) }}</strong></p>
    @if($availableAmount<0.01)
        <p>This payment reference has no unused balance remaining. Review the allocations listed above.</p>
    @elseif(!count($bills))
        <p>No outstanding Parts / OSL bills are currently available for this vendor.</p>
    @else
        <form id="am297-payment-allocation" method="POST" action="{{ route('erp.vendor-bill-allocation.payment.save',$payment['id']) }}" data-mode="DEBIT_SOURCE" data-available="{{ $availableAmount }}">
            @csrf
            <input type="hidden" name="am_match_source" value="{{ $payment['id'] }}">
            <input type="hidden" name="am_match_amount" id="am297-match-amount" value="">
            <input type="hidden" name="am_match_key" value="{{ $requestKey }}">
            <div style="overflow:auto"><table style="width:100%;border-collapse:collapse">
                <thead><tr><th style="text-align:left;padding:8px">Outstanding Purchase Bill</th><th style="text-align:right;padding:8px">Bill Outstanding</th><th style="text-align:right;padding:8px">Allocate Now</th></tr></thead>
                <tbody>@foreach($bills as $i=>$bill)
                    <tr style="border-top:1px solid #e2e8f0">
                        <td style="padding:8px"><strong>{{ $bill['label'] }}</strong><br><small>{{ $bill['job_no']??'' }} {{ $bill['vehicle_reg_no']??'' }}</small><input type="hidden" name="bill_allocations[{{ $i }}][ref]" value="{{ $bill['ref'] }}"></td>
                        <td style="padding:8px;text-align:right">₹{{ number_format((float)$bill['outstanding'],2) }}</td>
                        <td style="padding:8px;text-align:right"><input class="am297-bill-amount" type="number" name="bill_allocations[{{ $i }}][amount]" min="0" max="{{ number_format((float)$bill['outstanding'],2,'.','') }}" step="0.01" value="{{ old('bill_allocations.'.$i.'.amount','') }}" data-max="{{ $bill['outstanding'] }}" style="width:145px;text-align:right"></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px;background:#eff6ff;border-radius:8px;margin:12px 0"><strong>Total Allocation</strong><strong id="am297-total">₹0.00</strong><span>Remaining available: <strong id="am297-remaining">₹{{ number_format($availableAmount,2) }}</strong></span></div>
            <button id="am297-submit" type="submit" class="btn primary" disabled>Allocate Existing Payment · No New Cash</button>
        </form>
    @endif
</div>
@elseif($mode==='CASH_PAYMENT')
<div class="card" style="padding:18px;margin:14px 0">
    <h2 style="margin-top:0">Re-allocate This Posted Payment</h2>
    <p>Original payment amount: <strong>₹{{ number_format($availableAmount,2) }}</strong>. Existing allocations are pre-filled; move them to another outstanding bill or split across multiple bills.</p>
    @if(!count($bills))
        <p>No outstanding Purchase Bills are available for this vendor.</p>
    @else
        <form id="am297-payment-allocation" method="POST" action="{{ route('erp.vendor-bill-allocation.payment.save',$payment['id']) }}" data-mode="CASH_PAYMENT" data-available="{{ $availableAmount }}" data-can-clear="{{ count($currentAllocations)?'1':'0' }}">
            @csrf
            <div style="overflow:auto"><table style="width:100%;border-collapse:collapse">
                <thead><tr><th style="text-align:left;padding:8px">Purchase Bill</th><th style="text-align:right;padding:8px">Outstanding incl. current allocation</th><th style="text-align:right;padding:8px">Allocate Now</th></tr></thead>
                <tbody>@foreach($bills as $i=>$bill)
                    <tr style="border-top:1px solid #e2e8f0">
                        <td style="padding:8px"><strong>{{ $bill['label'] }}</strong><br><small>{{ $bill['job_no']??'' }} {{ $bill['vehicle_reg_no']??'' }}</small><input type="hidden" name="bill_allocations[{{ $i }}][ref]" value="{{ $bill['ref'] }}"></td>
                        <td style="padding:8px;text-align:right">₹{{ number_format((float)$bill['outstanding'],2) }}</td>
                        <td style="padding:8px;text-align:right"><input class="am297-bill-amount" type="number" name="bill_allocations[{{ $i }}][amount]" min="0" max="{{ number_format((float)$bill['outstanding'],2,'.','') }}" step="0.01" value="{{ old('bill_allocations.'.$i.'.amount',number_format((float)($bill['current_amount']??0),2,'.','')) }}" data-max="{{ $bill['outstanding'] }}" style="width:145px;text-align:right"></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px;background:#eff6ff;border-radius:8px;margin:12px 0"><strong>Total Allocation</strong><strong id="am297-total">₹0.00</strong><span>Unallocated balance: <strong id="am297-remaining">₹{{ number_format($availableAmount,2) }}</strong></span></div>
            <label style="display:block;margin:12px 0"><strong>Reason for changing bill allocation *</strong><textarea name="reason" required minlength="5" maxlength="1000" rows="2" style="width:100%;margin-top:5px" placeholder="e.g. Correcting earlier bill-wise allocation">{{ old('reason') }}</textarea></label>
            <button id="am297-submit" type="submit" class="btn primary">Save Bill Allocation (Original Payment Unchanged)</button>
        </form>
    @endif
</div>
@elseif($mode==='LOCKED_MIXED')
<div class="card" style="padding:18px;margin:14px 0"><h2>Allocation Locked for This Mixed Payment</h2><p>This voucher combines Cash / Bank with an earlier Vendor Debit. Its bill allocation is protected so the original debit-use audit is not broken. Reverse the linked adjustment through the audited Payment Voucher process before reallocating.</p></div>
@elseif($mode==='INTERNAL_ADJUSTMENT')
<div class="card" style="padding:18px;margin:14px 0"><h2>Internal Bill Allocation Voucher</h2><p>This is a ₹0 cash/bank allocation record. It is intentionally not shown as a third payment line in Vendor Ledger. To move this allocation, open the linked bill and reverse this adjustment through the existing audited Void action first.</p></div>
@else
<div class="card" style="padding:18px;margin:14px 0"><h2>Bill Allocation Not Available</h2><p>This voucher type is not a Vendor Purchase / OSL payment reference. Its amount and accounting treatment have not been changed.</p></div>
@endif
@error('bill_allocations')<p style="color:#b91c1c">{{ $message }}</p>@enderror
@error('am_match_source')<p style="color:#b91c1c">{{ $message }}</p>@enderror
@error('am_match_amount')<p style="color:#b91c1c">{{ $message }}</p>@enderror
@error('allocations')<p style="color:#b91c1c">{{ $message }}</p>@enderror
<script>
(function(){
    const form=document.getElementById('am297-payment-allocation');
    if(!form)return;
    const mode=form.dataset.mode,available=Number(form.dataset.available||0);
    const inputs=Array.from(form.querySelectorAll('.am297-bill-amount'));
    const totalNode=document.getElementById('am297-total'),remainingNode=document.getElementById('am297-remaining');
    const submit=document.getElementById('am297-submit'),matchAmount=document.getElementById('am297-match-amount');
    function update(){
        let total=0,invalid=false;
        inputs.forEach(input=>{
            const value=Number(input.value||0),max=Number(input.dataset.max||input.max||0);
            if(value<0||value>max+0.0001)invalid=true;
            total+=Math.max(0,value);
        });
        total=Math.round(total*100)/100;
        const remaining=Math.round((available-total)*100)/100;
        totalNode.textContent='₹'+total.toFixed(2);
        remainingNode.textContent='₹'+remaining.toFixed(2);
        if(matchAmount)matchAmount.value=total.toFixed(2);
        const canClear=form.dataset.canClear==='1';
        submit.disabled=invalid||total>available+0.009||(mode==='DEBIT_SOURCE'&&total<0.01)||(mode==='CASH_PAYMENT'&&total<0.01&&!canClear);
    }
    inputs.forEach(input=>input.addEventListener('input',update));
    form.addEventListener('submit',e=>{
        update();
        if(submit.disabled){e.preventDefault();alert('Please check allocation amounts. They must be within the available payment and each bill outstanding.');}
    });
    update();
})();
</script>
@endsection
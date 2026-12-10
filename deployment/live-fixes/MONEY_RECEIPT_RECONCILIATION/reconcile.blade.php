@extends('layouts.erp')
@section('title','Match Money Receipt · ASSAM MOTORS')
@section('topbar_title','Money Receipt Reconciliation')
@section('content')
<style>
.am-mr-match{max-width:1180px;margin:auto;color:#173c60}
.am-mr-match .head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px}
.am-mr-match h1{font-size:22px;margin:0}.am-mr-match h2{font-size:15px;margin:0 0 10px}
.am-mr-match p{font-size:12px;color:#627b90;margin:5px 0}
.am-mr-match .panel{background:white;border:1px solid #d8e5ef;border-radius:10px;padding:13px;margin:10px 0}
.am-mr-match .stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.am-mr-match .stats small{display:block;font-size:11px;color:#68849a}
.am-mr-match .stats strong{display:block;font-size:20px;margin-top:6px}
.am-mr-match .btn{display:inline-flex;align-items:center;justify-content:center;padding:8px 12px;background:#155a94;color:white;border:1px solid #155a94;border-radius:7px;font-size:12px;font-weight:700;text-decoration:none;cursor:pointer}
.am-mr-match .btn.alt{background:#f3f8fc;color:#155a94;border-color:#c8dceb}
.am-mr-match form{display:flex;flex-wrap:wrap;gap:9px;align-items:end}
.am-mr-match label{display:flex;flex-direction:column;gap:4px;font-size:11px;font-weight:700;min-width:0}
.am-mr-match input:not([type=checkbox]),.am-mr-match select{height:34px;box-sizing:border-box;padding:5px 8px;border:1px solid #bfd3e2;border-radius:6px;max-width:100%;font-size:12px}
.am-mr-match .invoice-choice{flex:2 1 300px}.am-mr-match .reason{flex:1 1 190px}.am-mr-match .money{width:120px}
.am-mr-match label.confirm{flex-direction:row;align-items:center;height:34px;gap:6px;white-space:nowrap}
.am-mr-match input[type=checkbox]{width:14px!important;height:14px!important;min-width:14px!important;min-height:14px!important;padding:0!important;margin:0!important;appearance:auto!important}
.am-mr-match .scroll{overflow-x:auto}.am-mr-match table{width:100%;border-collapse:collapse;font-size:12px}
.am-mr-match th{background:#153d68;color:white;text-align:left;padding:9px;white-space:nowrap}
.am-mr-match td{padding:9px;border-bottom:1px solid #e2ebf2}.am-mr-match .num{text-align:right;white-space:nowrap}
.am-mr-match .notice{border-left:4px solid #c38a2c}.am-mr-match .ok{border-left:4px solid #278358}
@media(max-width:600px){.am-mr-match .stats{grid-template-columns:1fr}.am-mr-match .money{width:100%}}
</style>
<div class="am-mr-match">
 <div class="head"><div><h1>Match Invoice — {{ $p->receipt_no }}</h1><p>{{ $p->customer_name??'Customer' }} · {{ $p->reference_no }} · {{ strtoupper((string)$p->payment_status) }}</p></div><div><a class="btn alt" href="{{ route('erp.money-receipts.show',$p->id) }}">Open Receipt</a> <a class="btn alt" href="{{ route('erp.money-receipts.index') }}">Receipt Register</a></div></div>
 <div class="stats">
  <div class="panel"><small>Original Receipt Amount</small><strong>₹{{ number_format((float)$p->total_amount,2) }}</strong></div>
  <div class="panel"><small>Already Allocated</small><strong>₹{{ number_format((float)$p->allocated_amount,2) }}</strong></div>
  <div class="panel"><small>Available to Match</small><strong>₹{{ number_format($available/100,2) }}</strong></div>
 </div>
 @if(session('success'))<div class="panel ok" role="status">{{ session('success') }}</div>@endif
 @if($errors->any())<div class="panel notice" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
 @if($blocked)<div class="panel notice">{{ $blocked }}</div>
 @elseif($available<=0)<div class="panel ok">This receipt has no remaining unallocated amount.</div>
 @elseif($invoices->isEmpty())<div class="panel notice">No outstanding eligible invoice for this customer{{ $p->job_card_id?' and original Job Card':'' }}. Return after the invoice is issued.</div>
 @else
 <div class="panel">
  <h2>Allocate Existing Receipt Against Invoice</h2>
  <form method="post" action="{{ route('erp.money-receipts.reconcile.post',$p->id) }}" id="am-mr-match-form">
   @csrf
   <input type="hidden" name="expected_allocated" value="{{ $p->allocated_amount }}">
   <input type="hidden" name="expected_due" id="am-mr-expected-due" value="">
   <label class="invoice-choice">Outstanding Invoice
    <select name="invoice_id" id="am-mr-invoice" required>
     <option value="">Select invoice</option>
     @foreach($invoices as $i)
      <option value="{{ $i->id }}" data-due="{{ $i->balance_due }}" @selected((string)old('invoice_id')===(string)$i->id)>{{ $i->invoice_no }} · {{ $i->vehicle_reg_no?:'—' }} · Due ₹{{ number_format((float)$i->balance_due,2) }}</option>
     @endforeach
    </select>
   </label>
   <label>Amount to Match ₹<input class="money" id="am-mr-amount" name="amount" type="number" min="0.01" step="0.01" required value="{{ old('amount') }}"></label>
   <label class="reason">Matching Reason<input name="reason" required minlength="5" maxlength="120" value="{{ old('reason') }}" placeholder="Advance against invoice"></label>
   <label class="confirm"><input type="checkbox" name="confirm" value="1" required> Confirm allocation</label>
   <button class="btn" type="submit">Match Invoice</button>
  </form>
  <p id="am-mr-preview" aria-live="polite">Select an invoice to see the remaining balance.</p>
  <p>Original receipt number, date, payment mode and cash/bank amount remain unchanged. Repeat for another eligible invoice using the remaining credit. No new Money Receipt is created.</p>
 </div>
 @endif
 <div class="panel scroll">
  <h2>Invoice Allocation History</h2>
  <table><thead><tr><th>Matched On</th><th>Invoice</th><th class="num">Allocated ₹</th><th>Status</th><th>Audit / Reason</th></tr></thead><tbody>
  @forelse($history as $a)
   <tr><td>{{ $a->created_at }}</td><td>@if($a->invoice_no)<a href="{{ route('erp.invoices.show',$a->invoice_id) }}">{{ $a->invoice_no }}</a>@else {{ $a->invoice_id }} @endif</td><td class="num">{{ number_format((float)$a->amount,2) }}</td><td>{{ strtoupper((string)$a->status) }}</td><td>{{ $a->match_audit??'Original allocation' }}</td></tr>
  @empty<tr><td colspan="5">No invoice allocation yet.</td></tr>@endforelse
  </tbody></table>
 </div>
</div>
<script>
(function(){
 const form=document.getElementById('am-mr-match-form');if(!form)return;
 const select=document.getElementById('am-mr-invoice'),amount=document.getElementById('am-mr-amount'),due=document.getElementById('am-mr-expected-due'),preview=document.getElementById('am-mr-preview');
 const available={{ $available }};
 const money=n=>(n/100).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
 const update=(fill)=>{
  const outstanding=Math.round(Number(select.selectedOptions[0]?.dataset.due||0)*100);
  due.value=select.value?(outstanding/100).toFixed(2):'';
  const max=Math.min(available,outstanding);
  amount.max=(max/100).toFixed(2);
  if(fill)amount.value=max>0?(max/100).toFixed(2):'';
  const v=Math.round(Number(amount.value||0)*100);
  preview.textContent=select.value?'Invoice balance after match: ₹'+money(Math.max(0,outstanding-v))+' · Remaining receipt credit: ₹'+money(Math.max(0,available-v)):'Select an invoice to see the remaining balance.';
 };
 select.addEventListener('change',()=>update(true));amount.addEventListener('input',()=>update(false));update(!amount.value);
 form.addEventListener('submit',e=>{if(!confirm('Match the existing receipt against this invoice? No new cash receipt will be posted.'))e.preventDefault();});
})();
</script>
@endsection

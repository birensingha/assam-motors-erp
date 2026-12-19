@extends('layouts.erp')
@section('title','Customer Charge Transfer · Assam Motors')
@section('content')
<style>
.ct{max-width:1250px;margin:16px auto;color:#183a5c;font:13px Inter,Arial,sans-serif}.ct *{box-sizing:border-box}.ct h2,.ct h3{margin:0 0 12px}.ct .head{background:#12395f;color:#fff;border-radius:10px;padding:18px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.ct .panel{background:white;border:1px solid #d4e2ec;border-radius:10px;padding:16px;margin:12px 0}.ct .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.ct label{display:block;font-size:11px;font-weight:700;margin-bottom:5px}.ct input,.ct select,.ct textarea{width:100%;padding:9px;border:1px solid #b9cedf;border-radius:6px;font:inherit;color:inherit}.ct .btn{display:inline-block;padding:9px 14px;border-radius:6px;border:1px solid #b9cedf;background:white;color:#153b65;text-decoration:none;font-weight:700;cursor:pointer}.ct .primary{background:#13537a;color:white}.ct table{width:100%;border-collapse:collapse}.ct th,.ct td{padding:9px;text-align:left;border-bottom:1px solid #dce6ee}.ct th{background:#eaf1f8}.ct .num{text-align:right;font-variant-numeric:tabular-nums}.ct .notice{background:#fff6df;border:1px solid #ead5a5;padding:12px;border-radius:7px}.ct small{color:#657d8f}.ct .head small{color:#d1e4f6}.ct .actions{display:flex;gap:8px;justify-content:flex-end;align-items:center}.ct .err{color:#a42a35;background:#fff0f1;padding:12px}.ct .history{overflow:auto}.ct button:disabled{opacity:.45;cursor:not-allowed}@media(max-width:700px){.ct .grid{grid-template-columns:1fr}}
</style>
<div class="ct">
<div class="head"><div><h2>CUSTOMER CHARGE TRANSFER</h2><small>{{ $card->job_no }} · {{ $card->vehicle_reg_no }} · {{ $card->customer_name }}</small></div><a class="btn" href="{{ route('erp.job-cards.show',$card->id) }}">← Back to Job Card</a></div>
<div class="notice"><strong>DRAFT ONLY — Financial posting locked.</strong> Save the proposed journal now. No debit, credit, GST, invoice balance or payment allocation will change until posting integration is enabled. Amounts are an estimate using current labour taxable value and GST rate; final invoice reconciliation and rounding must be verified before posting.</div>
@if(session('success'))<div class="panel">{{ session('success') }}</div>@endif
@if($errors->any())<div class="err">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="panel">
<h3>New Transfer Voucher</h3>
<form method="post" action="{{ route('erp.job-cards.charge-transfer.store',$card->id) }}" id="ct-form">@csrf
<div class="grid">
<div><label>Transfer From · CREDIT</label><input value="{{ $original?->name ?? 'Original Customer identity not verified' }}" readonly></div>
<div><label>Transfer To · DEBIT</label><input id="ct-find" placeholder="Search customer name / code / mobile" autocomplete="off"><select name="to_customer_id" required id="ct-customer" style="margin-top:5px"><option value="">Select customer</option>@foreach($customers as $customer)@if((int)$customer->id!==(int)($original->id??0))<option value="{{ $customer->id }}" @selected((int)old('to_customer_id')===(int)$customer->id)>{{ $customer->name }} · {{ $customer->customer_code }} · {{ $customer->phone }}</option>@endif @endforeach</select></div>
<div><label>Labour / ROT Line</label><select name="labour_id" id="ct-line" required><option value="">Select labour</option>@foreach($labour as $l)<option value="{{ $l->id }}" data-taxable="{{ $quotes[$l->id]['taxable'] }}" data-gst="{{ $quotes[$l->id]['gst'] }}" data-gross="{{ $quotes[$l->id]['gross'] }}" @selected((int)old('labour_id')===(int)$l->id)>{{ $l->rot_code }} · {{ $l->description }} · ₹{{ number_format($quotes[$l->id]['gross'],2) }}</option>@endforeach</select></div>
<div><label>Proposed Transfer (incl. GST)</label><input readonly id="ct-amount" value="0.00"><small id="ct-tax"></small></div>
</div>
<label style="margin-top:12px">Narration / Reason *</label><textarea name="reason" rows="3" minlength="8" maxlength="1000" required placeholder="Reason for transferring payment responsibility">{{ old('reason') }}</textarea>
<h3 style="margin-top:18px">Accounting Preview — Not Posted</h3>
<table><thead><tr><th>Particulars</th><th class="num">Debit ₹</th><th class="num">Credit ₹</th></tr></thead><tbody><tr><td id="ct-debit-name">Select receiving customer</td><td class="num" id="ct-debit">0.00</td><td class="num">—</td></tr><tr><td>{{ $card->customer_name }}</td><td class="num">—</td><td class="num" id="ct-credit">0.00</td></tr></tbody></table>
<div class="actions" style="margin-top:14px"><button class="btn primary" type="submit" @disabled(!$original || $labour->isEmpty())>Save Transfer Draft</button></div>
</form></div>
<div class="panel history"><h3>Transfer Voucher History</h3>
<table><thead><tr><th>Draft No.</th><th>Labour</th><th>Debit Customer</th><th>Credit Customer</th><th class="num">Amount ₹</th><th>Status / Audit</th></tr></thead><tbody>
@forelse($drafts as $d)<tr><td>{{ $d->voucher_no }}<br><small>{{ $d->created_at }}</small></td><td>{{ $d->description }}<br><small>{{ $d->reason }}</small></td><td>{{ $d->to_name }}</td><td>{{ $d->from_name }}</td><td class="num">{{ number_format((float)$d->amount,2) }}</td><td>{{ $d->status }} · {{ $d->created_by }}<br>@if($d->status==='DRAFT')<form method="post" action="{{ route('erp.job-cards.charge-transfer.cancel',[$card->id,$d->id]) }}">@csrf<input name="cancel_reason" required minlength="8" maxlength="1000" placeholder="Cancellation reason"><button class="btn" type="submit">Cancel Draft</button></form>@else<small>{{ $d->cancel_reason }} · {{ $d->cancelled_by }}</small>@endif</td></tr>
@empty<tr><td colspan="6">No transfer drafts yet.</td></tr>@endforelse
</tbody></table></div></div>
<script>
(function(){const l=document.getElementById('ct-line'),c=document.getElementById('ct-customer'),f=document.getElementById('ct-find');
function calc(){const o=l.selectedOptions[0],n=Number(o?.dataset.gross||0).toFixed(2);document.getElementById('ct-amount').value=n;document.getElementById('ct-debit').textContent=n;document.getElementById('ct-credit').textContent=n;document.getElementById('ct-tax').textContent='Taxable ₹'+Number(o?.dataset.taxable||0).toFixed(2)+' + GST ₹'+Number(o?.dataset.gst||0).toFixed(2);document.getElementById('ct-debit-name').textContent=c.value?c.selectedOptions[0].textContent:'Select receiving customer';}
f.addEventListener('input',()=>{const q=f.value.toLowerCase().trim();Array.from(c.options).forEach(o=>{o.hidden=!!o.value&&!o.selected&&!o.textContent.toLowerCase().includes(q);});});l.addEventListener('change',calc);c.addEventListener('change',calc);calc();})();
</script>
@endsection

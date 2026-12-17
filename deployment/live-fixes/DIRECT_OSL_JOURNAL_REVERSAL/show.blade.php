@extends('layouts.erp')
@section('title','Direct OSL Reversal Journal · '.$i->invoice_no)
@section('content')
<div style="max-width:1100px;margin:auto">
<div class="page-head"><div><h1>Direct OSL Reversal Journal</h1><p>{{ $i->invoice_no }} · {{ $i->customer_name }} · {{ $i->vehicle_reg_no }}</p></div><a class="btn" href="{{ route('erp.customer-journals.direct-osl.index') }}">Back to register</a></div>
@if(session('success'))<div class="alert success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert danger">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div class="card section-gap"><p>Reference: AGAINST REFERENCE — {{ $i->invoice_no }}</p><p>Status: {{ strtoupper($i->status) }} · Original ₹{{ number_format((float)$i->grand_total,2) }} · Paid ₹{{ number_format((float)$i->paid_amount,2) }} · Outstanding ₹{{ number_format((float)$i->balance_due,2) }}</p>
<p>Vehicle snapshot: {{ $missingVehicle?'Missing':'Available' }} · Service lines: {{ $missingLines?'Missing':'Available' }}</p></div>
@if($a)
<div class="card section-gap"><h2>Existing Internal Reversal</h2><p>{{ $a->reference_no }} · {{ $a->entry_date }} · ₹{{ number_format((float)$a->amount,2) }}</p><p>{{ $a->reason }}</p><p>GST review: {{ $a->tax_review_status }}. No duplicate reversal permitted. General-ledger posting is not verified.</p></div>
@elseif($canPost)
<div class="card section-gap"><h2>Internal Journal Preview</h2>
<table class="data-table"><thead><tr><th>Particulars</th><th>Debit ₹ (control record)</th><th>Credit ₹ (customer ledger)</th></tr></thead><tbody><tr><td>Direct OSL Recovery Clearing</td><td>{{ number_format((float)$i->grand_total,2) }}</td><td>—</td></tr><tr><td>{{ $i->customer_name }}</td><td>—</td><td>{{ number_format((float)$i->grand_total,2) }}</td></tr></tbody></table>
<p>This posts a customer subledger adjustment with a recovery control record, not a verified general-ledger journal or GST Credit Note. Finance must reconcile the clearing account and GST separately.</p>
<form method="post" action="{{ route('erp.customer-journals.direct-osl.store',$i->id) }}" onsubmit="return confirm('Post full internal reversal against this invoice?')">@csrf
<input type="hidden" name="invoice_no" value="{{ $i->invoice_no }}"><input type="hidden" name="expected_due" value="{{ $i->balance_due }}">
<label>Reason <input name="reason" value="{{ old('reason') }}" required minlength="20" maxlength="140" style="width:100%"></label>
<p><label><input type="checkbox" name="confirm_erroneous_sale" value="1" required> I confirm this invoice was erroneous and the full customer debit must be reversed.</label></p>
<p><label><input type="checkbox" name="confirm_tax_review" value="1" required> I understand GST and general-ledger reconciliation remain pending.</label></p>
<button class="btn primary" type="submit">Post Internal Reversal Journal</button></form></div>
@else
<div class="card section-gap"><p>Internal reversal unavailable. Use the standard Credit Note for a complete unpaid invoice, or Finance review for partial/paid or inconsistent records.</p><a class="btn" href="{{ route('erp.invoices.show',$i->id) }}">Open Original Invoice</a></div>
@endif
<div class="card section-gap"><h2>Customer Ledger — linked to invoice</h2><table class="data-table"><thead><tr><th>Reference</th><th>Debit</th><th>Credit</th></tr></thead><tbody>@foreach($ledger as $e)<tr><td>{{ $e->reference_no }}</td><td>{{ number_format((float)$e->debit,2) }}</td><td>{{ number_format((float)$e->credit,2) }}</td></tr>@endforeach</tbody></table></div></div>
@endsection

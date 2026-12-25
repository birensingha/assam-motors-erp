@extends('layouts.erp')
@section('title',$inv->invoice_no.' · Direct OSL Invoice')
@section('content')
{{-- DIRECT_OSL_INVOICE_SHOW --}}
@if(!empty($snapshotIssues))
<div style="max-width:1240px;margin:auto">
 <div class="page-head"><div><h1>{{ $inv->invoice_no }}</h1><p>Direct OSL Sale · Accounting recovery required</p></div><div class="actions"><a class="btn" href="{{ route('erp.sales-register.index') }}">Back to Sales Register</a></div></div>
 @php $internalRecovery=$ledger->first(fn($entry)=>$entry->reference_type==='OSL_RECOVERY' && $entry->entry_type==='CREDIT'); @endphp
 @if($internalRecovery && strtolower((string)$inv->status)==='reversed')
 <div class="alert success"><strong>Internal accounting reversal posted.</strong> Reference {{ $internalRecovery->reference_no }} · Credit ₹{{ number_format((float)$internalRecovery->credit,2) }}. Original debit retained. Not a GST Credit Note; tax review remains pending.</div>
 @else
 <div class="alert danger"><strong>Original invoice snapshot incomplete.</strong> This invoice is visible for review only. Edit, print, payment and reversal controls are unavailable on this screen until original records are restored and reconciled.
 <ul>@foreach($snapshotIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul></div>
 @endif
 <div class="card section-gap">
 <h2 class="section-title">Original invoice header</h2>
 <p>Customer: {{ $inv->customer_name }} · Date: {{ $inv->invoice_date }} · Status: {{ strtoupper((string)$inv->status) }}</p>
 <p>Grand total: ₹{{ number_format((float)$inv->grand_total,2) }} · Paid: ₹{{ number_format((float)$inv->paid_amount,2) }} · Due: ₹{{ number_format((float)$inv->balance_due,2) }}</p>
 @if($creditNote)<p>Existing Credit Note: {{ $creditNote->credit_note_no }}. Do not issue another reversal.</p>@endif
 </div>
 <div class="card section-gap"><h2 class="section-title">Linked customer ledger (read only)</h2>
 <table class="data-table"><thead><tr><th>Reference</th><th>Entry</th><th>Debit</th><th>Credit</th></tr></thead><tbody>
 @forelse($ledger as $entry)<tr><td>{{ $entry->reference_no }}</td><td>{{ $entry->entry_type }}</td><td>₹{{ number_format((float)$entry->debit,2) }}</td><td>₹{{ number_format((float)$entry->credit,2) }}</td></tr>
 @empty<tr><td colspan="4">No linked ledger rows found.</td></tr>@endforelse
 </tbody></table></div>
 @if($internalRecovery && strtolower((string)$inv->status)==='reversed')
 <p>Do not post another reversal. Original service details are unavailable; finance must review the original GST reporting separately.</p>
 @else
 <p>Finance recovery: restore the original vehicle and service snapshots from verified records or backup, then use the normal Credit Note workflow. Never recreate tax details from the total alone.</p>
 @endif
</div>
@else
<div style="max-width:1240px;margin:auto">
 <div class="page-head">
  <div><div class="breadcrumbs"><a href="{{ route('erp.sales-register.index') }}">Sales Register</a> / Invoice</div>
   <h1>{{ $inv->invoice_no }}</h1>
   <p>Direct OSL Sale · No Job Card · {{ $inv->customer_name }} · {{ date('d-m-Y',strtotime($inv->invoice_date)) }}</p>
  </div>
  <div class="actions"><a class="btn primary" href="{{ route('erp.invoices.print',$inv->id) }}" target="_blank">🖨 Print / Save PDF</a>
   <a class="btn" href="{{ route('erp.direct-osl-sales.create') }}">+ New OSL Sale</a>
   <a class="btn" href="{{ route('erp.sales-register.index') }}">Register</a></div>
 </div>
 @if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
 @if(config('direct_osl.posting_enabled')===true && in_array(strtolower((string)$inv->status),['issued','part_paid'],true) && (float)$inv->balance_due>0)
 <div class="card section-gap"><a class="btn primary" href="{{ route('erp.money-receipts.create',['customer'=>$inv->customer_id,'invoice'=>$inv->id]) }}">+ Money Receipt</a></div>
 @endif
 @if($creditNote)<div class="card section-gap"><a class="btn" href="{{ route('erp.invoice-credit-note.print',$creditNote->id) }}">View Credit Note {{ $creditNote->credit_note_no }}</a></div>
 @elseif(config('direct_osl.posting_enabled')===true && strtolower((string)$inv->status)==='issued' && (float)$inv->paid_amount===0.0)
 <details class="card section-gap"><summary>Credit Note / Full Reversal (unpaid invoice)</summary>
 <form method="post" action="{{ route('erp.direct-osl-sales.credit-note.post',$inv->id) }}" onsubmit="return confirm('Post full Credit Note? Original invoice will be retained.')">
 @csrf
 <label>Credit Date <input type="date" name="credit_date" value="{{ now('Asia/Kolkata')->toDateString() }}" required></label>
 <label>Reason <input type="text" name="reason" minlength="12" maxlength="500" required></label>
 <label><input type="checkbox" name="confirmed_finance" value="1" required> Finance confirmation</label>
 <button type="submit" class="btn">Post Credit Note</button>
 </form></details>
 @endif
 @if(session('success'))<div class="alert success">{{ session('success') }}</div>@endif
 <div class="card section-gap">
  <div class="section-head"><h2 class="section-title">Customer / Billing</h2><span>DIRECT OSL SALE · {{ strtoupper($inv->status) }}</span></div>
  <div class="form-grid header-grid">
   <div><span class="muted">Vehicle Registration</span><strong style="display:block">{{ $vehicle->vehicle_reg_no }}</strong><small>{{ trim(($vehicle->vehicle_make??'').' '.($vehicle->vehicle_model??'').' '.($vehicle->vehicle_variant??'')) }} · KM {{ $vehicle->odometer_km ?? '—' }}</small></div>
   <div><span class="muted">Customer</span><strong style="display:block">{{ $inv->customer_name }}</strong><small>{{ $inv->customer_phone ?: '—' }}</small></div>
   <div><span class="muted">Invoice No.</span><strong style="display:block">{{ $inv->invoice_no }}</strong></div>
   <div><span class="muted">Invoice Date</span><strong style="display:block">{{ date('d-m-Y',strtotime($inv->invoice_date)) }}</strong></div>
   <div><span class="muted">Grand Total</span><strong style="display:block">₹{{ number_format((float)$inv->grand_total,2) }}</strong></div>
   <div><span class="muted">Paid / Due</span><strong style="display:block">₹{{ number_format((float)$inv->paid_amount,2) }} / ₹{{ number_format((float)$inv->balance_due,2) }}</strong></div>
  </div>
 </div>
 <div class="card section-gap">
  <div class="section-head"><h2 class="section-title">OSL Service Details — No Inventory Movement</h2></div>
  <div class="line-scroll"><table class="data-table">
   <thead><tr><th>#</th><th>OSL Service</th><th>SAC</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Disc %</th><th class="num">GST %</th><th class="num">Line Total</th></tr></thead><tbody>
   @foreach($lines as $l)<tr>
    <td>{{ $loop->iteration }}</td>
    <td><strong>{{ $l->osl_name }}</strong><br><small>{{ $l->osl_code }}</small></td>
    <td>{{ $l->sac_code ?: '—' }}</td>
    <td class="num">{{ number_format((float)$l->qty,3) }} JOB</td>
    <td class="num">₹{{ number_format((float)$l->rate,2) }}</td>
    <td class="num">{{ number_format((float)$l->discount_percent,2) }}%</td>
    <td class="num">{{ number_format((float)$l->gst_percent,2) }}%</td>
    <td class="num">₹{{ number_format((float)$l->total_amount,2) }}</td>
   </tr>@endforeach
   </tbody>
  </table></div>
 </div>
 <div class="card section-gap">
  <div class="section-head"><h2 class="section-title">Invoice Totals</h2></div>
  <div class="form-grid header-grid">
   <div><span class="muted">Taxable</span><strong style="display:block">₹{{ number_format((float)$inv->subtotal,2) }}</strong></div>
   <div><span class="muted">GST</span><strong style="display:block">₹{{ number_format((float)$inv->gst_total,2) }}</strong></div>
   <div><span class="muted">Round Off</span><strong style="display:block">₹{{ number_format((float)$inv->round_off,2) }}</strong></div>
   <div><span class="muted">Grand Total</span><strong style="display:block">₹{{ number_format((float)$inv->grand_total,2) }}</strong></div>
  </div>
 </div>
 <div class="card section-gap">
  <div class="section-head"><h2 class="section-title">Customer Ledger Entries</h2><p>Payments can be recorded through existing Customer Receipt / Payment module against this Invoice.</p></div>
  <div class="line-scroll"><table class="data-table"><thead><tr><th>Date</th><th>Reference</th><th>Entry</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead><tbody>
    @foreach($ledger as $e)<tr>
     <td>{{ date('d-m-Y',strtotime($e->entry_date ?: $e->created_at)) }}</td>
     <td>{{ $e->reference_no }}</td><td>{{ $e->narration ?: $e->note }}</td>
     <td class="num">₹{{ number_format((float)$e->debit,2) }}</td><td class="num">₹{{ number_format((float)$e->credit,2) }}</td>
    </tr>@endforeach
   </tbody></table></div>
 </div>
</div>
@endif
@endsection

@extends('layouts.erp')
@section('title','Direct OSL Reversal Journal')
@section('content')
<div style="max-width:1240px;margin:auto">
<div class="page-head"><div><h1>Journal Voucher — Direct OSL Reversal</h1><p>Against Reference · internal accounting correction</p></div><a class="btn" href="{{ route('erp.customer-journals.index') }}">Back to Journal Voucher</a></div>
<div class="card section-gap"><p>Only wholly unpaid, erroneous Direct OSL invoices with missing original snapshots can be internally reversed here. Complete invoices use the ordinary Credit Note. GST and general-ledger reconciliation are separate; no cash receipt is posted.</p>
<form method="get" action="{{ route('erp.customer-journals.direct-osl.index') }}"><input name="q" value="{{ $q }}" placeholder="Invoice / Customer / Vehicle"><button class="btn" type="submit">Search</button></form></div>
<div class="card section-gap line-scroll"><table class="data-table"><thead><tr><th>Invoice / Date</th><th>Customer</th><th>Vehicle</th><th>Status</th><th>Amount</th><th>Due</th><th>Action</th></tr></thead><tbody>
@forelse($rows as $i)<tr><td>{{ $i->invoice_no }}<br>{{ $i->invoice_date }}</td><td>{{ $i->customer_name }}</td><td>{{ $i->vehicle_reg_no }}</td><td>{{ strtoupper($i->status) }}</td><td>₹{{ number_format((float)$i->grand_total,2) }}</td><td>₹{{ number_format((float)$i->balance_due,2) }}</td><td><a class="btn" href="{{ route('erp.customer-journals.direct-osl.show',$i->id) }}">Open / Review</a></td></tr>
@empty<tr><td colspan="7">No matching Direct OSL invoices.</td></tr>@endforelse
</tbody></table>{{ $rows->links() }}</div></div>
@endsection

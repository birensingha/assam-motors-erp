@php
$invoice=(object)($snapshot['invoice']??[]);
$vehicle=(object)($snapshot['vehicle']??[]);
$lines=collect($snapshot['osl_lines']??[]);
@endphp
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Credit Note {{ $cn->credit_note_no }}</title>
<style>
@page{size:A4;margin:14mm}body{font:12px Arial,sans-serif;color:#183651;margin:0}main{max-width:850px;margin:auto}header{border-bottom:2px solid #174c83;padding-bottom:10px}h1{font-size:22px;margin:0}h2{font-size:16px}table{width:100%;border-collapse:collapse;margin:16px 0}td,th{border:1px solid #ccd8e4;padding:7px;text-align:left}th{background:#edf3fa}.num{text-align:right;white-space:nowrap}.total{font-size:18px;font-weight:bold;text-align:right;padding:10px;border-top:2px solid #174c83}.details{display:grid;grid-template-columns:1fr 1fr;gap:8px}button{padding:8px;margin:15px 0}@media print{button{display:none}tr{break-inside:avoid}}
</style></head><body><main>
<header><h1>ASSAM MOTORS</h1><p>Bishnu Rabha Path, Hockey Stadium Road, Sawkuchi, Guwahati – 781040, Assam</p><p>GSTIN: 18CAHPS7155P1ZQ</p><h2>DIRECT OSL — FULL CREDIT NOTE</h2></header>
<div class="details">
<div><p>Credit Note: <strong>{{ $cn->credit_note_no }}</strong></p><p>Date: {{ $cn->credit_date }}</p><p>Original Invoice: {{ $invoice->invoice_no ?? '—' }} · Date: {{ $invoice->invoice_date ?? '—' }}</p></div>
<div><p>Customer: {{ $invoice->customer_name ?? '—' }}</p><p>{{ $vehicle->customer_address ?? '' }}</p>@if(!empty($vehicle->customer_gstin))<p>GSTIN: {{ $vehicle->customer_gstin }}</p>@endif<p>Place of Supply: {{ $vehicle->place_of_supply_name ?? '—' }} ({{ $vehicle->place_of_supply_code ?? '—' }})</p><p>Vehicle: {{ $vehicle->vehicle_reg_no ?? '—' }}</p><p>{{ trim(($vehicle->vehicle_make??'').' '.($vehicle->vehicle_model??'').' '.($vehicle->vehicle_variant??'')) }}</p></div>
</div>
@php $local=(string)($vehicle->place_of_supply_code??'')==='18';$cgst=0;$sgst=0; @endphp
<table><thead><tr><th>OSL Service / Code</th><th>SAC</th><th class="num">Qty</th><th class="num">Taxable ₹</th><th class="num">GST %</th>@if($local)<th class="num">CGST ₹</th><th class="num">SGST ₹</th>@else<th class="num">IGST ₹</th>@endif<th class="num">Amount ₹</th></tr></thead><tbody>
@foreach($lines as $line)
<tr><td>{{ $line['osl_name'] }}<br>{{ $line['osl_code'] }}</td><td>{{ $line['sac_code'] }}</td><td class="num">{{ $line['qty'] }}</td><td class="num">{{ number_format((float)$line['taxable_amount'],2) }}</td><td class="num">{{ $line['gst_percent'] }}</td>@php $half=round((float)$line['gst_amount']/2,2);$other=round((float)$line['gst_amount']-$half,2);$cgst+=$half;$sgst+=$other; @endphp
@if($local)<td class="num">{{ number_format($half,2) }}</td><td class="num">{{ number_format($other,2) }}</td>@else<td class="num">{{ number_format((float)$line['gst_amount'],2) }}</td>@endif<td class="num">{{ number_format((float)$line['total_amount'],2) }}</td></tr>
@endforeach
</tbody></table>
<p class="num">@if($local)CGST: ₹{{ number_format($cgst,2) }} · SGST: ₹{{ number_format($sgst,2) }}@else IGST: ₹{{ number_format((float)$cn->gst_amount,2) }}@endif</p>
<p class="num">Taxable: ₹{{ number_format((float)$cn->taxable_amount,2) }} · GST: ₹{{ number_format((float)$cn->gst_amount,2) }} · Round off: ₹{{ number_format((float)($invoice->round_off??0),2) }}</p>
<p class="total">Total Credit ₹{{ number_format((float)$cn->credit_amount,2) }}</p>
<p><strong>Reason:</strong> {{ $cn->reason }}</p><p>No Job Card. Original service and vehicle snapshot retained. This is an ERP accounting record; any required GST reporting is separate.</p>
<button type="button" onclick="window.print()">Print / Save PDF</button>
</main></body></html>

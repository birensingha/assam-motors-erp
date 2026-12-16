<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $receipt->grn_no }} - Goods Receipt Note - Assam Motors</title>
<style>
@page{size:A4 portrait;margin:12mm}*{box-sizing:border-box}
body{margin:0;color:#173653;font:11px/1.4 Arial,Helvetica,sans-serif;background:#fff}
.page{max-width:186mm;margin:0 auto}.tools{text-align:right;margin:10px 0}.tools button,.tools a{display:inline-block;background:#174b7d;color:#fff;border:0;border-radius:5px;padding:9px 13px;text-decoration:none;cursor:pointer;font:inherit}
header{display:flex;justify-content:space-between;gap:12px;border:1px solid #174b7d;border-radius:6px;overflow:hidden;break-inside:avoid}
.brand{padding:12px;display:flex;gap:9px;align-items:center}.brand img{width:57px;height:57px;object-fit:contain}.brand h1{margin:0 0 4px;color:#174b7d;font-size:22px}.brand p{margin:2px 0;font-size:9px}
.doc{background:#174b7d;color:white;padding:12px;text-align:right;min-width:58mm;display:flex;flex-direction:column;justify-content:center}.doc h2{font-size:15px;margin:0 0 5px}.doc div{margin:2px 0;overflow-wrap:anywhere}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:12px 0}.panel{border:1px solid #ccdae6;border-radius:5px;overflow:hidden;break-inside:avoid}.panel h3{background:#edf4fa;margin:0;padding:6px 9px;font-size:11px;color:#174b7d}.panel .inner{padding:8px 9px}.panel p{margin:2px 0;overflow-wrap:anywhere}.panel dl{display:grid;grid-template-columns:88px 1fr;gap:4px;margin:0}.panel dd{margin:0;font-weight:bold;overflow-wrap:anywhere}.panel dt{color:#62778b}
table{width:100%;border-collapse:collapse;table-layout:fixed;margin:12px 0}thead{display:table-header-group}th{background:#e8f1fa;border:1px solid #cbd9e7;text-align:left;padding:7px 5px;font-size:10px}td{border-bottom:1px solid #dce6ee;padding:7px 5px;vertical-align:top;overflow-wrap:anywhere}tr{break-inside:avoid}.num{text-align:right;white-space:nowrap}.code{color:#61778b;font-size:9px}
.narration{white-space:pre-wrap;overflow-wrap:anywhere}.request{border:1px solid #bcd1e3;background:#f4f8fc;padding:10px;margin:12px 0;break-inside:avoid}.request p{margin:4px 0}.foot{display:flex;justify-content:space-between;border-top:1px solid #bcd1e3;margin-top:24px;padding-top:10px;gap:14px;break-inside:avoid}.sign{text-align:right;min-width:45mm}.small{font-size:9px;color:#62778b}.status{font-weight:bold;color:#174b7d}
@media print{.tools{display:none}.page{max-width:none}body{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
</style></head><body><main class="page">
<div class="tools"><a href="{{ route('erp.procurement.grn.show',['grn'=>$receipt->id]) }}">Back to GRN</a> <button type="button" onclick="window.print()">Print / Save PDF</button></div>
<header><div class="brand"><img src="https://assammotors.com/images/logo.png" alt="Assam Motors logo"><div><h1>ASSAM MOTORS</h1><p>Bishnu Rabha Path, Hockey Stadium Rd, Sawkuchi, Guwahati-781040, Assam</p><p>GSTIN: 18CAHPS7155P1ZQ | MSME: UDYAM-AS-03-0045843</p><p>Phone: 9864043620 | Email: service@assammotors.com</p><p>www.assammotors.com</p></div></div><div class="doc"><h2>GOODS RECEIPT NOTE</h2><div>Vendor Copy / Bill Request</div><div><strong>{{ $receipt->grn_no }}</strong></div><div>Received: {{ date('d-m-Y',strtotime($receipt->receipt_date)) }}</div><div>NOT A TAX INVOICE</div></div></header>
<div class="grid"><section class="panel"><h3>SUPPLIER / VENDOR</h3><div class="inner"><p><strong>{{ $receipt->vendor_name }}</strong></p><p>{{ $receipt->vendor_address ?: '—' }}</p><p>GSTIN: {{ $receipt->vendor_gstin ?: '—' }}</p><p>Phone: {{ $receipt->vendor_mobile ?: '—' }}</p></div></section>
<section class="panel"><h3>RECEIPT DETAILS</h3><div class="inner"><dl><dt>Challan No.</dt><dd>{{ $receipt->challan_no }}</dd><dt>Challan Date</dt><dd>{{ $receipt->challan_date ? date('d-m-Y',strtotime($receipt->challan_date)) : '—' }}</dd><dt>PO Number</dt><dd>{{ $receipt->po_no ?: '—' }}</dd><dt>Job Card</dt><dd>{{ $receipt->job_no ?: 'STOCK' }}</dd><dt>Vehicle</dt><dd>{{ $receipt->vehicle_reg_no ?: '—' }}</dd><dt>Status</dt><dd>{{ $receipt->status }}</dd></dl></div></section></div>
<table><thead><tr><th style="width:6%">SL</th><th style="width:19%">PART NO.</th><th>PART DESCRIPTION</th><th style="width:8%">UNIT</th><th class="num" style="width:13%">RECEIVED</th><th class="num" style="width:12%">BILLED</th><th class="num" style="width:13%">PENDING</th></tr></thead><tbody>
@forelse($lines as $line)<tr><td>{{ $loop->iteration }}</td><td>{{ $line->part_code ?: '—' }}</td><td><strong>{{ $line->part_name }}</strong></td><td>{{ $line->unit ?: '—' }}</td><td class="num">{{ number_format((float)$line->qty_received,3) }}</td><td class="num">{{ number_format((float)$line->qty_billed,3) }}</td><td class="num">{{ number_format(max(0,(float)$line->qty_received-(float)$line->qty_billed),3) }}</td></tr>@empty<tr><td colspan="7">No items recorded.</td></tr>@endforelse
</tbody></table>
<section class="panel"><h3>NARRATION / REMARKS</h3><div class="inner narration">{{ trim((string)$receipt->notes) ?: '—' }}</div></section>
<div class="request">
@if(in_array(strtolower(trim((string)$receipt->status)),['cancelled','canceled','void','reversed'],true))
<p class="status">Historical / cancelled receipt — no bill requested.</p>
@elseif($lines->contains(fn($l)=>(float)$l->qty_received-(float)$l->qty_billed>0.0005))
<p class="status">SUPPLIER BILL REQUEST</p><p>Kindly issue your invoice for the pending (unbilled) quantities listed above in the name of Assam Motors, GSTIN 18CAHPS7155P1ZQ, quoting the GRN and delivery challan reference. Please send the bill to service@assammotors.com.</p>
@else
<p class="status">No pending bill quantity — reference copy only.</p>
@endif
<p class="small">This document acknowledges recorded receipt quantities only. It is not a tax invoice, payment voucher, confirmation of price or a second stock receipt.</p>
</div><footer class="foot"><div>Prepared by: {{ $receipt->created_by ?: '—' }}<br><span class="small">Computer-generated Goods Receipt Note · Assam Motors</span></div><div class="sign"><strong>For ASSAM MOTORS</strong><br><br>Authorised Signatory</div></footer></main></body></html>

@extends('layouts.erp')
@section('title', 'Staff Ledger — Assam Motors')
@section('topbar_title', 'Staff Ledger')
@section('content')
{{-- AM280_WORKSHOP_STAFF_LEDGER: only source-linked vouchers; never invent opening balances. --}}
<style>
.am280{font-family:inherit;color:#203c57;display:grid;gap:11px}
.am280-panel{background:#fff;border:1px solid #d5e3ef;border-radius:11px;padding:14px;box-shadow:0 2px 9px #203f5a08}
.am280-heading{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.am280-heading h1{font-size:20px;margin:0;color:#163b5d;font-weight:800}
.am280-muted{font-size:11px;color:#637c92;margin:4px 0}
.am280-form{display:grid;grid-template-columns:minmax(240px,2.5fr) minmax(130px,1fr) minmax(130px,1fr) auto;gap:10px;align-items:end}
.am280-form label{display:grid;gap:4px;font-size:11px;font-weight:750}
.am280-form input,.am280-form select{border:1px solid #b7ccdf;border-radius:6px;padding:8px;min-height:35px;width:100%;box-sizing:border-box;background:#fff;color:#183d61}
.am280-actions{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
.am280-button{display:inline-flex;align-items:center;justify-content:center;text-decoration:none;border:1px solid #adc9df;border-radius:6px;padding:8px 11px;min-height:35px;background:#eef5fc;color:#174772;font-size:11px;font-weight:800;cursor:pointer;white-space:nowrap}
.am280-button.primary{background:#175f9e;color:white;border-color:#175f9e}
.am280-summary{display:grid;grid-template-columns:repeat(3,minmax(140px,1fr));gap:9px}
.am280-summary>div{padding:12px;background:#f5f9fd;border:1px solid #d7e5f1;border-radius:8px}
.am280-summary small{display:block;color:#607a91;font-size:11px}
.am280-summary strong{display:block;font-size:19px;font-weight:850;margin-top:4px;color:#173e62;font-variant-numeric:tabular-nums}
.am280-warning{border-left:4px solid #b97721;background:#fff8ec;padding:11px 14px;font-size:12px;color:#774d20;border-radius:6px;line-height:1.6}
.am280-tablewrap{max-height:65vh;overflow:auto;border:1px solid #d9e4ef;border-radius:8px}
.am280-table{border-collapse:collapse;width:100%;min-width:800px;font-size:11px;font-variant-numeric:tabular-nums}
.am280-table thead th{position:sticky;top:0;background:#eaf3fa;z-index:1;text-align:left;font-weight:850;color:#1d4263}
.am280-table th,.am280-table td{padding:10px 9px;border-bottom:1px solid #e8eef4;vertical-align:top}
.am280-table td.num,.am280-table th.num{text-align:right}
.am280-table tr:hover td{background:#f6faff}
.am280-table a{color:#155f9e;font-weight:800;text-decoration:underline}
.am280-none{padding:22px;text-align:center;color:#6d8396}
@media(max-width:850px){.am280-form{grid-template-columns:1fr 1fr}.am280-form>label:first-child{grid-column:span 2}}
@media print{.am280-no-print,.am280-form,.am280-actions{display:none!important}.am280-panel{box-shadow:none}.am280-tablewrap{overflow:visible;max-height:none}.am280-table thead th{position:static}}
</style>
<section class="am280" aria-label="Workshop ERP Staff Ledger">
 <div class="am280-heading">
  <div><h1>Staff Ledger</h1>
    <p class="am280-muted">PAYMENT / STAFF LEDGER · Original payment vouchers · Assam Motors</p></div>
  <div class="am280-actions am280-no-print">
    @if($selected && $schema['ready'])
     <a class="am280-button" href="{{ route('erp.staff-ledger.export',array_filter(['staff_id'=>$selected->id,'from'=>$from,'to'=>$to])) }}">Export CSV / Excel</a>
     <button class="am280-button" type="button" onclick="window.print()">Print / Save PDF</button>
    @endif
  </div>
 </div>
 <div class="am280-panel am280-no-print">
  <form method="GET" action="{{ route('erp.staff-ledger.index') }}" class="am280-form">
   <label>Search Staff Master
    <input id="am280-search" type="search" autocomplete="off" placeholder="Type staff name or staff code" aria-label="Filter staff selection">
    <select id="am280-staff" name="staff_id" aria-label="Select staff" required>
     <option value="">— Select Staff —</option>
     @foreach($staff as $person)
      <option value="{{ $person->id }}" @selected($selected && $selected->id==$person->id)>{{ $person->staff_code }} — {{ $person->name }}</option>
     @endforeach
    </select>
   </label>
   <label>From Date <input type="date" name="from" value="{{ $from }}"></label>
   <label>To Date <input type="date" name="to" value="{{ $to }}"></label>
   <button type="submit" class="am280-button primary">View Ledger</button>
  </form>
  @if($errors->any())<p role="alert" style="color:#a23728">{{ $errors->first() }}</p>@endif
 </div>
 @if(!$schema['ready'])
  <div class="am280-warning" role="alert">
   <strong>Financial mapping not verified.</strong> {{ $schema['message'] }}
   No name-based matching or estimated totals have been used.
  </div>
 @elseif($selected)
  <div class="am280-summary">
   <div><small>Staff</small><strong style="font-size:15px">{{ $selected->name }}</strong><small>{{ $selected->staff_code }}</small></div>
   <div><small>Linked payment vouchers</small><strong>{{ number_format($count) }}</strong></div>
   <div><small>Total linked disbursements (₹)</small><strong>{{ number_format((float)$total,2) }}</strong></div>
  </div>
  <p class="am280-muted">Figures reflect only Payment Vouchers linked by Staff ID in the current verified source. Salary accruals, expense repayments, manual journal entries and unlinked legacy payments are excluded until each source is reconciled. No opening balance is assumed.</p>
  <div class="am280-panel">
   <div class="am280-tablewrap">
    <table class="am280-table">
     <thead><tr><th>Date</th><th>Voucher</th><th>Particulars / Narration</th><th>Mode</th><th>Status</th><th class="num">Paid (₹)</th><th class="num">Cumulative (₹)</th><th>Action</th></tr></thead>
     <tbody>
      @forelse($rows as $entry)
       <tr>
        <td>{{ $entry->date }}</td>
        <td>{{ $entry->number ?: '#'.$entry->id }}</td>
        <td>{{ $entry->narration ?: 'Staff payment' }}</td>
        <td>{{ $entry->mode ?: '—' }}</td><td>{{ $entry->status ?: '—' }}</td>
        <td class="num">{{ number_format($entry->amount,2) }}</td>
        <td class="num">{{ number_format($entry->running,2) }}</td>
        <td>
         @if($canOpen)<a href="{{ route('erp.payments.show',$entry->id) }}">Open</a>@endif
         @if($canEdit) <a href="{{ route('erp.payments.edit',$entry->id) }}">Edit Voucher</a>
         @elseif(!$canOpen)<span title="Original voucher correction route not registered">View-only</span>@endif
        </td>
       </tr>
      @empty
       <tr><td colspan="8" class="am280-none">No staff-ID-linked payment vouchers in the selected period.</td></tr>
      @endforelse
     </tbody>
    </table>
   </div>
   @if($count > $rows->count())<p class="am280-warning">Showing first {{ $rows->count() }} of {{ $count }} transactions. Narrow the date range to see and export all entries.</p>@endif
  </div>
  <p class="am280-warning">Editing is permitted only through an existing authorised voucher edit route with audit/reversal controls. This report does not rewrite or delete posted accounting records.</p>
 @else
  <div class="am280-panel am280-none">Select a staff member to view linked payment transactions.</div>
 @endif
</section>
<script>
(function(){
const box=document.getElementById('am280-search'),select=document.getElementById('am280-staff');
if(!box||!select)return;
const original=Array.from(select.options).map(o=>o.cloneNode(true));
box.addEventListener('input',function(){
 const q=box.value.trim().toLocaleLowerCase(),old=select.value;
 const visible=original.filter(o=>!o.value||o.value===old||o.textContent.toLocaleLowerCase().includes(q));
 select.replaceChildren(...visible.map(o=>o.cloneNode(true)));
 if(visible.some(o=>o.value===old))select.value=old;
});
})();
</script>
@endsection

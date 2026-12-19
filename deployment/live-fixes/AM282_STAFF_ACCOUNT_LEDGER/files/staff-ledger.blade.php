@extends('layouts.erp')
@section('title','Staff Account Ledger — Assam Motors')
@section('topbar_title','Staff Account Ledger')
@section('content')
{{-- AM282_UNIFIED_STAFF_ACCOUNT_LEDGER: Existing Workshop ERP / PAYMENT / Staff Ledger --}}
<style>
.am282{display:grid;gap:11px;color:#213c56;font-family:inherit}
.am282-panel{padding:12px;border:1px solid #d5e3ee;background:#fff;border-radius:9px}
.am282-header{display:flex;gap:12px;justify-content:space-between;align-items:center;flex-wrap:wrap}
.am282 h1{font-size:20px;font-weight:800;margin:0;color:#15395b}
.am282-meta,.am282-note{color:#637b91;font-size:11px;line-height:1.55;margin:2px 0 0}
.am282-actions{display:flex;gap:7px;align-items:center;flex-wrap:wrap}
.am282-action{display:inline-flex;align-items:center;justify-content:center;border:1px solid #b5cadc;background:#eff5fb;color:#18507e;border-radius:6px;padding:8px 10px;min-height:34px;font-weight:800;font-size:11px;text-decoration:none;cursor:pointer;white-space:nowrap}
.am282-action.primary{background:#1763a3;border-color:#1763a3;color:white}
.am282-filters{display:grid;grid-template-columns:minmax(240px,2.5fr) minmax(136px,1fr) minmax(136px,1fr) auto;gap:9px;align-items:end}
.am282-filters label{display:grid;gap:4px;font-size:11px;font-weight:800}
.am282-filters input,.am282-filters select{border:1px solid #b9cedd;border-radius:6px;padding:8px;min-height:34px;min-width:0;width:100%;box-sizing:border-box;background:#fff}
.am282-stats{display:grid;grid-template-columns:repeat(4,minmax(130px,1fr));gap:9px}
.am282-stat{padding:12px;background:#f5f9fd;border:1px solid #d7e5f1;border-radius:8px;min-width:0}
.am282-stat small{display:block;font-size:11px;color:#56758f}
.am282-stat b{display:block;margin-top:5px;font-size:18px;color:#173e61;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
.am282-stat em{font-style:normal;font-size:10px;color:#59758e}
.am282-table-wrap{overflow:auto;max-height:69vh;border:1px solid #dce6ef;border-radius:7px}
.am282-table{border-collapse:collapse;min-width:1030px;width:100%;font-size:11px;font-variant-numeric:tabular-nums}
.am282-table th{position:sticky;top:0;z-index:1;background:#e9f2fb;font-size:11px;font-weight:800;color:#214761;text-align:left}
.am282-table th,.am282-table td{padding:9px 10px;border-bottom:1px solid #e6eef5;vertical-align:top}
.am282-table tbody tr:hover{background:#f6fbff}
.am282-table .num{text-align:right;white-space:nowrap}
.am282-table .strong{font-weight:800}
.am282-table a{font-weight:800;text-decoration:underline;color:#145e9d}
.am282-table .sub{font-size:10px;color:#7a8da0;margin-top:3px;max-width:355px}
.am282-badge{border-radius:4px;font-size:10px;background:#e8f1f9;color:#315c7e;padding:3px 5px;white-space:nowrap}
.am282-warning{background:#fff8eb;border:1px solid #e5d3a9;border-left:3px solid #c08428;color:#765324;padding:10px 12px;border-radius:6px;font-size:11px;line-height:1.6}
.am282-empty{text-align:center;padding:24px;color:#647a8f}
.am282-numbers{display:flex;gap:15px;align-items:center;justify-content:flex-end;font-size:12px;flex-wrap:wrap}
.am282-numbers b{font-size:14px}
@media(max-width:900px){.am282-stats{grid-template-columns:repeat(2,minmax(130px,1fr))}.am282-filters{grid-template-columns:1fr 1fr}.am282-filters label:first-child{grid-column:span 2}}
@media(max-width:540px){.am282-stats{grid-template-columns:1fr 1fr}.am282-header{align-items:start}}
@media print{.am282-actions,.am282-filters,.am282-no-print{display:none!important}.am282-table-wrap{overflow:visible;max-height:none}.am282-table{min-width:0}.am282-table th{position:static}.am282-panel{border:0;padding:4px}}
</style>
<section class="am282" aria-label="Staff Account Ledger within Workshop ERP">
 <div class="am282-header">
  <div><h1>Staff Account Ledger</h1><p class="am282-meta">PAYMENT / STAFF LEDGER · Assam Motors · Linked financial transactions</p></div>
  <div class="am282-actions am282-no-print">
   @if($selected && $ready && !$error)
    <a class="am282-action" href="{{ route('erp.staff-ledger.export',array_filter(['staff_id'=>$selected->id,'from'=>$from,'to'=>$to])) }}">Export CSV / Excel</a>
    <button type="button" class="am282-action" onclick="window.print()">Print / Save PDF</button>
   @endif
   @if($canJournal)<a class="am282-action" href="{{ route('erp.staff-finance.index',array_filter(['staff_id'=>$selected->id??null])) }}">Staff Finance</a>@endif
  </div>
 </div>
 <div class="am282-panel am282-no-print">
  <form class="am282-filters" method="get" action="{{ route('erp.staff-ledger.index') }}">
   <label>Select Staff
    <select name="staff_id" required>
     <option value="">— Select Staff —</option>
     @foreach($staff as $person)
      <option value="{{ $person->id }}" @selected($selected && $selected->id==$person->id)>{{ $person->staff_code }} — {{ $person->name }}</option>
     @endforeach
    </select>
   </label>
   <label>From Date <input type="date" name="from" value="{{ $from }}"></label>
   <label>To Date <input type="date" name="to" value="{{ $to }}"></label>
   <button type="submit" class="am282-action primary">View Ledger</button>
  </form>
  @if($errors->any())<div class="am282-warning" role="alert">{{ $errors->first() }}</div>@endif
 </div>
 @unless($ready)
  <div class="am282-warning" role="alert">Financial schema changed or required staff-linked tables are missing. Ledger results have been blocked rather than showing incomplete financial totals.</div>
 @endunless
 @if($error)<div class="am282-warning" role="alert">{{ $error }}</div>@endif
 @if($selected && $ready && !$error)
  <div class="am282-stats">
   <div class="am282-stat"><small>Staff</small><b style="font-size:15px">{{ $selected->name }}</b><em>{{ $selected->staff_code }}</em></div>
   <div class="am282-stat"><small>Opening Balance</small><b>₹{{ number_format(abs($opening)/100,2) }}</b><em>{{ $opening>=0?'Cr · Staff payable':'Dr · Staff recoverable' }}</em></div>
   <div class="am282-stat"><small>Total Debit / Total Credit</small><b style="font-size:15px">₹{{ number_format($sumDr/100,2) }} / ₹{{ number_format($sumCr/100,2) }}</b><em>Current selected period</em></div>
   <div class="am282-stat"><small>Closing Linked Balance</small><b>₹{{ number_format(abs($closing)/100,2) }}</b><em>{{ $closing>=0?'Cr · Due to Staff':'Dr · Due from Staff' }}</em></div>
   <div class="am282-stat"><small>Staff-linked Expenses & Coupons</small><b>₹{{ number_format($expenseTotal/100,2) }}</b><em>{{ $sourceCounts['claims'] }} active expense records</em></div>
   <div class="am282-stat"><small>Staff Payments</small><b>₹{{ number_format($paymentsTotal/100,2) }}</b><em>{{ $sourceCounts['payments'] }} linked vouchers</em></div>
   <div class="am282-stat"><small>Salary Payable Account</small><b>₹{{ number_format(abs($salaryPayable)/100,2) }}</b><em>{{ $salaryPayable>=0?'Cr liability':'Dr balance' }}</em></div>
   <div class="am282-stat"><small>Salary Advance Account</small><b>₹{{ number_format(abs($salaryAdvance)/100,2) }}</b><em>{{ $salaryAdvance>=0?'Dr asset':'Cr balance' }} · {{ $sourceCounts['journals'] }} staff journal records</em></div>
  </div>
  <div class="am282-panel">
   <div class="am282-table-wrap">
    <table class="am282-table">
     <thead><tr>
      <th>Date</th><th>Voucher No.</th><th>Transaction Type / Particulars</th><th>Source</th>
      <th class="num">Debit ₹</th><th class="num">Credit ₹</th><th class="num">Balance ₹</th><th>Action</th>
     </tr></thead>
     <tbody>
      @forelse($rows as $entry)
       <tr>
        <td>{{ $entry->date }}</td>
        <td class="strong">{{ $entry->voucher ?: '#'.$entry->id }}</td>
        <td><span class="strong">{{ $entry->type }}</span><div class="sub">{{ $entry->details ?: '—' }}</div></td>
        <td><span class="am282-badge">{{ $entry->source }}</span></td>
        <td class="num">{{ $entry->debit?number_format($entry->debit/100,2):'—' }}</td>
        <td class="num">{{ $entry->credit?number_format($entry->credit/100,2):'—' }}</td>
        <td class="num strong">{{ number_format(abs($entry->balance)/100,2) }} {{ $entry->balance>=0?'Cr':'Dr' }}</td>
        <td>
         @if($entry->source==='PAYMENT' && $canPayment)
          <a href="{{ route('erp.payments.show',$entry->id) }}">Open</a>
          @if($entry->editable && $canEditPayment)
            <a href="{{ route('erp.fix49.payment-edit',$entry->id) }}">Edit</a>
          @endif
         @elseif($entry->source==='EXPENSE' && $canExpense)
          <a href="{{ route('erp.expenses.show',$entry->id) }}">Open</a>
         @elseif($entry->source==='JOURNAL' && $canJournal)
          <a href="{{ route('erp.staff-finance.index',['staff_id'=>$selected->id]) }}">Staff Finance</a>
         @else
          <span class="am282-meta">View-only</span>
         @endif
        </td>
       </tr>
      @empty
       <tr><td colspan="8" class="am282-empty">No linked Staff Account transactions in the selected period.</td></tr>
      @endforelse
     </tbody>
    </table>
   </div>
   <div class="am282-numbers"><span>Period Debit ₹{{ number_format($sumDr/100,2) }}</span><span>Period Credit ₹{{ number_format($sumCr/100,2) }}</span><b>Closing ₹{{ number_format(abs($closing)/100,2) }} {{ $closing>=0?'Cr':'Dr' }}</b></div>
  </div>
  <div class="am282-warning">
   <b>Reconciliation note:</b> This is a source-linked Staff Account statement, not yet a final audited balance sheet. Existing staff expense claims, payments and salary journals are included without duplicate salary cash posting. Staff-funded parts/OSL purchases, staff cash receipts, older free-text vouchers and any unlinked settlements require explicit Staff ID accounting linkage before they can be counted. Do not match purchases to staff by supplier name alone. Source vouchers must be corrected using their audited original module.
  </div>
 @elseif(!$selected && $ready)
  <div class="am282-panel am282-empty">Select a staff member to view linked debits, credits, expenses, coupons, payments and salary journal activity.</div>
 @endif
</section>
@endsection

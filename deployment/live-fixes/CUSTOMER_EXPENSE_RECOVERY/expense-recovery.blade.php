@extends('layouts.erp')
@section('title','Customer Expense Recovery · Journal Voucher')
@section('content')
<style>
.erj{max-width:1280px;margin:auto;color:#183c5c;font:13px Arial,sans-serif}.erj *{box-sizing:border-box}.erj .panel{background:#fff;border:1px solid #ccdce7;border-radius:8px;padding:14px;margin:10px 0}.erj h1,.erj h3{margin:0 0 10px}.erj label{font-size:11px;font-weight:700;display:block;margin-bottom:4px}.erj input:not([type=checkbox]),.erj select,.erj textarea{width:100%;padding:7px;border:1px solid #bed0df;border-radius:5px;font:inherit}.erj .grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.erj table{width:100%;border-collapse:collapse}.erj td,.erj th{padding:8px;border-bottom:1px solid #dce6ee;text-align:left}.erj th{background:#eaf1f8}.erj .num{text-align:right}.erj .btn{display:inline-block;background:#174b7d;color:#fff;border:0;border-radius:5px;padding:7px 11px;text-decoration:none;cursor:pointer}.erj .notice{background:#fff7e4;border:1px solid #e5d3a5;padding:10px;border-radius:6px}.erj .error{color:#942b34}.erj .wrap{overflow:auto}.erj .wrap table{min-width:860px}@media(max-width:700px){.erj .grid{grid-template-columns:1fr}}
</style>
<div class="erj">
<div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><h1>Journal Voucher — Customer Expense Recovery</h1><a class="btn" href="{{ route('erp.customer-journals.index') }}">Back to Journal Voucher</a></div>
<p>Customer A/c <strong>Dr</strong> · Expense A/c <strong>Cr</strong>. Link an actual paid expense. No new invoice, payment or GST posting.</p>
@if(session('success'))<div class="panel">{{ session('success') }}</div>@endif
@if($errors->any())<div class="panel error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="panel">
<form method="get" action="{{ route('erp.customer-journals.expense-recovery.index') }}" style="display:flex;gap:8px;margin-bottom:12px">
<input name="q" value="{{ $q }}" placeholder="Find paid Expense Voucher by number, category (FREIGHT), description or payee"><button class="btn" type="submit">Search</button><a class="btn" href="{{ route('erp.customer-journals.expense-recovery.index') }}">Reset</a>
</form>
<form method="post" action="{{ route('erp.customer-journals.expense-recovery.store') }}" id="erj-form">@csrf
<input type="hidden" name="request_key" value="{{ old('request_key',$key) }}">
<div class="grid">
<div><label>Voucher Date</label><input name="entry_date" type="date" max="{{ now('Asia/Kolkata')->toDateString() }}" required value="{{ old('entry_date',now('Asia/Kolkata')->toDateString()) }}"></div>
<div><label>Reference Type</label><input readonly value="Against original Expense Voucher / Customer on account"></div>
<div><label for="erj-customer">DR · Customer Account</label><input type="search" id="erj-customer-find" placeholder="Search customer name / code / phone" autocomplete="off"><select id="erj-customer" name="customer_id" required><option value="">Select customer</option>@foreach($customers as $c)<option value="{{ $c->id }}" data-label="{{ $c->name }}" @selected((string)old('customer_id')===(string)$c->id)>{{ $c->name }} · {{ $c->customer_code }} · {{ $c->phone }}</option>@endforeach</select></div>
<div><label for="erj-expense">CR · Expense Account / Voucher</label><select id="erj-expense" name="expense_id" required><option value="">Select original paid expense</option>@foreach($expenses as $e)<option value="{{ $e->id }}" data-label="{{ $labels[$e->expense_category]??$e->expense_category }}" data-available="{{ number_format((float)$e->available,2,'.','') }}" @selected((string)old('expense_id',$selected)===(string)$e->id)>{{ $e->expense_no }} · {{ $labels[$e->expense_category]??$e->expense_category }} · {{ \Illuminate\Support\Str::limit($e->description,65) }} · Available ₹{{ number_format((float)$e->available,2) }}</option>@endforeach</select><small id="erj-available">@if($expenses->isEmpty())No eligible paid, zero-GST voucher found. Create/pay an Expense Voucher, or search another reference.@else Select source expense.@endif</small></div>
<div><label for="erj-amount">Recovery Amount ₹</label><input id="erj-amount" name="amount" type="number" step=".01" min=".01" required value="{{ old('amount') }}"></div>
<div><label>GST Treatment Review / Supporting Ref *</label><input name="tax_review_note" required minlength="8" maxlength="1000" value="{{ old('tax_review_note') }}" placeholder="Document accountant-approved treatment / supporting courier receipt"></div>
</div>
<label style="margin-top:10px">Narration *</label><textarea name="narration" required minlength="8" maxlength="1000" rows="2" placeholder="Courier paid on behalf of customer — recovered at actual cost">{{ old('narration') }}</textarea>
<h3 style="margin-top:12px">Accounting Preview</h3><table><thead><tr><th>Particulars</th><th class="num">Debit ₹</th><th class="num">Credit ₹</th></tr></thead><tbody><tr><td id="erj-dr">Customer A/c</td><td class="num" data-erj-amount>0.00</td><td class="num">—</td></tr><tr><td id="erj-cr">Expense A/c</td><td class="num">—</td><td class="num" data-erj-amount>0.00</td></tr></tbody></table>
<p class="notice"><label><input type="checkbox" name="confirm_review" value="1" required> Confirm documented cost recovery, actual paid amount, no markup, and reviewed GST treatment. This is an internal accounting voucher, not a tax invoice or GST debit note.</label></p>
<div style="text-align:right"><button class="btn" type="submit" @disabled($expenses->isEmpty())>Post Recovery Journal</button></div>
</form>
</div>
<div class="panel wrap"><h3>Expense Recovery Journal Register</h3><table><thead><tr><th>Voucher / Date</th><th>Customer Dr</th><th>Expense Cr / Original Voucher</th><th class="num">Amount ₹</th><th>Narration / Status</th><th>Actions</th></tr></thead><tbody>
@forelse($journals as $j)<tr><td>{{ $j->voucher_no }}<br>{{ $j->entry_date }}</td><td>{{ $j->customer_name }}</td><td>{{ $j->expense_label }}<br><a href="{{ route('erp.expenses.show',$j->expense_id) }}">{{ $j->expense_no }}</a></td><td class="num">{{ number_format((float)$j->amount,2) }}</td><td>{{ $j->narration }}<br>{{ $j->status }} · {{ $j->created_by }}@if($j->status==='REVERSED')<br>{{ $j->reversal_no }} · {{ $j->reversal_reason }}@endif</td><td><a class="btn" href="{{ route('erp.customer-journals.expense-recovery.print',$j->id) }}" target="_blank" rel="noopener">Print</a>@if($j->status==='POSTED')<details><summary>Reverse</summary><form method="post" action="{{ route('erp.customer-journals.expense-recovery.reverse',$j->id) }}" onsubmit="return confirm('Reverse the accounting journal? No cash refund is posted.')">@csrf<input name="reason" required minlength="8" maxlength="1000" placeholder="Reversal reason"><button class="btn">Reverse Journal</button></form></details>@endif</td></tr>
@empty<tr><td colspan="6">No recovery journals posted.</td></tr>@endforelse
</tbody></table>{{ $journals->links() }}</div>
</div>
<script>
(function(){const c=document.getElementById('erj-customer'),e=document.getElementById('erj-expense'),a=document.getElementById('erj-amount'),f=document.getElementById('erj-customer-find'),avail=document.getElementById('erj-available');
function render(){const co=c.selectedOptions[0],eo=e.selectedOptions[0],max=eo.dataset.available||'';document.getElementById('erj-dr').textContent=co.dataset.label?co.dataset.label+' A/c':'Customer A/c';document.getElementById('erj-cr').textContent=eo.dataset.label?eo.dataset.label+' A/c':'Expense A/c';if(max){a.max=max;avail.textContent='Available recovery ₹'+max;}else{a.removeAttribute('max');if(e.options.length>1)avail.textContent='Select source expense.';}document.querySelectorAll('[data-erj-amount]').forEach(n=>n.textContent=(Number(a.value)||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2}));}
f.addEventListener('input',()=>Array.from(c.options).forEach(o=>o.hidden=!!o.value&&!o.selected&&!o.textContent.toLowerCase().includes(f.value.toLowerCase().trim())));[c,e,a].forEach(x=>x.addEventListener('input',render));render();document.getElementById('erj-form').addEventListener('submit',ev=>{if(!confirm('Post equal customer debit and expense credit?'))ev.preventDefault();});})();
</script>
@endsection

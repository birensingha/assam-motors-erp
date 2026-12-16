@extends('layouts.erp')
@section('title','Journal Voucher · Assam Motors')
@section('content')
<style>
.jv{max-width:1280px;margin:auto;color:#183c5c;font:13px Arial,sans-serif}.jv *{box-sizing:border-box}.jv .panel{background:white;border:1px solid #ccdce7;border-radius:8px;padding:16px;margin:12px 0}.jv h1,.jv h3{margin:0 0 12px}.jv .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.jv label{display:block;font-weight:700;font-size:11px;margin:5px 0}.jv input:not([type=checkbox]),.jv select,.jv textarea{width:100%;border:1px solid #bed0df;border-radius:5px;padding:8px;font:inherit}.jv table{width:100%;border-collapse:collapse}.jv th,.jv td{border-bottom:1px solid #dce6ee;padding:9px;text-align:left}.jv th{background:#eaf1f8}.jv .num{text-align:right}.jv .btn{display:inline-block;background:#174b7d;color:white;border:0;border-radius:5px;padding:8px 12px;text-decoration:none;cursor:pointer}.jv .notice{background:#fff7e4;border:1px solid #e5d3a5;padding:12px;border-radius:6px}.jv .err{color:#a32b35}.jv .wrap{overflow:auto}.jv .wrap table{min-width:850px}@media(max-width:700px){.jv .grid{grid-template-columns:1fr}}
</style>
<div class="jv"><h1>Journal Voucher — Customer Accounts</h1>
<p class="notice"><strong>ON ACCOUNT only.</strong> This posts equal debit and credit to two customer ledgers. No cash, GST, sales invoice or bill-wise allocation changes. A credit before invoicing remains unallocated. Against Reference and vendor/staff/expense accounts are not enabled here.</p>
@if(session('success'))<div class="panel">{{ session('success') }}</div>@endif
@if($errors->any())<div class="panel err">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="panel"><h3>New Journal Voucher</h3>
<form method="post" action="{{ route('erp.customer-journals.store') }}" id="jv-form">@csrf
<input type="hidden" name="request_key" value="{{ old('request_key',$key) }}">
<div class="grid"><div><label>Voucher Date</label><input type="date" name="entry_date" max="{{ now('Asia/Kolkata')->toDateString() }}" value="{{ old('entry_date',now('Asia/Kolkata')->toDateString()) }}" required></div><div><label>Reference Type</label><input readonly value="ON ACCOUNT"></div>
@foreach(['debit'=>'DR · Debit Customer Account','credit'=>'CR · Credit Customer Account'] as $side=>$label)
<div><label>{{ $label }}</label><input type="search" data-search="{{ $side }}" placeholder="Search name / customer code / phone" autocomplete="off"><select required name="{{ $side }}_customer_id" id="jv-{{ $side }}"><option value="">Select customer</option>@foreach($customers as $c)<option value="{{ $c->id }}" @selected((string)old($side.'_customer_id')===(string)$c->id)>{{ $c->name }} · {{ $c->customer_code }} · {{ $c->phone }}</option>@endforeach</select></div>
@endforeach
<div><label>Transfer Amount ₹</label><input id="jv-amount" name="amount" type="number" min=".01" max="999999999.99" step=".01" required value="{{ old('amount') }}"></div></div>
<label>Narration / Reference *</label><textarea name="narration" rows="3" required minlength="8" maxlength="1000" placeholder="Reason, Job Card or vehicle reference if applicable">{{ old('narration') }}</textarea>
<h3 style="margin-top:15px">Accounting Preview</h3><table><thead><tr><th>Particulars</th><th class="num">Debit ₹</th><th class="num">Credit ₹</th></tr></thead><tbody><tr><td id="jv-dname">Debit customer</td><td class="num" data-amount>0.00</td><td class="num">—</td></tr><tr><td id="jv-cname">Credit customer</td><td class="num">—</td><td class="num" data-amount>0.00</td></tr></tbody></table>
<label><input type="checkbox" name="confirm_on_account" value="1" required> I confirm this is an independent on-account journal, not an invoice adjustment or cash receipt.</label>
<div style="text-align:right;margin-top:12px"><button class="btn" type="submit">Post Journal Voucher</button></div>
</form></div>
<div class="panel wrap"><h3>Journal Register</h3><table><thead><tr><th>Voucher / Date</th><th>Debit Account</th><th>Credit Account</th><th class="num">Amount ₹</th><th>Narration / Status</th><th>Actions</th></tr></thead><tbody>
@forelse($journals as $j)<tr><td>{{ $j->voucher_no }}<br>{{ $j->entry_date }}</td><td>{{ $j->debit_name }}</td><td>{{ $j->credit_name }}</td><td class="num">{{ number_format((float)$j->amount,2) }}</td><td>{{ $j->narration }}<br>{{ $j->status }} · {{ $j->created_by }} @if($j->status==='REVERSED')<br>{{ $j->reversal_no }} · {{ $j->reversal_reason }}@endif</td><td><a class="btn" href="{{ route('erp.customer-journals.print',$j->id) }}" target="_blank" rel="noopener">Print / PDF</a>@if($j->status==='POSTED')<details><summary>Reverse</summary><form method="post" action="{{ route('erp.customer-journals.reverse',$j->id) }}">@csrf<input name="reason" minlength="8" maxlength="1000" required placeholder="Reversal reason"><button class="btn" type="submit">Reverse Journal</button></form></details>@endif</td></tr>
@empty<tr><td colspan="6">No journal vouchers posted.</td></tr>@endforelse
</tbody></table>{{ $journals->links() }}</div></div>
<script>
(function(){const d=document.getElementById('jv-debit'),c=document.getElementById('jv-credit'),a=document.getElementById('jv-amount');function render(){document.getElementById('jv-dname').textContent=d.value?d.selectedOptions[0].textContent:'Debit customer';document.getElementById('jv-cname').textContent=c.value?c.selectedOptions[0].textContent:'Credit customer';document.querySelectorAll('[data-amount]').forEach(n=>n.textContent=(Number(a.value)||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2}));}
document.querySelectorAll('[data-search]').forEach(f=>f.addEventListener('input',()=>{const s=document.getElementById('jv-'+f.dataset.search);Array.from(s.options).forEach(o=>o.hidden=!!o.value&&!o.selected&&!o.textContent.toLowerCase().includes(f.value.toLowerCase().trim()));}));[d,c,a].forEach(e=>e.addEventListener('input',render));document.getElementById('jv-form').addEventListener('submit',e=>{if(d.value===c.value||!confirm('Post balanced ON ACCOUNT journal? No invoice balance will change.'))e.preventDefault();});render();})();
</script>
@endsection

@extends('layouts.erp')
@section('title','Universal Search — ASSAM MOTORS')
@section('topbar_title','Universal Search')
@section('content')
<style id="am-universal-search-style">
.am-us{max-width:1500px;margin:auto;color:#163b5a}.am-us h1{font-size:21px;margin:0 0 5px}.am-us .am-us-muted{font-size:12px;color:#57728a}.am-us-search{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin:12px 0}.am-us-search input{flex:1 1 220px;min-width:0}.am-us-search select{flex:0 1 230px}.am-us-search input,.am-us-search select{box-sizing:border-box;min-height:34px;padding:6px 9px;border:1px solid #a7c2da;border-radius:5px;background:white;font-size:13px;color:#163b5a}.am-us .btn{font-size:12px;min-height:32px;padding:6px 12px}.am-us-summary{font-size:12px;display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap;margin:12px 0}.am-us-group{border:1px solid #d4e2ef;border-radius:8px;background:#fff;margin:10px 0;overflow:hidden}.am-us-group-head{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 12px;background:#eaf2f9;border-bottom:1px solid #d4e2ef}.am-us-group-head h2{font-size:13px;font-weight:800;margin:0}.am-us-group-head a{font-size:11px;font-weight:750}.am-us-result{display:grid;grid-template-columns:minmax(0,1fr) 115px 120px 110px 16px;gap:10px;padding:10px 12px;border-bottom:1px solid #e5ecf2;text-decoration:none!important;color:#173f60;align-items:center}.am-us-result:last-child{border-bottom:0}.am-us-result:hover,.am-us-result:focus-visible{background:#f1f7fc;outline-offset:-2px}.am-us-result strong{font-size:13px;font-weight:750;overflow-wrap:anywhere}.am-us-detail{font-size:11px;color:#5c7488;margin-top:4px;overflow-wrap:anywhere;line-height:1.5}.am-us-meta{font-size:11px;overflow-wrap:anywhere}.am-us-amount{font-variant-numeric:tabular-nums;text-align:right;font-size:12px;font-weight:750}.am-us-status{font-size:10px;text-transform:uppercase;color:#526a80}.am-us-pages{display:flex;gap:8px;justify-content:center;align-items:center;margin:16px 0}.am-us-quick{display:flex;gap:6px;flex-wrap:wrap;padding:9px 12px}.am-us-quick a{font-size:12px;border:1px solid #c8d9e8;padding:7px 10px;border-radius:5px;text-decoration:none;background:#f6faff}.am-us-empty{padding:25px;text-align:center}.am-us-arrow{font-size:17px;color:#5881a4}@media(max-width:720px){.am-us-result{grid-template-columns:minmax(0,1fr) auto 16px;gap:6px}.am-us-result .am-us-date,.am-us-result .am-us-status{display:none}.am-us-search select{flex:1 1 180px}}@media print{.am-us-search,.am-us-pages{display:none}}
</style>
<div class="am-us">
  <h1>Universal Search</h1>
  <div class="am-us-muted">Search across ERP records and open the original document. Read-only search.</div>
  <form class="am-us-search" method="get" action="{{ route('erp.universal-search') }}" role="search">
    <input type="search" name="q" value="{{ $q }}" minlength="2" maxlength="120" placeholder="Search name, vehicle no., invoice, part, amount, date..." aria-label="Search entire ERP" required autocomplete="off">
    <select name="module" aria-label="Search module">
      <option value="all" @selected($module==='all')>All Modules</option>
      @foreach($labels as $key=>$label)<option value="{{ $key }}" @selected($module===$key)>{{ $label }}</option>@endforeach
    </select>
    <button class="btn primary" type="submit">Search</button>
    @if($q!=='')<a class="btn" href="{{ route('erp.universal-search') }}">Clear</a>@endif
  </form>
  @if(mb_strlen($q)<2)
    <div class="am-us-group am-us-empty"><strong>Search anything in supported ERP modules</strong><p class="am-us-muted">Try a vehicle registration number, part name, customer, voucher number, amount, or a date (DD-MM-YYYY).</p></div>
  @else
    <div class="am-us-summary">
      <strong>{{ $shown }} matching {{ $shown===1?'record':'records' }} shown @if($more) · More available @endif</strong>
      <span class="am-us-muted">Search: {{ $q }} @if($module!=='all') · {{ $labels[$module] }} · Page {{ $page }} @else · All Modules @endif</span>
    </div>
    @if(count($links))
      <div class="am-us-group"><div class="am-us-group-head"><h2>Matching ERP Pages</h2></div>
      <div class="am-us-quick">@foreach($links as $link)<a href="{{ $link['url'] }}">{{ $link['name'] }} →</a>@endforeach</div></div>
    @endif
    @foreach($groups as $key=>$group)
      <section class="am-us-group" aria-label="{{ $group['label'] }}">
        <div class="am-us-group-head"><h2>{{ $group['label'] }} · {{ count($group['rows']) }}{{ $group['more']?'+':'' }}</h2>
          @if($module==='all')<a href="{{ route('erp.universal-search',['q'=>$q,'module'=>$key]) }}">View all →</a>@endif
        </div>
        @foreach($group['rows'] as $row)
          <a class="am-us-result" href="{{ $row['url'] }}">
            <div><strong>{{ $row['title'] }}</strong>@if($row['detail']!=='')<div class="am-us-detail">{{ $row['detail'] }}</div>@endif</div>
            <div class="am-us-meta am-us-date">{{ $row['date']?substr((string)$row['date'],0,10):'' }}</div>
            <div class="am-us-amount">{{ $row['amount']!==null?'₹'.number_format((float)$row['amount'],2):'' }}</div>
            <div class="am-us-status">{{ $row['status']??'' }}</div>
            <span class="am-us-arrow" aria-hidden="true">›</span>
          </a>
        @endforeach
      </section>
    @endforeach
    @if(!$shown&&!count($links))<div class="am-us-group am-us-empty"><strong>No matching records on this page.</strong><p class="am-us-muted">Try a shorter name, number or a different module.</p></div>@endif
    @if($module!=='all')<div class="am-us-pages">
      <a class="btn" href="{{ route('erp.universal-search',['q'=>$q,'module'=>'all']) }}">All modules</a>
      @if($page>1)<a class="btn" href="{{ route('erp.universal-search',['q'=>$q,'module'=>$module,'page'=>$page-1]) }}">← Previous</a>@endif
      <span class="am-us-muted">Page {{ $page }}</span>
      @if($more&&$page<500)<a class="btn" href="{{ route('erp.universal-search',['q'=>$q,'module'=>$module,'page'=>$page+1]) }}">Next →</a>@endif
    </div>@endif
    <p class="am-us-muted">Results use current database records. Amount matching is exact; text matching includes partial words. Search groups may include related line items that open their parent document.</p>
  @endif
</div>
@endsection

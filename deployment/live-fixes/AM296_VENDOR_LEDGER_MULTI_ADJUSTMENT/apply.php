<?php
declare(strict_types=1);
/**
 * AM296: Vendor Ledger must show real purchase/payment rows only.
 * Add multiple prior vendor-payment references to Parts Purchase bill-wise adjustment.
 * No financial data is inserted, updated, deleted, or migrated by this patch.
 */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){
    fwrite(STDERR,"AM296_STOP_NOT_STAGING_ERP\n");exit(2);
}
chdir($root);
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$targets=[
 'app/Services/VendorService.php',
 'resources/views/vendors/ledger.blade.php',
 'resources/views/finance/vendor-document-reference.blade.php',
 'app/Services/VendorDocumentDebitService.php',
 'app/Services/VendorDebitSettlementService.php',
 'app/Http/Controllers/Web/AdminPurchasePageController.php',
];
$files=[];
foreach($targets as $relative){
    $path=base_path($relative);
    if(!is_file($path))throw new RuntimeException('AM296_STOP_TARGET_MISSING_'.$relative);
    $content=file_get_contents($path);
    if(!is_string($content))throw new RuntimeException('AM296_STOP_TARGET_READ_'.$relative);
    $files[$relative]=$content;
}
function am296_ok(bool $v,string $name):void{
    if(!$v)throw new RuntimeException('AM296_VERIFY_FAIL_'.$name);
    echo "AM296_VERIFY_PASS_{$name}\n";
}
function am296_replace(string &$source,string $old,string $new,string $name):void{
    $n=substr_count($source,$old);
    echo "AM296_ANCHOR_{$name}=".($n===1?'PASS':'FAIL_'.$n)."\n";
    if($n!==1)throw new RuntimeException('AM296_STOP_SOURCE_DRIFT_'.$name);
    $source=str_replace($old,$new,$source);
}
function am296_verify():void{
    $vendorService=file_get_contents(base_path('app/Services/VendorService.php'));
    $ledgerView=file_get_contents(base_path('resources/views/vendors/ledger.blade.php'));
    $referenceView=file_get_contents(base_path('resources/views/finance/vendor-document-reference.blade.php'));
    $documentService=file_get_contents(base_path('app/Services/VendorDocumentDebitService.php'));
    $debitService=file_get_contents(base_path('app/Services/VendorDebitSettlementService.php'));
    $controller=file_get_contents(base_path('app/Http/Controllers/Web/AdminPurchasePageController.php'));

    am296_ok(str_contains($vendorService,'AM296_VENDOR_LEDGER_TWO_ROWS'),'LEDGER_SERVICE_MARKER');
    am296_ok(str_contains($vendorService,"->where('p.amount','>',0)"),'ZERO_CASH_INTERNAL_VOUCHERS_FILTERED');
    am296_ok(!str_contains($vendorService,'adjusted_amount')&&!str_contains($vendorService,'adjusted_source'),'NO_EXTRA_ADJUSTMENT_FIELDS');
    am296_ok(str_contains($ledgerView,'Debit / Payment')&&str_contains($ledgerView,'Credit / Purchase'),'LEDGER_TWO_MONEY_COLUMNS');
    am296_ok(!str_contains($ledgerView,'Adjusted Amount')&&!str_contains($ledgerView,'adjusted_amount'),'NO_THIRD_ADJUSTMENT_COLUMN');
    am296_ok(str_contains($ledgerView,'colspan="8"'),'LEDGER_EMPTY_ROW_COLSPAN');
    am296_ok(str_contains($referenceView,'AM296_VENDOR_MULTI_REFERENCE_ADJUSTMENT'),'MULTI_REFERENCE_UI_MARKER');
    am296_ok(str_contains($referenceView,'am_matches['),'MULTI_REFERENCE_FORM_FIELDS');
    am296_ok(str_contains($referenceView,'Add another payment'),'ADD_PAYMENT_REFERENCE_BUTTON');
    am296_ok(str_contains($referenceView,'voucher_no'),'OLD_PAYMENT_VOUCHER_VISIBLE');
    $multiReferenceMarker = <<<'MARKER'
'am_matches'=>['nullable','array','max:30']
MARKER;
    $multiSettlementMarker = <<<'MARKER'
'vendor_debits'=>$vendorDebits
MARKER;
    $voucherNumberMarker = <<<'MARKER'
'voucher_no'=>(string)$p->voucher_no
MARKER;
    am296_ok(str_contains($documentService,$multiReferenceMarker),'SERVER_MULTI_REFERENCE_VALIDATION');
    am296_ok(str_contains($documentService,$multiSettlementMarker),'SERVER_MULTI_REFERENCE_SETTLEMENT');
    am296_ok(str_contains($debitService,$voucherNumberMarker),'SOURCE_VOUCHER_NUMBER');

    foreach([
      ['resources/views/vendors/ledger.blade.php',$ledgerView],
      ['resources/views/finance/vendor-document-reference.blade.php',$referenceView],
    ] as [$relative,$view]){
        $compiled=$app->make('blade.compiler')->compileString($view);
        $tmp=tempnam(sys_get_temp_dir(),'am296_blade_');
        if($tmp===false)throw new RuntimeException('AM296_VERIFY_FAIL_BLADE_TEMP');
        file_put_contents($tmp,$compiled);
        passthru(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($tmp),$status);
        @unlink($tmp);
        am296_ok($status===0,'BLADE_LINT_'.basename($relative));
    }

    $ledger=app(\App\Services\VendorService::class)->ledger(12,'2026-12-30','2026-12-30');
    $byNo=[];
    foreach($ledger['entries']??[] as $entry)$byNo[(string)($entry['entry_no']??'')]=$entry;
    am296_ok(isset($byNo['PB-261230183423-398']),'SAMPLE_PURCHASE_LINE_PRESENT');
    am296_ok(abs((float)$byNo['PB-261230183423-398']['credit']-1284.00)<0.005,'SAMPLE_PURCHASE_CREDIT_1284');
    am296_ok(isset($byNo['PAY-20261230-000169']),'REAL_PAYMENT_LINE_PRESENT');
    am296_ok(($byNo['PAY-20261230-000169']['entry_type']??'')==='PAYMENT','REAL_PAYMENT_LABEL');
    am296_ok(abs((float)$byNo['PAY-20261230-000169']['debit']-1284.00)<0.005,'REAL_PAYMENT_DEBIT_1284');
    am296_ok(!isset($byNo['PAY-20261230-000171']),'ZERO_CASH_ADJUSTMENT_NOT_A_LEDGER_LINE');
    am296_ok(count(array_filter($ledger['entries']??[],fn($e)=>($e['entry_type']??'')==='ADJUSTMENT'))===0,'NO_ADJUSTMENT_LEDGER_ROWS');
    am296_ok(abs((float)$byNo['PAY-20261230-000169']['balance']-22017.00)<0.005,'SAMPLE_OUTSTANDING_UNCHANGED');

    $debit=app(\App\Services\VendorDebitSettlementService::class);
    $available=$debit->sources(12);
    am296_ok(count(array_filter($available,fn($s)=>(int)$s['vendor_id']!==12))===0,'OLD_REFERENCES_SAME_VENDOR_ONLY');
    am296_ok(count(array_filter($available,fn($s)=>(int)$s['voucher_id']===169))===0,'FULLY_ADJUSTED_PAYMENT_NOT_RESELECTABLE');
    $parsed=$debit->parseAllocations([
        ['voucher_id'=>169,'amount'=>0.01],
        ['voucher_id'=>170,'amount'=>0.01],
    ]);
    am296_ok(count($parsed)===2 && $parsed[169]===1 && $parsed[170]===1,'MULTIPLE_PARTIAL_REFERENCE_PARSER');
    echo 'AM296_AVAILABLE_VENDOR12_REFERENCES '.json_encode($available,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).PHP_EOL;
    echo "AM296_READ_ONLY_VERIFICATION_COMPLETE_NO_FINANCIAL_WRITES\n";
}
$marker='AM296_VENDOR_LEDGER_TWO_ROWS';
if(str_contains($files['app/Services/VendorService.php'],$marker)){
    am296_verify();
    echo "AM296_ALREADY_APPLIED\n";
    exit(0);
}

/* 1) Vendor Ledger: zero-cash settlement vouchers are internal allocation records, not payment rows. */
$oldSelect=<<<'PHP'
        // AM295_VENDOR_STATEMENT_ADJUSTMENT_DISPLAY: informational only; never include this amount in debit/credit totals.
        $adjustmentFields = \Illuminate\Support\Facades\Schema::hasTable('workshop_vendor_debit_uses')
            ? [
                DB::raw("(SELECT COALESCE(SUM(u.amount),0) FROM workshop_vendor_debit_uses u JOIN workshop_payment_vouchers src ON src.id=u.source_payment_voucher_id AND src.record_status='ACTIVE' WHERE u.settlement_payment_voucher_id=p.id AND u.vendor_id=p.vendor_id) as adjusted_amount"),
                DB::raw("(SELECT GROUP_CONCAT(src.voucher_no ORDER BY src.id SEPARATOR ', ') FROM workshop_vendor_debit_uses u JOIN workshop_payment_vouchers src ON src.id=u.source_payment_voucher_id AND src.record_status='ACTIVE' WHERE u.settlement_payment_voucher_id=p.id AND u.vendor_id=p.vendor_id) as adjusted_source"),
            ]
            : [DB::raw('0 as adjusted_amount'), DB::raw("'' as adjusted_source")];
        $unifiedPayments = $upq->select(array_merge(['p.id','p.voucher_no as entry_no','p.payment_date as entry_date','p.amount','p.payment_mode','p.reference_no','p.notes','p.source_type','p.source_reference','jc.job_no','jc.vehicle_reg_no'], $adjustmentFields))->orderBy('p.payment_date')->orderBy('p.id')->get();
PHP;
$newSelect=<<<'PHP'
        // AM296_VENDOR_LEDGER_TWO_ROWS: zero-cash reference allocations are not actual payments.
        $upq->where('p.amount','>',0);
        $unifiedPayments = $upq->select(['p.id','p.voucher_no as entry_no','p.payment_date as entry_date','p.amount','p.payment_mode','p.reference_no','p.notes','p.source_type','p.source_reference','jc.job_no','jc.vehicle_reg_no'])->orderBy('p.payment_date')->orderBy('p.id')->get();
PHP;
am296_replace($files['app/Services/VendorService.php'],$oldSelect,$newSelect,'LEDGER_PAYMENT_QUERY');

$oldEntry=<<<'PHP'
            $adjustedAmount=round((float)($r->adjusted_amount ?? 0),2);
            $adjustedSource=trim((string)($r->adjusted_source ?? ''));
            $entries[]=['sort_date'=>(string)$r->entry_date,'sort_type'=>2,'id'=>(int)$r->id,'date'=>(string)$r->entry_date,'entry_no'=>$r->entry_no,'entry_type'=>$adjustedAmount>0?'ADJUSTMENT':'PAYMENT','payment_kind'=>'UNIFIED','description'=>str_replace('_',' ',$r->source_type).($r->source_reference?' · '.$r->source_reference:'').($r->notes?' · '.$r->notes:''),'invoice_no'=>'','job_no'=>$r->job_no,'vehicle_reg_no'=>$r->vehicle_reg_no,'payment_mode'=>$r->payment_mode,'reference_no'=>$r->reference_no,'debit'=>$amt,'credit'=>0.0,'adjusted_amount'=>$adjustedAmount,'adjusted_source'=>$adjustedSource];
PHP;
$newEntry=<<<'PHP'
            $entries[]=['sort_date'=>(string)$r->entry_date,'sort_type'=>2,'id'=>(int)$r->id,'date'=>(string)$r->entry_date,'entry_no'=>$r->entry_no,'entry_type'=>'PAYMENT','payment_kind'=>'UNIFIED','description'=>str_replace('_',' ',$r->source_type).($r->source_reference?' · '.$r->source_reference:'').($r->notes?' · '.$r->notes:''),'invoice_no'=>'','job_no'=>$r->job_no,'vehicle_reg_no'=>$r->vehicle_reg_no,'payment_mode'=>$r->payment_mode,'reference_no'=>$r->reference_no,'debit'=>$amt,'credit'=>0.0];
PHP;
am296_replace($files['app/Services/VendorService.php'],$oldEntry,$newEntry,'LEDGER_PAYMENT_ROW');

$files['app/Services/VendorService.php']=str_replace(
    'final class VendorService',
    '/* AM296_VENDOR_LEDGER_TWO_ROWS */'."\n".'final class VendorService',
    $files['app/Services/VendorService.php']
);

/* 2) Remove AM295's extra Adjusted Amount column; retain one purchase and one actual-payment row. */
am296_replace(
    $files['resources/views/vendors/ledger.blade.php'],
    '<th class="num">Debit / Payment</th><th class="num">Adjusted Amount</th><th class="num">Credit / Purchase</th>',
    '<th class="num">Debit / Payment</th><th class="num">Credit / Purchase</th>',
    'LEDGER_HEADER'
);
$oldCells=<<<'HTML'
<td class="num">{{ $e['debit'] ? '₹'.number_format((float)$e['debit'],2) : '—' }}</td><td class="num">@if(($e['adjusted_amount'] ?? 0) > 0)₹{{ number_format((float)$e['adjusted_amount'],2) }}@if(!empty($e['adjusted_source']))<br><small>Against {{ $e['adjusted_source'] }}</small>@endif @else—@endif</td><td class="num">{{ $e['credit'] ? '₹'.number_format((float)$e['credit'],2) : '—' }}</td>
HTML;
$newCells=<<<'HTML'
<td class="num">{{ $e['debit'] ? '₹'.number_format((float)$e['debit'],2) : '—' }}</td><td class="num">{{ $e['credit'] ? '₹'.number_format((float)$e['credit'],2) : '—' }}</td>
HTML;
am296_replace($files['resources/views/vendors/ledger.blade.php'],$oldCells,$newCells,'LEDGER_CELLS');
am296_replace($files['resources/views/vendors/ledger.blade.php'],'colspan="9" class="empty"','colspan="8" class="empty"','LEDGER_EMPTY_COLSPAN');
$files['resources/views/vendors/ledger.blade.php']=str_replace(
    "{{-- AM295_VENDOR_STATEMENT_ADJUSTMENT_DISPLAY: informational column only; not part of running balance. --}}",
    "{{-- AM296_VENDOR_LEDGER_TWO_ROWS: internal zero-cash allocation vouchers are not ledger payments. --}}",
    $files['resources/views/vendors/ledger.blade.php']
);

/* 3) Expose old payment voucher numbers in the same-vendor available-source list. */
$oldSourceVoucher = <<<'SOURCE'
                'voucher_id'=>(int)$p->id,
                'vendor_id'=>(int)$p->vendor_id,
SOURCE;
$newSourceVoucher = <<<'SOURCE'
                'voucher_id'=>(int)$p->id,
                'voucher_no'=>(string)$p->voucher_no,
                'vendor_id'=>(int)$p->vendor_id,
SOURCE;
am296_replace(
    $files['app/Services/VendorDebitSettlementService.php'],
    $oldSourceVoucher,
    $newSourceVoucher,
    'SOURCE_VOUCHER_NUMBER'
);

/* 4) Replace the one-reference purchase selector with multiple same-vendor payment references. */
$referenceView=<<<'BLADE'
{{-- AM296_VENDOR_MULTI_REFERENCE_ADJUSTMENT: choose multiple earlier payments from the selected vendor. --}}
@php
    $amRefSources=$amVendorDebitSources ?? [];
    $amOldMatches=old('am_matches',[]);
    if(!is_array($amOldMatches))$amOldMatches=[];
    if(!$amOldMatches && old('am_match_source')) {
        $amOldMatches=[['source_id'=>old('am_match_source'),'amount'=>old('am_match_amount')]];
    }
    if(!$amOldMatches)$amOldMatches=[['source_id'=>'','amount'=>'']];
@endphp
<div id="am-doc-reference" style="margin:12px 0;padding:14px;border:1px solid #b9cfe2;border-radius:10px;background:#f6faff">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <strong style="font-size:1rem;color:#183d61">Bill-wise Adjustment · Existing Vendor Payments</strong>
        <button type="button" id="am-match-add" class="btn small">＋ Add another payment</button>
    </div>
    <p style="margin:6px 0 12px;color:#536b82;font-size:.88rem">
        Select one or more earlier On Account / Advance / New Reference payments of this same vendor. Enter full or partial amounts. No new Cash / Bank payment is created.
    </p>
    <div id="am-match-rows" style="display:grid;gap:9px"></div>
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-top:10px;padding:10px 12px;border-radius:8px;background:#eaf3fb">
        <strong>Total adjustment selected</strong>
        <strong id="am-match-total" style="font-variant-numeric:tabular-nums">₹0.00</strong>
    </div>
    <input type="hidden" name="am_match_key" value="{{ old('am_match_key',(string)\Illuminate\Support\Str::uuid()) }}">
    <small id="am-match-hint" style="display:block;margin-top:9px;color:#536b82">
        Select a vendor first. Only that vendor's active, unused payment references will be shown.
    </small>
    @error('am_match_source')<div style="color:#a21b1b;margin-top:6px">{{ $message }}</div>@enderror
    @error('am_match_amount')<div style="color:#a21b1b;margin-top:6px">{{ $message }}</div>@enderror
    @error('am_matches')<div style="color:#a21b1b;margin-top:6px">{{ $message }}</div>@enderror
</div>
<template id="am-match-row-template">
    <div class="am-match-row" style="display:grid;grid-template-columns:minmax(240px,1.7fr) minmax(140px,.8fr) auto;gap:10px;align-items:end;padding:10px;border:1px solid #d6e3ef;border-radius:9px;background:#fff">
        <label style="display:grid;gap:5px;font-size:.86rem;font-weight:700;color:#334e68">
            Existing payment reference
            <select class="am-match-source" style="width:100%;min-height:40px">
                <option value="">Select payment reference</option>
            </select>
            <small class="am-match-available" style="font-weight:500;color:#61788e">Available: —</small>
        </label>
        <label style="display:grid;gap:5px;font-size:.86rem;font-weight:700;color:#334e68">
            Adjustment Amount ₹
            <input class="am-match-amount" type="number" min="0.01" step="0.01" placeholder="Enter amount" style="width:100%;min-height:40px" disabled>
            <small class="am-match-source-info" style="font-weight:500;color:#61788e">Select a payment first</small>
        </label>
        <button type="button" class="am-match-remove btn small" style="min-height:40px">Remove</button>
    </div>
</template>
<script>
(function(){
    'use strict';
    const box=document.getElementById('am-doc-reference');
    if(!box)return;
    const form=box.closest('form');
    const vendor=form?.querySelector('[name="vendor_id"]');
    const container=box.querySelector('#am-match-rows');
    const template=document.getElementById('am-match-row-template');
    const add=box.querySelector('#am-match-add');
    const total=box.querySelector('#am-match-total');
    const hint=box.querySelector('#am-match-hint');
    if(!form||!vendor||!container||!template||!add)return;

    const sources=@json($amRefSources);
    const oldMatches=@json($amOldMatches);
    const payNow=form.querySelector('[name="pay_now"]');
    const staff=form.querySelector('[name="staff_id"]');
    const sourceById=new Map(sources.map(s=>[String(s.voucher_id),s]));
    let sequence=0;

    const money=n=>'₹'+Number(n||0).toFixed(2);
    const typeName=t=>({ON_ACCOUNT:'ON ACCOUNT',ADVANCE:'ADVANCE',NEW_REFERENCE:'NEW REFERENCE'})[String(t||'')]||'VENDOR PAYMENT';
    const sourceLabel=s=>[
        String(s.voucher_no||'PAYMENT'),
        typeName(s.payment_type),
        String(s.date||''),
        String(s.original_reference||s.reference||'')
    ].filter(Boolean).join(' · ');

    function rowNodes(){return Array.from(container.querySelectorAll('.am-match-row'));}
    function chosenIds(except){
        const set=new Set();
        rowNodes().forEach(r=>{
            if(r===except)return;
            const id=r.querySelector('.am-match-source')?.value||'';
            if(id)set.add(String(id));
        });
        return set;
    }
    function selectedSource(row){
        const id=String(row.querySelector('.am-match-source')?.value||'');
        const s=sourceById.get(id);
        return s && String(s.vendor_id)===String(vendor.value) ? s : null;
    }
    function refreshOptions(row){
        const select=row.querySelector('.am-match-source');
        const current=String(select.value||'');
        const blocked=chosenIds(row);
        select.replaceChildren(new Option('Select payment reference',''));
        const vendorId=String(vendor.value||'');
        if(vendorId){
            sources.filter(s=>String(s.vendor_id)===vendorId && (!blocked.has(String(s.voucher_id)) || String(s.voucher_id)===current))
                .forEach(s=>{
                    const label=sourceLabel(s)+' · Paid '+money(s.paid)+' · Available '+money(s.available);
                    select.add(new Option(label,String(s.voucher_id)));
                });
        }
        select.value=current && Array.from(select.options).some(o=>o.value===current) ? current : '';
    }
    function refreshRow(row){
        const select=row.querySelector('.am-match-source');
        const amount=row.querySelector('.am-match-amount');
        const available=row.querySelector('.am-match-available');
        const sourceInfo=row.querySelector('.am-match-source-info');
        const s=selectedSource(row);
        amount.disabled=!s;
        amount.required=!!s;
        if(s){
            amount.max=Number(s.available).toFixed(2);
            available.textContent='Available balance: '+money(s.available);
            sourceInfo.textContent=sourceLabel(s)+' · Already adjusted '+money(s.used);
            const value=Number(amount.value||0);
            amount.setCustomValidity(value>Number(s.available)+0.0001?'Amount exceeds the available payment balance.':'');
        }else{
            amount.removeAttribute('max');
            amount.required=false;
            amount.value='';
            amount.setCustomValidity('');
            available.textContent='Available: —';
            sourceInfo.textContent=vendor.value?'Choose an available payment reference':'Select a vendor first';
        }
    }
    function refreshAll(){
        rowNodes().forEach(refreshOptions);
        rowNodes().forEach(refreshRow);
        let sum=0,hasSelection=false;
        rowNodes().forEach(row=>{
            const s=selectedSource(row);
            if(s){
                hasSelection=true;
                sum+=Math.max(0,Number(row.querySelector('.am-match-amount').value||0));
            }
        });
        total.textContent=money(sum);
        if(payNow){
            if(hasSelection && payNow.checked){
                payNow.checked=false;
                payNow.dispatchEvent(new Event('change',{bubbles:true}));
            }
            payNow.disabled=hasSelection;
        }
        const count=sources.filter(s=>String(s.vendor_id)===String(vendor.value)).length;
        hint.textContent=!vendor.value
            ? 'Select a vendor first. Only that vendor’s active, unused payment references will be shown.'
            : count
                ? count+' available reference(s) for this vendor. Fully adjusted, reversed and other-vendor payments are excluded.'
                : 'No unused On Account / Advance / New Reference payment is available for this vendor.';
        add.disabled=rowNodes().length>=30;
    }
    function addRow(seed){
        if(rowNodes().length>=30)return;
        const fragment=template.content.cloneNode(true);
        const row=fragment.querySelector('.am-match-row');
        const index=sequence++;
        const select=row.querySelector('.am-match-source');
        const amount=row.querySelector('.am-match-amount');
        select.name='am_matches['+index+'][source_id]';
        amount.name='am_matches['+index+'][amount]';
        container.appendChild(fragment);
        const added=container.lastElementChild;
        if(seed && seed.source_id)added.querySelector('.am-match-source').value=String(seed.source_id);
        if(seed && seed.amount!==undefined && seed.amount!==null)added.querySelector('.am-match-amount').value=String(seed.amount);
        added.querySelector('.am-match-source').addEventListener('change',()=>{
            added.querySelector('.am-match-amount').value='';
            refreshAll();
            if(!added.querySelector('.am-match-amount').disabled)added.querySelector('.am-match-amount').focus();
        });
        added.querySelector('.am-match-amount').addEventListener('input',refreshAll);
        added.querySelector('.am-match-remove').addEventListener('click',()=>{
            added.remove();
            refreshAll();
        });
        refreshAll();
    }
    vendor.addEventListener('change',()=>{
        rowNodes().forEach(row=>{
            row.querySelector('.am-match-source').value='';
            row.querySelector('.am-match-amount').value='';
        });
        refreshAll();
    });
    add.addEventListener('click',()=>addRow({}));
    form.addEventListener('submit',e=>{
        const seen=new Set();
        let invalid=false,hasSelection=false;
        rowNodes().forEach(row=>{
            const id=String(row.querySelector('.am-match-source').value||'');
            const amount=Number(row.querySelector('.am-match-amount').value||0);
            const s=selectedSource(row);
            if(!id && amount>0)invalid=true;
            if(id){
                hasSelection=true;
                if(!s || !amount || amount>Number(s.available)+0.0001 || seen.has(id))invalid=true;
                seen.add(id);
            }
        });
        if(hasSelection && staff && staff.value)invalid=true;
        if(invalid){
            e.preventDefault();
            alert(staff && staff.value
                ? 'Select Vendor only, not Staff, for a vendor payment adjustment.'
                : 'Check each selected payment and adjustment amount. Do not repeat the same payment reference.');
        }
    });

    if(Array.isArray(oldMatches) && oldMatches.length)oldMatches.forEach(m=>addRow(m||{}));
    else addRow({});
    refreshAll();
})();
</script>
BLADE;
$files['resources/views/finance/vendor-document-reference.blade.php']=$referenceView;

/* 5) Accept up to 30 distinct old payment references, including partial amounts. */
$documentService=<<<'PHP'
<?php
namespace App\Services;

use App\Models\WorkshopExpense;
use App\Models\WorkshopPaymentVoucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Existing vendor debit balances, allocated to documents without new cash. */
final class VendorDocumentDebitService
{
    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['am_match_source'=>$message]);
    }

    public function sources(): array
    {
        return Schema::hasTable('workshop_vendor_debit_uses')
            ? app(VendorDebitSettlementService::class)->sources()
            : [];
    }

    /**
     * Supports the new multi-reference UI and legacy single-reference callers.
     * Each amount is validated in paise and all references are unique.
     */
    public function request(Request $request): ?array
    {
        $data=$request->validate([
            'am_matches'=>['nullable','array','max:30'],
            'am_matches.*.source_id'=>['nullable','integer','min:1'],
            'am_matches.*.amount'=>['nullable','numeric','gt:0','max:99999999.99','regex:/^\d+(?:\.\d{1,2})?$/D'],
            'am_match_source'=>['nullable','integer','min:1'],
            'am_match_amount'=>['nullable','numeric','gt:0','max:99999999.99','regex:/^\d+(?:\.\d{1,2})?$/D'],
            'am_match_key'=>['nullable','uuid'],
        ]);

        $raw=[];
        foreach(($data['am_matches']??[]) as $row){
            if(!is_array($row))$this->reject('Invalid vendor payment reference row.');
            $id=(int)($row['source_id']??0);
            $amount=$row['amount']??null;
            if($id<=0 && ($amount===null || $amount===''))continue;
            if($id<=0)$this->reject('Select an existing payment reference for every entered amount.');
            if($amount===null || $amount==='')$this->reject('Enter an adjustment amount for every selected payment.');
            $raw[]=['voucher_id'=>$id,'amount'=>(float)$amount];
        }

        // Backward compatibility for older single-reference forms.
        if(!$raw && !empty($data['am_match_source'])){
            if(empty($data['am_match_amount']))$this->reject('Enter the adjustment amount for the selected payment.');
            $raw[]=['voucher_id'=>(int)$data['am_match_source'],'amount'=>(float)$data['am_match_amount']];
        }elseif(!$raw && !empty($data['am_match_amount'])){
            $this->reject('Select an existing payment reference.');
        }

        if(!$raw)return null;
        if(empty($data['am_match_key']))$this->reject('Reload the form to create a new adjustment request.');
        $debits=app(VendorDebitSettlementService::class)->parseAllocations($raw);
        return ['debits'=>$debits,'key'=>(string)$data['am_match_key']];
    }

    private function check(array $match): array
    {
        $debits=$match['debits']??[];
        if(!$debits && isset($match['source_id'],$match['amount'])){
            $debits=app(VendorDebitSettlementService::class)->parseAllocations([
                ['voucher_id'=>$match['source_id'],'amount'=>$match['amount']]
            ]);
        }
        if(!is_array($debits) || !$debits)$this->reject('Select at least one available existing vendor payment.');
        if(!\Illuminate\Support\Str::isUuid((string)($match['key']??'')))
            $this->reject('Reload form: invalid reference request identity.');
        return $debits;
    }

    private function unused(array $match): void
    {
        $key=(string)($match['key']??'');
        if(DB::table('workshop_payment_allocations')->where('request_key',$key)->exists()
            || DB::table('workshop_payment_vouchers')->where('request_key',$key)->exists())
            $this->reject('This reference adjustment was already saved. Check the document register before submitting again.');
    }

    public function purchase(string $batch,int $vendorId,array $match,string $actor): WorkshopPaymentVoucher
    {
        if(DB::transactionLevel()<1)$this->reject('Purchase reference requires an atomic document transaction.');
        $debits=$this->check($match);
        $this->unused($match);
        $rows=DB::table('workshop_purchases')
            ->whereRaw("COALESCE(NULLIF(purchase_batch_no,''),purchase_no)=?",[$batch])
            ->where('purchase_type','PART')
            ->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")
            ->lockForUpdate()->get();
        if($rows->isEmpty() || $rows->contains(fn($r)=>(int)$r->vendor_id!==$vendorId))
            $this->reject('Purchase bill vendor mismatch.');

        $adjustment=round(array_sum($debits)/100,2);
        $vendorDebits=[];
        foreach($debits as $sourceId=>$cents){
            $vendorDebits[]=['voucher_id'=>(int)$sourceId,'amount'=>round($cents/100,2)];
        }
        $voucher=app(MultiPurchasePaymentService::class)->save([
            'source_type'=>'PURCHASE_INVOICE',
            'amount'=>0,
            'payment_mode'=>'Cash',
            'payment_date'=>now('Asia/Kolkata')->toDateString(),
            'request_key'=>$match['key'],
            'allocations'=>[['ref'=>$batch,'amount'=>$adjustment]],
            'vendor_debits'=>$vendorDebits,
            'notes'=>'Against existing vendor payment(s); reference allocation only. No new cash/bank payment.',
        ],$actor);

        if(!DB::table('workshop_payment_allocations')->where('payment_voucher_id',$voucher->id)
            ->where('purchase_ref',$batch)->where('request_key',$match['key'])->exists())
            $this->reject('Duplicate adjustment request; purchase was not saved.');
        return $voucher;
    }

    public function expense(int $expenseId,array $match,string $actor): WorkshopPaymentVoucher
    {
        if(DB::transactionLevel()<1)$this->reject('Expense reference requires an atomic document transaction.');
        $debits=$this->check($match);
        $this->unused($match);
        $expense=WorkshopExpense::query()->where('record_status','ACTIVE')->lockForUpdate()->find($expenseId);
        if(!$expense || (int)$expense->vendor_id<=0 || (int)($expense->staff_id??0)>0)
            $this->reject('Select the same Vendor Master as the original payment; Staff expenses cannot use vendor debit.');
        $vendorId=(int)$expense->vendor_id;
        $vendor=DB::table('workshop_vendors')->where('id',$vendorId)->where('active',1)->lockForUpdate()->first();
        if(!$vendor)$this->reject('Selected vendor is inactive or missing.');
        $ref='EXPENSE_VOUCHER::'.$expenseId;
        $paid=(float)DB::table('workshop_payment_vouchers')->where('record_status','ACTIVE')
            ->where('source_type','EXPENSE_VOUCHER')->where('source_id',$expenseId)->sum('amount')
            +(float)DB::table('workshop_payment_allocations as a')
                ->join('workshop_payment_vouchers as p','p.id','=','a.payment_voucher_id')
                ->where('p.record_status','ACTIVE')->where('a.purchase_ref',$ref)->sum('a.amount');
        $totalCents=array_sum($debits);
        $outstandingCents=(int)round(((float)$expense->total_amount-$paid)*100);
        if($outstandingCents<$totalCents)$this->reject('Adjustment exceeds the expense outstanding.');
        $debit=app(VendorDebitSettlementService::class);
        $debit->lockAndValidate($vendorId,$debits);
        $this->unused($match);

        $voucher=WorkshopPaymentVoucher::query()->create([
            'payment_date'=>now('Asia/Kolkata')->toDateString(),
            'source_type'=>'EXPENSE_VOUCHER','source_id'=>$expenseId,'source_reference'=>'VENDOR_DEBIT_EXPENSE',
            'job_card_id'=>$expense->job_card_id,'payee_type'=>'VENDOR','vendor_id'=>$vendorId,
            'payee_name'=>mb_substr((string)$vendor->vendor_name,0,180),'amount'=>0,'payment_mode'=>'Cash',
            'notes'=>'Against existing vendor payment(s); reference allocation only. No new cash/bank payment.',
            'record_status'=>'ACTIVE','created_by'=>$actor,'request_key'=>$match['key'],
        ]);
        $voucher->voucher_no='PAY-'.now('Asia/Kolkata')->format('Ymd').'-'.str_pad((string)$voucher->id,6,'0',STR_PAD_LEFT);
        $voucher->save();
        DB::table('workshop_payment_allocations')->insert([
            'payment_voucher_id'=>$voucher->id,'purchase_ref'=>$ref,'amount'=>round($totalCents/100,2),
            'request_key'=>$match['key'],'created_at'=>now(),'updated_at'=>now(),
        ]);
        $debit->recordUses($vendorId,(int)$voucher->id,$match['key'],$debits);
        app(ExpensePaymentService::class)->refreshExpensePaymentStatus($expenseId);
        return $voucher;
    }

    // Do not invalidate accounting matches by silently changing/deleting a bill.
    // The linked zero-cash adjustment can first be voided through existing audit controls.
    public function protectParts(int $purchaseId): void
    {
        $p=DB::table('workshop_purchases')->where('id',$purchaseId)->lockForUpdate()->first();
        if(!$p || $p->purchase_type!=='PART')return;
        $ref=$p->purchase_batch_no ?: $p->purchase_no;
        DB::table('workshop_purchases')->whereRaw("COALESCE(NULLIF(purchase_batch_no,''),purchase_no)=?",[$ref])
            ->where('purchase_type','PART')->orderBy('id')->lockForUpdate()->get();
        $active=DB::table('workshop_payment_allocations as a')
            ->join('workshop_payment_vouchers as v','v.id','=','a.payment_voucher_id')
            ->join('workshop_vendor_debit_uses as u','u.settlement_payment_voucher_id','=','v.id')
            ->where('a.purchase_ref',$ref)->where('v.record_status','ACTIVE')
            ->where('v.amount',0)->value('v.voucher_no');
        if($active)$this->reject('Void linked reference adjustment '.$active.' before editing/deleting this Purchase Bill. Original payment balance will be restored.');
    }
}
PHP;
am296_replace($files['app/Services/VendorDocumentDebitService.php'],$files['app/Services/VendorDocumentDebitService.php'],$documentService,'MULTI_REFERENCE_DOCUMENT_SERVICE');

/* 6) Keep success messaging focused on the purchase and allocation, not the internal zero-cash voucher number. */
$oldMessage = <<<'PHP'
return redirect()->route('erp.purchases.show', ['purchase'=>$firstId])
            ->with('success', 'Purchase batch '.$result['batch_no'].' saved successfully.'.(!empty($result['reference_settlement'])?' Existing payment adjusted via '.$result['reference_settlement'].'; no new cash.':''));
PHP;
$newMessage = <<<'PHP'
return redirect()->route('erp.purchases.show', ['purchase'=>$firstId])
            ->with('success', 'Purchase batch '.$result['batch_no'].' saved successfully.'.(!empty($result['reference_settlement'])?' Existing vendor payment(s) allocated; no new cash/bank payment.':''));
PHP;
am296_replace($files['app/Http/Controllers/Web/AdminPurchasePageController.php'],$oldMessage,$newMessage,'PURCHASE_SUCCESS_MESSAGE');

$backup=$root.'/storage/app/am-backups/AM296_VENDOR_LEDGER_MULTI_ADJUSTMENT';
if(!is_dir($backup)&&!mkdir($backup,0700,true)&&!is_dir($backup))throw new RuntimeException('AM296_STOP_BACKUP_DIR');
$written=[];
try{
    foreach($files as $relative=>$contents){
        $path=base_path($relative);
        $backupFile=$backup.'/'.str_replace('/','__',$relative).'.before';
        if(!is_file($backupFile)&&!copy($path,$backupFile))throw new RuntimeException('AM296_STOP_BACKUP_FAILED_'.$relative);
        $tmp=tempnam(dirname($path),'.am296_');
        if($tmp===false)throw new RuntimeException('AM296_STOP_TEMP_FILE_'.$relative);
        try{
            if(file_put_contents($tmp,$contents,LOCK_EX)===false)throw new RuntimeException('AM296_STOP_TEMP_WRITE_'.$relative);
            chmod($tmp,fileperms($path)&0777);
            if(!rename($tmp,$path))throw new RuntimeException('AM296_STOP_ATOMIC_REPLACE_'.$relative);
        }finally{if(is_file($tmp))@unlink($tmp);}
        $written[]=$relative;
    }
    \Illuminate\Support\Facades\Artisan::call('view:clear');
    am296_verify();
    echo "AM296_VENDOR_LEDGER_TWO_ROWS_AND_MULTI_REFERENCE_ADJUSTMENT_UPDATED\n";
}catch(Throwable $e){
    foreach($written as $relative){
        $path=base_path($relative);
        $backupFile=$backup.'/'.str_replace('/','__',$relative).'.before';
        if(is_file($backupFile))copy($backupFile,$path);
    }
    try{\Illuminate\Support\Facades\Artisan::call('view:clear');}catch(Throwable $ignored){}
    throw $e;
}

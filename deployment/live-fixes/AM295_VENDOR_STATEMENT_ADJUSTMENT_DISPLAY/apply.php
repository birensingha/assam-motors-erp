<?php
declare(strict_types=1);
/**
 * AM295: show bill-wise reference adjustments in Vendor Ledger.
 * Presentation-only: no financial rows are inserted, updated, or deleted.
 */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){
    fwrite(STDERR,"AM295_STOP_NOT_STAGING_ERP\n");exit(2);
}
chdir($root);
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$servicePath=base_path('app/Services/VendorService.php');
$viewPath=base_path('resources/views/vendors/ledger.blade.php');
if(!is_file($servicePath)||!is_file($viewPath))throw new RuntimeException('AM295_STOP_TARGET_FILE_MISSING');
$service=file_get_contents($servicePath);
$view=file_get_contents($viewPath);
if(!is_string($service)||!is_string($view))throw new RuntimeException('AM295_STOP_TARGET_READ_FAILED');
$marker='AM295_VENDOR_STATEMENT_ADJUSTMENT_DISPLAY';
function am295_ok(bool $v,string $name):void{
    if(!$v)throw new RuntimeException('AM295_VERIFY_FAIL_'.$name);
    echo "AM295_VERIFY_PASS_{$name}\n";
}
function am295_replace(string &$source,string $old,string $new,string $name):void{
    $n=substr_count($source,$old);
    echo "AM295_ANCHOR_{$name}=".($n===1?'PASS':'FAIL_'.$n)."\n";
    if($n!==1)throw new RuntimeException('AM295_STOP_SOURCE_DRIFT_'.$name);
    $source=str_replace($old,$new,$source);
}
function am295_verify():void{
    $service=file_get_contents(base_path('app/Services/VendorService.php'));
    $view=file_get_contents(base_path('resources/views/vendors/ledger.blade.php'));
    am295_ok(str_contains($service,'AM295_VENDOR_STATEMENT_ADJUSTMENT_DISPLAY'),'SERVICE_MARKER');
    am295_ok(str_contains($service,'as adjusted_amount'),'ADJUSTED_AMOUNT_QUERY');
    am295_ok(str_contains($service,'as adjusted_source'),'ADJUSTED_SOURCE_QUERY');
    am295_ok(str_contains($view,'Adjusted Amount'),'VIEW_COLUMN_HEADER');
    am295_ok(str_contains($view,chr(36)."e['adjusted_amount'] ?? 0"),'VIEW_AMOUNT_BINDING');
    am295_ok(str_contains($view,'$e[\'adjusted_source\']'),'VIEW_SOURCE_BINDING');
    $compiled=app('blade.compiler')->compileString($view);
    am295_ok(is_string($compiled)&&strlen($compiled)>strlen($view),'BLADE_COMPILE');
    $data=app(\App\Services\VendorService::class)->ledger(12,'2026-12-30','2026-12-30');
    $byNo=[];foreach($data['entries']??[] as $entry)$byNo[(string)($entry['entry_no']??'')]=$entry;
    am295_ok(isset($byNo['PB-261230183423-398']),'SAMPLE_PURCHASE_PRESENT');
    am295_ok(abs((float)$byNo['PB-261230183423-398']['credit']-1284.00)<0.005,'SAMPLE_PURCHASE_CREDIT');
    am295_ok(isset($byNo['PAY-20261230-000169']),'SOURCE_PAYMENT_PRESENT');
    am295_ok(abs((float)$byNo['PAY-20261230-000169']['debit']-1284.00)<0.005,'SOURCE_PAYMENT_REMAINS_1284');
    am295_ok(isset($byNo['PAY-20261230-000171']),'SETTLEMENT_VOUCHER_PRESENT');
    $adj=$byNo['PAY-20261230-000171'];
    am295_ok(($adj['entry_type']??'')==='ADJUSTMENT','SETTLEMENT_LABEL');
    am295_ok(abs((float)($adj['adjusted_amount']??0)-1284.00)<0.005,'SETTLEMENT_ADJUSTED_AMOUNT');
    am295_ok(str_contains((string)($adj['adjusted_source']??''),'PAY-20261230-000169'),'SOURCE_PAYMENT_REFERENCE');
    am295_ok(abs((float)$adj['debit'])<0.005 && abs((float)$adj['credit'])<0.005,'NO_DOUBLE_COUNT_IN_LEDGER');
    am295_ok(abs((float)$adj['balance']-22017.00)<0.005,'OUTSTANDING_UNCHANGED');
    am295_ok(abs((float)$byNo['PAY-20261230-000169']['balance']-22017.00)<0.005,'PAYMENT_BALANCE_UNCHANGED');
    echo "AM295_READ_ONLY_LEDGER_VERIFICATION_COMPLETE_NO_FINANCIAL_WRITES\n";
}
if(str_contains($service,$marker) && str_contains($view,$marker)){
    am295_verify();
    echo "AM295_VENDOR_STATEMENT_ADJUSTMENT_DISPLAY_ALREADY_APPLIED\n";
    exit(0);
}
$oldSelect=<<<'PHP'
        $unifiedPayments = $upq->select(['p.id','p.voucher_no as entry_no','p.payment_date as entry_date','p.amount','p.payment_mode','p.reference_no','p.notes','p.source_type','p.source_reference','jc.job_no','jc.vehicle_reg_no'])->orderBy('p.payment_date')->orderBy('p.id')->get();
PHP;
$newSelect=<<<'PHP'
        // AM295_VENDOR_STATEMENT_ADJUSTMENT_DISPLAY: informational only; never include this amount in debit/credit totals.
        $adjustmentFields = \Illuminate\Support\Facades\Schema::hasTable('workshop_vendor_debit_uses')
            ? [
                DB::raw("(SELECT COALESCE(SUM(u.amount),0) FROM workshop_vendor_debit_uses u JOIN workshop_payment_vouchers src ON src.id=u.source_payment_voucher_id AND src.record_status='ACTIVE' WHERE u.settlement_payment_voucher_id=p.id AND u.vendor_id=p.vendor_id) as adjusted_amount"),
                DB::raw("(SELECT GROUP_CONCAT(src.voucher_no ORDER BY src.id SEPARATOR ', ') FROM workshop_vendor_debit_uses u JOIN workshop_payment_vouchers src ON src.id=u.source_payment_voucher_id AND src.record_status='ACTIVE' WHERE u.settlement_payment_voucher_id=p.id AND u.vendor_id=p.vendor_id) as adjusted_source"),
            ]
            : [DB::raw('0 as adjusted_amount'), DB::raw("'' as adjusted_source")];
        $unifiedPayments = $upq->select(array_merge(['p.id','p.voucher_no as entry_no','p.payment_date as entry_date','p.amount','p.payment_mode','p.reference_no','p.notes','p.source_type','p.source_reference','jc.job_no','jc.vehicle_reg_no'], $adjustmentFields))->orderBy('p.payment_date')->orderBy('p.id')->get();
PHP;
am295_replace($service,$oldSelect,$newSelect,'UNIFIED_PAYMENT_SELECT');
$oldEntry=<<<'PHP'
            $entries[]=['sort_date'=>(string)$r->entry_date,'sort_type'=>2,'id'=>(int)$r->id,'date'=>(string)$r->entry_date,'entry_no'=>$r->entry_no,'entry_type'=>'PAYMENT','payment_kind'=>'UNIFIED','description'=>str_replace('_',' ',$r->source_type).($r->source_reference?' · '.$r->source_reference:'').($r->notes?' · '.$r->notes:''),'invoice_no'=>'','job_no'=>$r->job_no,'vehicle_reg_no'=>$r->vehicle_reg_no,'payment_mode'=>$r->payment_mode,'reference_no'=>$r->reference_no,'debit'=>$amt,'credit'=>0.0];
PHP;
$newEntry=<<<'PHP'
            $adjustedAmount=round((float)($r->adjusted_amount ?? 0),2);
            $adjustedSource=trim((string)($r->adjusted_source ?? ''));
            $entries[]=['sort_date'=>(string)$r->entry_date,'sort_type'=>2,'id'=>(int)$r->id,'date'=>(string)$r->entry_date,'entry_no'=>$r->entry_no,'entry_type'=>$adjustedAmount>0?'ADJUSTMENT':'PAYMENT','payment_kind'=>'UNIFIED','description'=>str_replace('_',' ',$r->source_type).($r->source_reference?' · '.$r->source_reference:'').($r->notes?' · '.$r->notes:''),'invoice_no'=>'','job_no'=>$r->job_no,'vehicle_reg_no'=>$r->vehicle_reg_no,'payment_mode'=>$r->payment_mode,'reference_no'=>$r->reference_no,'debit'=>$amt,'credit'=>0.0,'adjusted_amount'=>$adjustedAmount,'adjusted_source'=>$adjustedSource];
PHP;
am295_replace($service,$oldEntry,$newEntry,'UNIFIED_PAYMENT_LEDGER_ENTRY');
$oldHeader='<th class="num">Debit / Payment</th><th class="num">Credit / Purchase</th>';
$newHeader='<th class="num">Debit / Payment</th><th class="num">Adjusted Amount</th><th class="num">Credit / Purchase</th>';
am295_replace($view,$oldHeader,$newHeader,'LEDGER_TABLE_HEADER');
$oldCells=<<<'HTML'
<td class="num">{{ $e['debit'] ? '₹'.number_format((float)$e['debit'],2) : '—' }}</td><td class="num">{{ $e['credit'] ? '₹'.number_format((float)$e['credit'],2) : '—' }}</td>
HTML;
$newCells=<<<'HTML'
<td class="num">{{ $e['debit'] ? '₹'.number_format((float)$e['debit'],2) : '—' }}</td><td class="num">@if(($e['adjusted_amount'] ?? 0) > 0)₹{{ number_format((float)$e['adjusted_amount'],2) }}@if(!empty($e['adjusted_source']))<br><small>Against {{ $e['adjusted_source'] }}</small>@endif @else—@endif</td><td class="num">{{ $e['credit'] ? '₹'.number_format((float)$e['credit'],2) : '—' }}</td>
HTML;
am295_replace($view,$oldCells,$newCells,'LEDGER_TABLE_AMOUNT_CELLS');
am295_replace($view,'colspan="8" class="empty"','colspan="9" class="empty"','EMPTY_TABLE_COLSPAN');
$view=str_replace("@section('content')","@section('content')\n{{-- AM295_VENDOR_STATEMENT_ADJUSTMENT_DISPLAY: informational column only; not part of running balance. --}}",$view);
$backup=$root.'/storage/app/am-backups/AM295_VENDOR_STATEMENT_ADJUSTMENT_DISPLAY';
if(!is_dir($backup)&&!mkdir($backup,0700,true)&&!is_dir($backup))throw new RuntimeException('AM295_STOP_BACKUP_DIR');
foreach([[$servicePath,$service],[$viewPath,$view]] as [$path,$contents]){
    $base=basename($path);
    $backupFile=$backup.'/'.$base.'.before';
    if(!is_file($backupFile)&&!copy($path,$backupFile))throw new RuntimeException('AM295_STOP_BACKUP_FAILED_'.$base);
    $tmp=tempnam(dirname($path),'.am295_');
    if($tmp===false)throw new RuntimeException('AM295_STOP_TEMP_FILE_'.$base);
    try{
        if(file_put_contents($tmp,$contents,LOCK_EX)===false)throw new RuntimeException('AM295_STOP_TEMP_WRITE_'.$base);
        chmod($tmp,fileperms($path)&0777);
        if(!rename($tmp,$path))throw new RuntimeException('AM295_STOP_ATOMIC_REPLACE_'.$base);
    }finally{if(is_file($tmp))@unlink($tmp);}
}
try{
    \Illuminate\Support\Facades\Artisan::call('view:clear');
    am295_verify();
    echo "AM295_VENDOR_STATEMENT_ADJUSTMENT_DISPLAY_UPDATED\n";
}catch(Throwable $e){
    foreach([[$servicePath,'VendorService.php'],[$viewPath,'ledger.blade.php']] as [$path,$base]){
        $backupFile=$backup.'/'.$base.'.before';
        if(is_file($backupFile))copy($backupFile,$path);
    }
    try{\Illuminate\Support\Facades\Artisan::call('view:clear');}catch(Throwable $ignored){}
    throw $e;
}

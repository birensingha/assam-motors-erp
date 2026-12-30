<?php
declare(strict_types=1);
/**
 * AM294: clarify vendor-wise existing debit references in Parts Purchase.
 * UI-only. No voucher, purchase, allocation, or ledger write.
 */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){
    fwrite(STDERR,"AM294_STOP_NOT_STAGING_ERP\n");exit(2);
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$relative='resources/views/finance/vendor-document-reference.blade.php';
$path=$root.'/'.$relative;
if(!is_file($path))throw new RuntimeException('AM294_STOP_VIEW_MISSING');
$source=file_get_contents($path);
if(!is_string($source) || !str_contains($source,'AM_VENDOR_DOCUMENT_REFERENCE_V1'))throw new RuntimeException('AM294_STOP_WRONG_VIEW');
function am294_ok(bool $v,string $m):void{
    if(!$v)throw new RuntimeException('AM294_VERIFY_FAIL_'.$m);
    echo "AM294_VERIFY_PASS_{$m}\n";
}
function am294_verify(string $path):void{
    $view=file_get_contents($path);
    am294_ok(is_string($view)&&substr_count($view,'AM294_VENDOR_BILLWISE_LABELS')===1,'UI_MARKER');
    am294_ok(str_contains($view,'rows.filter(x=>String(x.vendor_id)===vendorId)'),'CLIENT_VENDOR_FILTER');
    am294_ok(str_contains($view,'String(x.vendor_id)===String(vendor.value)'),'CLIENT_SELECTED_VENDOR_MATCH');
    am294_ok(str_contains($view,'sourceLabel(x)'),'VENDOR_TYPE_REFERENCE_LABEL');
    am294_ok(str_contains($view,'s.original_reference||s.reference'),'ORIGINAL_REFERENCE_HINT');
    am294_ok(str_contains($view,'Other vendors are excluded'),'OTHER_VENDOR_NOTICE');
    $compiled=app('blade.compiler')->compileString($view);
    am294_ok(is_string($compiled)&&strlen($compiled)>strlen($view),'BLADE_COMPILE');
    am294_ok(\Illuminate\Support\Facades\Schema::hasTable('workshop_vendor_debit_uses'),'DEBIT_USE_TABLE');
    $svc=app(\App\Services\VendorDebitSettlementService::class);
    $sources=$svc->sources(33);
    am294_ok(count($sources)>=1,'SHYAM_VENDOR_HAS_AVAILABLE_DEBITS');
    foreach($sources as $s)am294_ok((int)$s['vendor_id']===33,'ALL_SOURCES_SAME_VENDOR');
    $target=null;foreach($sources as $s)if((int)$s['voucher_id']===170)$target=$s;
    am294_ok(is_array($target),'SHYAM_863_REFERENCE_PRESENT');
    am294_ok(abs((float)$target['available']-863.00)<0.005,'SHYAM_863_AVAILABLE');
    am294_ok(($target['payment_type']??'')==='NEW_REFERENCE','SHYAM_REFERENCE_TYPE');
    am294_ok(($target['original_reference']??'')==='NR-20261230-398DA1E26E30','SHYAM_ORIGINAL_REFERENCE');
    $batch=\Illuminate\Support\Facades\DB::table('workshop_purchase_batches')->where('batch_no','PB-261230173955-796')->first();
    $voucher=\Illuminate\Support\Facades\DB::table('workshop_payment_vouchers')->where('voucher_no','PAY-20261230-000170')->first();
    am294_ok($batch && (int)$batch->vendor_id===33 && abs((float)$batch->grand_total-863.00)<0.005,'PURCHASE_VENDOR_AND_TOTAL_UNCHANGED');
    am294_ok($voucher && (int)$voucher->vendor_id===33 && $voucher->payee_type==='VENDOR' && abs((float)$voucher->amount-863.00)<0.005,'PAYMENT_VENDOR_AND_AMOUNT_UNCHANGED');
    \Illuminate\Support\Facades\DB::beginTransaction();
    try{$svc->lockAndValidate(33,[170=>86300]);\Illuminate\Support\Facades\DB::rollBack();am294_ok(true,'SAME_VENDOR_863_VALIDATION');}
    catch(Throwable $e){if(\Illuminate\Support\Facades\DB::transactionLevel()>0)\Illuminate\Support\Facades\DB::rollBack();throw $e;}
    \Illuminate\Support\Facades\DB::beginTransaction();
    try{
        $svc->lockAndValidate(999999,[170=>1]);
        \Illuminate\Support\Facades\DB::rollBack();
        throw new RuntimeException('AM294_VERIFY_FAIL_CROSS_VENDOR_ACCEPTED');
    }catch(\Illuminate\Validation\ValidationException $e){
        if(\Illuminate\Support\Facades\DB::transactionLevel()>0)\Illuminate\Support\Facades\DB::rollBack();
        am294_ok(true,'CROSS_VENDOR_REJECTED');
    }
}
$marker='AM294_VENDOR_BILLWISE_LABELS';
if(substr_count($source,$marker)>0){
    am294_verify($path);
    echo "AM294_VENDOR_BILLWISE_LABELS_ALREADY_APPLIED\n";
    exit(0);
}
$updated=str_replace(["\r\n","\r"],"\n",$source);
$replace=function(string $old,string $new,string $name,int $count=1)use(&$updated):void{
    $n=substr_count($updated,$old);
    echo "AM294_ANCHOR_{$name}=".($n===$count?'PASS':'FAIL_'.$n)."\n";
    if($n!==$count)throw new RuntimeException('AM294_STOP_SOURCE_DRIFT_'.$name);
    $updated=str_replace($old,$new,$updated);
};
$choicePattern='/([ \t]*)function choice\(\)\{\R[ \t]*return rows\.find\(x=>String\(x\.voucher_id\)===ref\.value && String\(x\.vendor_id\)===String\(vendor\.value\)\);\R[ \t]*\}/';
$choiceCount=0;
$updated=preg_replace_callback($choicePattern,function($m){
    $i=$m[1];
    return $i."/* AM294_VENDOR_BILLWISE_LABELS: show actual vendor and payment purpose. */\n".
        $i."const typeName = type => ({ON_ACCOUNT:'ON ACCOUNT',ADVANCE:'ADVANCE',NEW_REFERENCE:'NEW REFERENCE'})[String(type||'')] || 'VENDOR PAYMENT';\n".
        $i."const sourceLabel = s => [String(s.vendor_name||'Vendor'),typeName(s.payment_type),String(s.reference||'')].filter(Boolean).join(' · ');\n".
        $i."const vendorText = () => { const opt=vendor.options[vendor.selectedIndex]; return opt ? opt.textContent.trim() : 'selected vendor'; };\n".
        $i."function choice(){\n".$i."     return rows.find(x=>String(x.voucher_id)===ref.value && String(x.vendor_id)===String(vendor.value));\n".$i."  }";
},$updated,1,$choiceCount);
echo 'AM294_ANCHOR_LABEL_HELPERS='.($choiceCount===1?'PASS':'FAIL_'.$choiceCount)."\n";
if($choiceCount!==1)throw new RuntimeException('AM294_STOP_SOURCE_DRIFT_LABEL_HELPERS');
$replace(
"       hint.textContent='Against Reference · '+s.reference+' · Available ₹'+Number(s.available).toFixed(2)+' · No new cash payment.';",
"       hint.textContent='Selected: '+sourceLabel(s)+' · Original source ref '+String(s.original_reference||s.reference||'—')+' · Available ₹'+Number(s.available).toFixed(2)+' · No new cash payment.';",
'SELECTED_SOURCE_HINT'
);
$unselectedPattern="/([ \t]*)hint\.textContent='Select an available existing payment to adjust\. Leave blank to save unpaid\.';/";
$unselectedCount=0;
$updated=preg_replace_callback($unselectedPattern,function($m){$i=$m[1];return $i."hint.textContent=vendor.value ? 'Showing only '+vendorText()+' debit references. Select one to adjust, or leave blank to save unpaid.' : 'Select a vendor first; only that vendor’s available debit references will appear.';";},$updated,1,$unselectedCount);
echo 'AM294_ANCHOR_UNSELECTED_VENDOR_HINT='.($unselectedCount===1?'PASS':'FAIL_'.$unselectedCount)."\n";
if($unselectedCount!==1)throw new RuntimeException('AM294_STOP_SOURCE_DRIFT_UNSELECTED_VENDOR_HINT');
$optionPattern="/([ \t]*)const label='Against Reference · '\+x\.reference\+' · ₹'\+Number\(x\.available\)\.toFixed\(2\);/";
$optionCount=0;
$updated=preg_replace_callback($optionPattern,function($m){return $m[1]."const label=sourceLabel(x)+' · ₹'+Number(x.available).toFixed(2)+' available';";},$updated,1,$optionCount);
echo 'AM294_ANCHOR_OPTION_VENDOR_TYPE_LABEL='.($optionCount===1?'PASS':'FAIL_'.$optionCount)."\n";
if($optionCount!==1)throw new RuntimeException('AM294_STOP_SOURCE_DRIFT_OPTION_VENDOR_TYPE_LABEL');
$emptyPattern="/([ \t]*)if\(ref\.options\.length===1\)hint\.textContent=vendorId\?'No unused vendor payment references available\.'\:'Select a vendor first\.';/";
$emptyCount=0;
$updated=preg_replace_callback($emptyPattern,function($m){$i=$m[1];return $i."if(ref.options.length===1)hint.textContent=vendorId?'No unused debit references available for '+vendorText()+'.':'Select a vendor first.';\n".$i."else hint.textContent='Showing '+(ref.options.length-1)+' available debit reference(s) for '+vendorText()+'. Other vendors are excluded.';";},$updated,1,$emptyCount);
echo 'AM294_ANCHOR_EMPTY_AND_COUNT_HINT='.($emptyCount===1?'PASS':'FAIL_'.$emptyCount)."\n";
if($emptyCount!==1)throw new RuntimeException('AM294_STOP_SOURCE_DRIFT_EMPTY_AND_COUNT_HINT');
if($updated===$source)throw new RuntimeException('AM294_STOP_NO_SOURCE_CHANGE');
if(substr_count($updated,$marker)!==1)throw new RuntimeException('AM294_STOP_MARKER_COUNT');
if(!str_contains($updated,"rows.filter(x=>String(x.vendor_id)===vendorId)"))throw new RuntimeException('AM294_STOP_VENDOR_FILTER_REMOVED');
if(!str_contains($updated,"String(x.vendor_id)===String(vendor.value)"))throw new RuntimeException('AM294_STOP_VENDOR_SELECTION_GUARD_REMOVED');
$backup=$root.'/storage/app/am-backups/AM294_VENDOR_BILLWISE_CLARITY';
if(!is_dir($backup) && !mkdir($backup,0700,true) && !is_dir($backup))throw new RuntimeException('AM294_STOP_BACKUP_DIR');
$backupFile=$backup.'/vendor-document-reference.before.blade.php';
if(!is_file($backupFile) && !copy($path,$backupFile))throw new RuntimeException('AM294_STOP_BACKUP_FAILED');
$tmp=tempnam(dirname($path),'.am294_');
if($tmp===false)throw new RuntimeException('AM294_STOP_TEMP_FILE');
try{
    if(file_put_contents($tmp,$updated,LOCK_EX)===false)throw new RuntimeException('AM294_STOP_TEMP_WRITE');
    chmod($tmp,fileperms($path)&0777);
    if(!rename($tmp,$path))throw new RuntimeException('AM294_STOP_ATOMIC_REPLACE');
}finally{if(is_file($tmp))@unlink($tmp);}
try{
    \Illuminate\Support\Facades\Artisan::call('view:clear');
    am294_verify($path);
    echo "AM294_STAGING_VENDOR_BILLWISE_UI_UPDATED\n";
    echo "AM294_READ_ONLY_STAGING_VERIFICATION_COMPLETE_NO_FINANCIAL_WRITES\n";
}catch(Throwable $e){
    if(is_file($backupFile))copy($backupFile,$path);
    try{\Illuminate\Support\Facades\Artisan::call('view:clear');}catch(Throwable $ignored){}
    throw $e;
}

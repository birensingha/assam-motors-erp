<?php
declare(strict_types=1);
/**
 * AM294: clarify vendor-wise existing debit references in Parts Purchase.
 * UI-only. Does not alter vouchers, purchase documents, allocations or ledger rows.
 * Usage: php apply.php /absolute/path/to/assam-erp-staging
 */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){
    fwrite(STDERR,"AM294_STOP_NOT_STAGING_ERP\n");exit(2);
}
$relative='resources/views/finance/vendor-document-reference.blade.php';
$path=$root.'/'.$relative;
if(!is_file($path))throw new RuntimeException('AM294_STOP_VIEW_MISSING');
$source=file_get_contents($path);
if(!is_string($source) || !str_contains($source,'AM_VENDOR_DOCUMENT_REFERENCE_V1'))throw new RuntimeException('AM294_STOP_WRONG_VIEW');
$marker='AM294_VENDOR_BILLWISE_LABELS';
if(substr_count($source,$marker)>0){
    echo "AM294_VENDOR_BILLWISE_LABELS_ALREADY_APPLIED\n";
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/verify.php').' '.escapeshellarg($root),$code);
    exit($code);
}
$updated=str_replace(["\r\n","\r"],"\n",$source);
$replace=function(string $old,string $new,string $name,int $count=1)use(&$updated):void{
    $n=substr_count($updated,$old);
    echo "AM294_ANCHOR_{$name}=".($n===$count?'PASS':'FAIL_'.$n)."\n";
    if($n!==$count)throw new RuntimeException('AM294_STOP_SOURCE_DRIFT_'.$name);
    $updated=str_replace($old,$new,$updated);
};
$choicePattern='/([ \\t]*)function choice\\(\\)\\{\\R[ \\t]*return rows\\.find\\(x=>String\\(x\\.voucher_id\\)===ref\\.value && String\\(x\\.vendor_id\\)===String\\(vendor\\.value\\)\\);\\R[ \\t]*\\}/';
$choiceCount=0;
$updated=preg_replace_callback($choicePattern,function($m){
    $i=$m[1];
    return $i."/* AM294_VENDOR_BILLWISE_LABELS: show actual vendor and payment purpose. */\\n".
        $i."const typeName = type => ({ON_ACCOUNT:'ON ACCOUNT',ADVANCE:'ADVANCE',NEW_REFERENCE:'NEW REFERENCE'})[String(type||'')] || 'VENDOR PAYMENT';\\n".
        $i."const sourceLabel = s => [String(s.vendor_name||'Vendor'),typeName(s.payment_type),String(s.reference||'')].filter(Boolean).join(' · ');\\n".
        $i."const vendorText = () => { const opt=vendor.options[vendor.selectedIndex]; return opt ? opt.textContent.trim() : 'selected vendor'; };\\n".
        $i."function choice(){\\n".$i."     return rows.find(x=>String(x.voucher_id)===ref.value && String(x.vendor_id)===String(vendor.value));\\n".$i."  }";
},$updated,1,$choiceCount);
echo 'AM294_ANCHOR_LABEL_HELPERS='.($choiceCount===1?'PASS':'FAIL_'.$choiceCount)."\\n";
if($choiceCount!==1)throw new RuntimeException('AM294_STOP_SOURCE_DRIFT_LABEL_HELPERS');
$replace(
"       hint.textContent='Against Reference · '+s.reference+' · Available ₹'+Number(s.available).toFixed(2)+' · No new cash payment.';",
"       hint.textContent='Selected: '+sourceLabel(s)+' · Original source ref '+String(s.original_reference||s.reference||'—')+' · Available ₹'+Number(s.available).toFixed(2)+' · No new cash payment.';",
'SELECTED_SOURCE_HINT'
);
$unselectedPattern="/([ \t]*)hint\.textContent='Select an available existing payment to adjust\. Leave blank to save unpaid\.';/";
$unselectedCount=0;
$updated=preg_replace_callback($unselectedPattern,function($m){$i=$m[1];return $i."hint.textContent=vendor.value ? 'Showing only '+vendorText()+' debit references. Select one to adjust, or leave blank to save unpaid.' : 'Select a vendor first; only that vendor’s available debit references will appear.';";},$updated,1,$unselectedCount);
echo 'AM294_ANCHOR_UNSELECTED_VENDOR_HINT='.($unselectedCount===1?'PASS':'FAIL_'.$unselectedCount)."\\n";
if($unselectedCount!==1)throw new RuntimeException('AM294_STOP_SOURCE_DRIFT_UNSELECTED_VENDOR_HINT');
$optionPattern="/([ \t]*)const label='Against Reference · '\+x\.reference\+' · ₹'\+Number\(x\.available\)\.toFixed\(2\);/";
$optionCount=0;
$updated=preg_replace_callback($optionPattern,function($m){return $m[1]."const label=sourceLabel(x)+' · ₹'+Number(x.available).toFixed(2)+' available';";},$updated,1,$optionCount);
echo 'AM294_ANCHOR_OPTION_VENDOR_TYPE_LABEL='.($optionCount===1?'PASS':'FAIL_'.$optionCount)."\\n";
if($optionCount!==1)throw new RuntimeException('AM294_STOP_SOURCE_DRIFT_OPTION_VENDOR_TYPE_LABEL');
$emptyPattern="/([ \t]*)if\(ref\.options\.length===1\)hint\.textContent=vendorId\?'No unused vendor payment references available\.'\:'Select a vendor first\.';/";
$emptyCount=0;
$updated=preg_replace_callback($emptyPattern,function($m){$i=$m[1];return $i."if(ref.options.length===1)hint.textContent=vendorId?'No unused debit references available for '+vendorText()+'.':'Select a vendor first.';\\n".$i."else hint.textContent='Showing '+(ref.options.length-1)+' available debit reference(s) for '+vendorText()+'. Other vendors are excluded.';";},$updated,1,$emptyCount);
echo 'AM294_ANCHOR_EMPTY_AND_COUNT_HINT='.($emptyCount===1?'PASS':'FAIL_'.$emptyCount)."\\n";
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
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/artisan').' view:clear',$clearCode);
    if($clearCode!==0)throw new RuntimeException('AM294_STOP_VIEW_CLEAR');
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/artisan').' view:cache',$cacheCode);
    if($cacheCode!==0)throw new RuntimeException('AM294_STOP_VIEW_CACHE');
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/artisan').' view:clear',$clearAgainCode);
    if($clearAgainCode!==0)throw new RuntimeException('AM294_STOP_VIEW_CACHE_CLEAR');
    passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/verify.php').' '.escapeshellarg($root),$verifyCode);
    if($verifyCode!==0)throw new RuntimeException('AM294_STOP_VERIFY_FAILED');
    echo "AM294_STAGING_VENDOR_BILLWISE_UI_UPDATED\n";
    echo "AM294_NO_FINANCIAL_ROWS_CHANGED\n";
}catch(Throwable $e){
    if(is_file($backupFile))copy($backupFile,$path);
    @exec('cd '.escapeshellarg($root).' && '.escapeshellarg(PHP_BINARY).' artisan view:clear');
    throw $e;
}

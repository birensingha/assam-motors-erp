<?php
declare(strict_types=1);
/** AM294 read-only verification. No financial writes. */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){fwrite(STDERR,"AM294_VERIFY_STOP_NOT_STAGING\n");exit(2);}
chdir($root);require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
function ok(bool $v,string $m):void{if(!$v)throw new RuntimeException('AM294_VERIFY_FAIL_'.$m);echo "AM294_VERIFY_PASS_{$m}\n";}
$view=file_get_contents(base_path('resources/views/finance/vendor-document-reference.blade.php'));
ok(is_string($view)&&substr_count($view,'AM294_VENDOR_BILLWISE_LABELS')===1,'UI_MARKER');
ok(str_contains($view,'rows.filter(x=>String(x.vendor_id)===vendorId)'),'CLIENT_VENDOR_FILTER');
ok(str_contains($view,'String(x.vendor_id)===String(vendor.value)'),'CLIENT_SELECTED_VENDOR_MATCH');
ok(str_contains($view,'sourceLabel(x)'),'VENDOR_TYPE_REFERENCE_LABEL');
ok(str_contains($view,'s.original_reference||s.reference'),'ORIGINAL_REFERENCE_HINT');
ok(str_contains($view,'Other vendors are excluded'),'OTHER_VENDOR_NOTICE');
$compiled=$app->make('blade.compiler')->compileString($view);
$tmp=tempnam(sys_get_temp_dir(),'am294_blade_');
file_put_contents($tmp,$compiled);
exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($tmp).' 2>&1',$lint,$status);
@unlink($tmp);
ok($status===0,'BLADE_COMPILE_LINT');
ok(\Illuminate\Support\Facades\\Illuminate\Support\Facades\Schema::hasTable('workshop_vendor_debit_uses'),'DEBIT_USE_TABLE');
$svc=app(\App\Services\VendorDebitSettlementService::class);
$sources=$svc->sources(33);
ok(count($sources)>=1,'SHYAM_VENDOR_HAS_AVAILABLE_DEBITS');
foreach($sources as $s)ok((int)$s['vendor_id']===33,'ALL_SOURCES_SAME_VENDOR');
$target=null;foreach($sources as $s)if((int)$s['voucher_id']===170)$target=$s;
ok(is_array($target),'SHYAM_863_REFERENCE_PRESENT');
ok(abs((float)$target['available']-863.00)<0.005,'SHYAM_863_AVAILABLE');
ok(($target['payment_type']??'')==='NEW_REFERENCE','SHYAM_REFERENCE_TYPE');
ok(($target['original_reference']??'')==='NR-20261230-398DA1E26E30','SHYAM_ORIGINAL_REFERENCE');
$batch=\Illuminate\Support\Facades\\Illuminate\Support\Facades\DB::table('workshop_purchase_batches')->where('batch_no','PB-261230173955-796')->first();
$voucher=\Illuminate\Support\Facades\DB::table('workshop_payment_vouchers')->where('voucher_no','PAY-20261230-000170')->first();
ok($batch && (int)$batch->vendor_id===33 && abs((float)$batch->grand_total-863.00)<0.005,'PURCHASE_VENDOR_AND_TOTAL_UNCHANGED');
ok($voucher && (int)$voucher->vendor_id===33 && $voucher->payee_type==='VENDOR' && abs((float)$voucher->amount-863.00)<0.005,'PAYMENT_VENDOR_AND_AMOUNT_UNCHANGED');
\Illuminate\Support\Facades\\Illuminate\Support\Facades\DB::beginTransaction();
try{$svc->lockAndValidate(33,[170=>86300]);\Illuminate\Support\Facades\\Illuminate\Support\Facades\DB::rollBack();ok(true,'SAME_VENDOR_863_VALIDATION');}
catch(Throwable $e){if(\Illuminate\Support\Facades\\Illuminate\Support\Facades\DB::transactionLevel()>0)\Illuminate\Support\Facades\DB::rollBack();throw $e;}
\Illuminate\Support\Facades\DB::beginTransaction();
try{
    $svc->lockAndValidate(999999,[170=>1]);
    \Illuminate\Support\Facades\DB::rollBack();
    throw new RuntimeException('AM294_VERIFY_FAIL_CROSS_VENDOR_ACCEPTED');
}catch(\Illuminate\Validation\\Illuminate\Validation\ValidationException $e){
    if(\Illuminate\Support\Facades\DB::transactionLevel()>0)\Illuminate\Support\Facades\DB::rollBack();
    ok(true,'CROSS_VENDOR_REJECTED');
}
echo "AM294_READ_ONLY_STAGING_VERIFICATION_COMPLETE_NO_FINANCIAL_WRITES\n";

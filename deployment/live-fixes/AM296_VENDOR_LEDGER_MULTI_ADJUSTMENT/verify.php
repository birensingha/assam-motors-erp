<?php
declare(strict_types=1);
/** AM296 read-only post-deploy verification. */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){fwrite(STDERR,"AM296_VERIFY_STOP_NOT_STAGING\n");exit(2);}
chdir($root);
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function ok(bool $v,string $name):void{if(!$v)throw new RuntimeException('AM296_VERIFY_FAIL_'.$name);echo "AM296_VERIFY_PASS_{$name}\n";}
$vendorService=file_get_contents(base_path('app/Services/VendorService.php'));
$ledgerView=file_get_contents(base_path('resources/views/vendors/ledger.blade.php'));
$referenceView=file_get_contents(base_path('resources/views/finance/vendor-document-reference.blade.php'));
$documentService=file_get_contents(base_path('app/Services/VendorDocumentDebitService.php'));
$debitService=file_get_contents(base_path('app/Services/VendorDebitSettlementService.php'));
$zeroCashFilterMarker = <<<'MARKER'
->where('p.amount','>',0)
MARKER;
$multiReferenceMarker = <<<'MARKER'
'am_matches'=>['nullable','array','max:30']
MARKER;
$multiSettlementMarker = <<<'MARKER'
'vendor_debits'=>$vendorDebits
MARKER;
$voucherNumberMarker = <<<'MARKER'
'voucher_no'=>(string)$p->voucher_no
MARKER;
ok(str_contains($vendorService,'AM296_VENDOR_LEDGER_TWO_ROWS'),'SERVICE_MARKER');
ok(str_contains($vendorService,$zeroCashFilterMarker),'ZERO_AMOUNT_FILTER');
ok(!str_contains($vendorService,'adjusted_amount')&&!str_contains($vendorService,'adjusted_source'),'NO_ADJUSTMENT_ROW_FIELDS');
ok(!str_contains($ledgerView,'Adjusted Amount')&&!str_contains($ledgerView,'adjusted_amount'),'NO_ADJUSTED_COLUMN');
ok(str_contains($referenceView,'AM296_VENDOR_MULTI_REFERENCE_ADJUSTMENT'),'MULTI_REFERENCE_UI');
ok(str_contains($referenceView,'Add another payment'),'ADD_REFERENCE_BUTTON');
ok(str_contains($documentService,$multiReferenceMarker),'MULTI_REFERENCE_SERVER_VALIDATION');
ok(str_contains($documentService,$multiSettlementMarker),'MULTI_REFERENCE_SETTLEMENT');
ok(str_contains($debitService,$voucherNumberMarker),'OLD_VOUCHER_DISPLAY');

foreach([['resources/views/vendors/ledger.blade.php',$ledgerView],['resources/views/finance/vendor-document-reference.blade.php',$referenceView]] as [$name,$view]){
    $compiled=$app->make('blade.compiler')->compileString($view);
    $tmp=tempnam(sys_get_temp_dir(),'am296_');
    file_put_contents($tmp,$compiled);
    passthru(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($tmp),$status);
    @unlink($tmp);
    ok($status===0,'BLADE_'.basename($name));
}
$ledger=app(\App\Services\VendorService::class)->ledger(12,'2026-12-30','2026-12-30');
$by=[];foreach($ledger['entries']??[] as $e)$by[(string)($e['entry_no']??'')]=$e;
ok(isset($by['PB-261230183423-398']),'PURCHASE_ROW');
ok(isset($by['PAY-20261230-000169']),'REAL_PAYMENT_ROW');
ok(!isset($by['PAY-20261230-000171']),'NO_ZERO_CASH_ROW');
ok(abs((float)$by['PAY-20261230-000169']['balance']-22017)<0.005,'OUTSTANDING_UNCHANGED');
$svc=app(\App\Services\VendorDebitSettlementService::class);
$sources=$svc->sources(12);
ok(count(array_filter($sources,fn($s)=>(int)$s['vendor_id']!==12))===0,'SAME_VENDOR_ONLY');
ok(count(array_filter($sources,fn($s)=>(int)$s['voucher_id']===169))===0,'FULLY_USED_SOURCE_EXCLUDED');
$parsed=$svc->parseAllocations([['voucher_id'=>169,'amount'=>0.01],['voucher_id'=>170,'amount'=>0.01]]);
ok(count($parsed)===2,'MULTIPLE_PARTIAL_SOURCE_PARSER');
echo 'AM296_VENDOR12_AVAILABLE_REFERENCES '.json_encode($sources,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE).PHP_EOL;
echo "AM296_READ_ONLY_VERIFICATION_COMPLETE_NO_FINANCIAL_WRITES\n";

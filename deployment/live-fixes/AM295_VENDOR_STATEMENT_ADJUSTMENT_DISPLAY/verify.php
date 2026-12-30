<?php
declare(strict_types=1);
/** AM295 read-only post-deploy verification. */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){fwrite(STDERR,"AM295_VERIFY_STOP_NOT_STAGING\n");exit(2);}
chdir($root);require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function ok(bool $v,string $n):void{if(!$v)throw new RuntimeException('AM295_VERIFY_FAIL_'.$n);echo "AM295_VERIFY_PASS_{$n}\n";}
$service=file_get_contents(base_path('app/Services/VendorService.php'));
$view=file_get_contents(base_path('resources/views/vendors/ledger.blade.php'));
ok(str_contains($service,'AM295_VENDOR_STATEMENT_ADJUSTMENT_DISPLAY'),'SERVICE_MARKER');
ok(str_contains($view,'Adjusted Amount'),'VIEW_HEADER');
ok(str_contains($view,chr(36)."e['adjusted_amount'] ?? 0"),'VIEW_FIELD');
$compiled=$app->make('blade.compiler')->compileString($view);
$tmp=tempnam(sys_get_temp_dir(),'am295_blade_');file_put_contents($tmp,$compiled);passthru(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($tmp),$status);@unlink($tmp);ok($status===0,'BLADE_COMPILE_LINT');
$data=app(\App\Services\VendorService::class)->ledger(12,'2026-12-30','2026-12-30');
$by=[];foreach($data['entries']??[] as $e)$by[(string)($e['entry_no']??'')]=$e;
ok(isset($by['PAY-20261230-000169'])&&abs((float)$by['PAY-20261230-000169']['debit']-1284)<0.005,'ORIGINAL_PAYMENT_UNCHANGED');
ok(isset($by['PAY-20261230-000171']),'ADJUSTMENT_VOUCHER_PRESENT');
$a=$by['PAY-20261230-000171'];
ok(($a['entry_type']??'')==='ADJUSTMENT','ADJUSTMENT_LABEL');
ok(abs((float)($a['adjusted_amount']??0)-1284)<0.005,'ADJUSTED_AMOUNT_1284');
ok(str_contains((string)($a['adjusted_source']??''),'PAY-20261230-000169'),'SOURCE_VOUCHER_REFERENCE');
ok(abs((float)$a['debit'])<0.005&&abs((float)$a['credit'])<0.005,'NO_DOUBLE_COUNT');
ok(abs((float)$a['balance']-22017)<0.005,'BALANCE_22017');
ok(abs((float)$by['PAY-20261230-000169']['balance']-22017)<0.005,'ORIGINAL_PAYMENT_BALANCE_22017');
echo "AM295_READ_ONLY_LEDGER_VERIFICATION_COMPLETE_NO_FINANCIAL_WRITES\n";

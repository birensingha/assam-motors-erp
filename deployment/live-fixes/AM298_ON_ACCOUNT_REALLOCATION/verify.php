<?php
declare(strict_types=1);
$root=realpath($argv[1]??'');
if(!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan')){fwrite(STDERR,"AM298_VERIFY_STOP_NOT_STAGING\n");exit(2);}
chdir($root);require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function ok(bool $v,string $name):void{if(!$v)throw new RuntimeException('AM298_VERIFY_FAIL_'.$name);echo "AM298_VERIFY_PASS_{$name}\n";}
$c=file_get_contents(base_path('app/Http/Controllers/Web/AdminVendorBillAllocationController.php'));
$v=file_get_contents(resource_path('views/vendor-bill-allocation/purchase.blade.php'));
ok(str_contains($c,"return count(\$this->sourceUses((int)\$voucher->id))>0 ? 'DEBIT_SOURCE' : 'CASH_PAYMENT';"),'OA_CASH_REALLOCATION_MODE');
ok(!str_contains($c,'This payment has an On Account balance. Allocate that balance'),'OA_GUARD_REMOVED');
ok(str_contains($c,'$reallocatable=min((float)$amount,$maxDue)'),'BILL_OUTSTANDING_CAPPED');
ok(str_contains($v,'id="am298-purchase-allocation"'),'PURCHASE_FORM_LIMIT');
ok(class_exists(\App\Http\Controllers\Web\AdminVendorBillAllocationController::class),'CONTROLLER_LOADS');
foreach([$v,file_get_contents(resource_path('views/vendor-bill-allocation/payment.blade.php'))] as $view){
 $compiled=app('blade.compiler')->compileString($view);
 ok($compiled!==''&&(str_contains($compiled,'<?php')||str_contains($compiled,'<?=')||!str_contains($compiled,'@extends')),'BLADE_COMPILES');
}
echo "AM298_READ_ONLY_VERIFICATION_COMPLETE_NO_FINANCIAL_WRITES\n";

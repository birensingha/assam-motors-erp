<?php
declare(strict_types=1);
$root=realpath($argv[1]??'');
if(!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan')){fwrite(STDERR,"AM297_VERIFY_STOP_NOT_STAGING\n");exit(2);}
chdir($root);require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function ok(bool $v,string $name):void{if(!$v)throw new RuntimeException('AM297_VERIFY_FAIL_'.$name);echo "AM297_VERIFY_PASS_{$name}\n";}
$service=file_get_contents(base_path('app/Services/VendorDocumentDebitService.php'));
$payee=file_get_contents(base_path('resources/views/payments/create.blade.php'));
$controller=file_get_contents(base_path('app/Http/Controllers/Web/AdminVendorBillAllocationController.php'));
$routes=file_get_contents(base_path('routes/web.php'));
$ledger=file_get_contents(base_path('app/Services/VendorService.php'));
ok(str_contains($service,'public function bills(array $allocations,int $vendorId,array $match,string $actor)'),'MULTI_BILL_METHOD');
ok(str_contains($payee,"x.group='Vendor / OSL Vendor'")&&!str_contains($payee,"kind:'OSL_VENDOR',group:'OSL Vendor'"),'PAYEE_DEDUP');
ok(str_contains($controller,'AM297_VENDOR_BILL_ALLOCATION')&&class_exists(\App\Http\Controllers\Web\AdminVendorBillAllocationController::class),'CONTROLLER');
ok(str_contains($routes,'erp.vendor-bill-allocation.purchase')&&str_contains($routes,'erp.vendor-bill-allocation.payment'),'ROUTES');
ok(str_contains($ledger,'AM296_VENDOR_LEDGER_TWO_ROWS'),'LEDGER_BASELINE');
foreach(['vendor-bill-allocation/payment.blade.php','vendor-bill-allocation/purchase.blade.php','payments/show.blade.php','purchases/show.blade.php','workshop-controls/payment-voucher-edit.blade.php','workshop-controls/payment-voucher-register.blade.php'] as $relative){
 $compiled=app('blade.compiler')->compileString(file_get_contents(resource_path('views/'.$relative)));
 ok($compiled!==''&&(str_contains($compiled,'<?php')||str_contains($compiled,'<?=')||!str_contains($compiled,'@extends')),'BLADE_'.basename($relative));
}
$names=[];foreach(app('router')->getRoutes() as $r)if($r->getName())$names[$r->getName()]=true;
foreach(['erp.vendor-bill-allocation.purchase','erp.vendor-bill-allocation.purchase.save','erp.vendor-bill-allocation.payment','erp.vendor-bill-allocation.payment.save'] as $name)ok(isset($names[$name]),'ROUTE_'.$name);
ok(\Illuminate\Support\Facades\Schema::hasTable('workshop_payment_edit_audits'),'AUDIT_TABLE');
echo "AM297_READ_ONLY_VERIFICATION_COMPLETE_NO_FINANCIAL_WRITES\n";

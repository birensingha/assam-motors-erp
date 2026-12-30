<?php
declare(strict_types=1);
/** AM297 guarded staging deployment. No financial rows are migrated or rewritten. */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){fwrite(STDERR,"AM297_STOP_NOT_STAGING_ERP\n");exit(2);}
chdir($root);
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function am297_ok(bool $v,string $name):void{if(!$v)throw new RuntimeException('AM297_VERIFY_FAIL_'.$name);echo "AM297_VERIFY_PASS_{$name}\n";}
function am297_replace(string &$source,string $old,string $new,string $name):void{
    $n=substr_count($source,$old);echo "AM297_ANCHOR_{$name}=".($n===1?'PASS':'FAIL_'.$n)."\n";
    if($n!==1)throw new RuntimeException('AM297_STOP_SOURCE_DRIFT_'.$name);
    $source=str_replace($old,$new,$source);
}
function am297_put(string $relative,string $contents):void{
    $path=base_path($relative);
    if(!is_dir(dirname($path))&&!mkdir(dirname($path),0755,true)&&!is_dir(dirname($path)))throw new RuntimeException('AM297_STOP_DIRECTORY_'.$relative);
    $tmp=tempnam(dirname($path),'.am297_');if($tmp===false)throw new RuntimeException('AM297_STOP_TEMP_'.$relative);
    try{if(file_put_contents($tmp,$contents,LOCK_EX)===false)throw new RuntimeException('AM297_STOP_WRITE_'.$relative);@chmod($tmp,0644);if(!rename($tmp,$path))throw new RuntimeException('AM297_STOP_RENAME_'.$relative);}
    finally{if(is_file($tmp))@unlink($tmp);}
}
function am297_verify():void{
    $root=base_path();
    $service=file_get_contents($root.'/app/Services/VendorDocumentDebitService.php');
    $payee=file_get_contents($root.'/resources/views/payments/create.blade.php');
    $controller=file_get_contents($root.'/app/Http/Controllers/Web/AdminVendorBillAllocationController.php');
    $routes=file_get_contents($root.'/routes/web.php');
    $ledger=file_get_contents($root.'/app/Services/VendorService.php');
    am297_ok(str_contains($service,'public function bills(array $allocations,int $vendorId,array $match,string $actor)'),'MULTI_BILL_METHOD');
    am297_ok(str_contains($payee,"x.group='Vendor / OSL Vendor'")&&!str_contains($payee,"kind:'OSL_VENDOR',group:'OSL Vendor'"),'PAYEE_DEDUP');
    am297_ok(str_contains($controller,'AM297_VENDOR_BILL_ALLOCATION'),'CONTROLLER_MARKER');
    am297_ok(class_exists(\App\Http\Controllers\Web\AdminVendorBillAllocationController::class),'CONTROLLER_AUTOLOAD');
    am297_ok(str_contains($controller,'workshop_payment_edit_audits'),'ALLOCATION_AUDIT');
    am297_ok(str_contains($routes,'erp.vendor-bill-allocation.purchase')&&str_contains($routes,'erp.vendor-bill-allocation.payment'),'ROUTE_SOURCE');
    am297_ok(str_contains($ledger,'AM296_VENDOR_LEDGER_TWO_ROWS'),'AM296_LEDGER_BASELINE');
    foreach([
        'vendor-bill-allocation/payment.blade.php','vendor-bill-allocation/purchase.blade.php',
        'payments/show.blade.php','purchases/show.blade.php',
        'workshop-controls/payment-voucher-edit.blade.php','workshop-controls/payment-voucher-register.blade.php',
    ] as $relative){
        $compiled=app('blade.compiler')->compileString(file_get_contents($root.'/resources/views/'.$relative));
        am297_ok($compiled!==''&&(str_contains($compiled,'<?php')||str_contains($compiled,'<?=')||!str_contains($compiled,'@extends')),'BLADE_COMPILE_'.basename($relative));
    }
    am297_ok(\Illuminate\Support\Facades\Schema::hasTable('workshop_payment_edit_audits'),'PAYMENT_EDIT_AUDIT_TABLE');
    echo "AM297_READ_ONLY_VERIFICATION_COMPLETE_NO_FINANCIAL_WRITES\n";
}

$required=[
 'app/Services/VendorDocumentDebitService.php','app/Services/VendorDebitSettlementService.php',
 'app/Services/VendorService.php','resources/views/payments/create.blade.php',
 'resources/views/payments/show.blade.php','resources/views/purchases/show.blade.php',
 'resources/views/workshop-controls/payment-voucher-edit.blade.php',
 'resources/views/workshop-controls/payment-voucher-register.blade.php','routes/web.php',
];
foreach($required as $relative)if(!is_file(base_path($relative)))throw new RuntimeException('AM297_STOP_TARGET_MISSING_'.$relative);
if(!\Illuminate\Support\Facades\Schema::hasTable('workshop_payment_edit_audits') ||
   !\Illuminate\Support\Facades\Schema::hasTable('workshop_payment_allocations') ||
   !\Illuminate\Support\Facades\Schema::hasTable('workshop_vendor_debit_uses'))
    throw new RuntimeException('AM297_STOP_REQUIRED_ACCOUNTING_TABLE_MISSING');
$baseService=file_get_contents(base_path('app/Services/VendorDocumentDebitService.php'));
$baseLedger=file_get_contents(base_path('app/Services/VendorService.php'));
if(!str_contains($baseLedger,'AM296_VENDOR_LEDGER_TWO_ROWS') ||
   !str_contains($baseService,"'am_matches'=>['nullable','array','max:30']"))
    throw new RuntimeException('AM297_STOP_AM296_BASELINE_NOT_DEPLOYED');

$controllerSource=file_get_contents(__DIR__.'/src/AdminVendorBillAllocationController.php');
$purchaseView=file_get_contents(__DIR__.'/src/views/purchase.blade.php');
$paymentView=file_get_contents(__DIR__.'/src/views/payment.blade.php');
if(!is_string($controllerSource)||!is_string($purchaseView)||!is_string($paymentView))throw new RuntimeException('AM297_STOP_PATCH_SOURCE_MISSING');
if(str_contains($controllerSource,'AM297_VENDOR_BILL_ALLOCATION') &&
   is_file(base_path('app/Http/Controllers/Web/AdminVendorBillAllocationController.php')) &&
   str_contains(file_get_contents(base_path('app/Http/Controllers/Web/AdminVendorBillAllocationController.php')),'AM297_VENDOR_BILL_ALLOCATION')){
    am297_verify();echo "AM297_ALREADY_APPLIED\n";exit(0);
}

$targets=[
 'app/Services/VendorDocumentDebitService.php','resources/views/payments/create.blade.php',
 'resources/views/payments/show.blade.php','resources/views/purchases/show.blade.php',
 'resources/views/workshop-controls/payment-voucher-edit.blade.php',
 'resources/views/workshop-controls/payment-voucher-register.blade.php','routes/web.php',
];
$files=[];foreach($targets as $relative)$files[$relative]=file_get_contents(base_path($relative));

$oldDuplicate=<<<'JS'
  entries.filter(x=>x.kind==='VENDOR'&&oslIds.has(x.id))
         .forEach(x=>entries.push({...x,kind:'OSL_VENDOR',group:'OSL Vendor'}));
JS;
$newDuplicate=<<<'JS'
  entries.filter(x=>x.kind==='VENDOR'&&oslIds.has(x.id))
         .forEach(x=>{x.group='Vendor / OSL Vendor';});
JS;
am297_replace($files['resources/views/payments/create.blade.php'],$oldDuplicate,$newDuplicate,'PAYMENT_TO_VENDOR_OSL_DEDUP');

$paymentAnchor='<div class="actions"><button type="button" class="btn" onclick="window.print()">';
$paymentInsert='<div class="actions">@if(($payment[\'payee_type\']??\'\')===\'VENDOR\' && (int)($payment[\'vendor_id\']??0)>0)<a class="btn primary" href="{{ route(\'erp.vendor-bill-allocation.payment\',$payment[\'id\']) }}">⇄ Bill Allocation</a>@endif<button type="button" class="btn" onclick="window.print()">';
am297_replace($files['resources/views/payments/show.blade.php'],$paymentAnchor,$paymentInsert,'PAYMENT_DETAIL_ALLOCATION_LINK');

$purchaseAnchor='<div class="actions">';
$purchaseInsert='<div class="actions">@if(in_array(strtoupper((string)($purchase[\'purchase_type\']??\'\')), [\'PART\',\'OSL\'], true) && (int)($purchase[\'vendor_id\']??0)>0)<a class="btn primary" href="{{ route(\'erp.vendor-bill-allocation.purchase\',$purchase[\'id\']) }}">⇄ Allocate Existing Payments</a>@endif';
am297_replace($files['resources/views/purchases/show.blade.php'],$purchaseAnchor,$purchaseInsert,'PURCHASE_DETAIL_ALLOCATION_LINK');

$editAnchor='<div class="actions"><a class="btn" href="{{ route(\'erp.payments.index\') }}">← Register</a></div>';
$editInsert='<div class="actions">@if(($voucher->payee_type??\'\')===\'VENDOR\' && (int)($voucher->vendor_id??0)>0)<a class="btn primary" href="{{ route(\'erp.vendor-bill-allocation.payment\',$voucher->id) }}">⇄ Allocate Bills</a>@endif<a class="btn" href="{{ route(\'erp.payments.index\') }}">← Register</a></div>';
am297_replace($files['resources/views/workshop-controls/payment-voucher-edit.blade.php'],$editAnchor,$editInsert,'PAYMENT_EDIT_ALLOCATION_LINK');

$registerAnchor='<a class="btn small" href="{{ route(\'erp.fix49.payment-edit\',$p->id) }}">Edit Voucher →</a>';
$registerInsert='<a class="btn small" href="{{ route(\'erp.fix49.payment-edit\',$p->id) }}">Edit Voucher →</a>@if(($p->payee_type??\'\')===\'VENDOR\' && (int)($p->vendor_id??0)>0 && strtoupper((string)($p->record_status??\'ACTIVE\'))===\'ACTIVE\') <a class="btn small" href="{{ route(\'erp.vendor-bill-allocation.payment\',$p->id) }}">Allocate Bills</a>@endif';
am297_replace($files['resources/views/workshop-controls/payment-voucher-register.blade.php'],$registerAnchor,$registerInsert,'PAYMENT_REGISTER_ALLOCATION_LINK');

$billsMethod=<<<'PHP'
    /**
     * AM297: apply one/multiple existing vendor credits to one/multiple bills.
     * The settlement voucher is zero-cash; source balances are consumed atomically.
     */
    public function bills(array $allocations,int $vendorId,array $match,string $actor): WorkshopPaymentVoucher
    {
        $debits=$this->check($match);$this->unused($match);
        if($vendorId<=0)$this->reject('Vendor Master is required for bill allocation.');
        if(!is_array($allocations)||count($allocations)<1||count($allocations)>30)
            $this->reject('Choose between 1 and 30 outstanding Parts / OSL bills.');
        $items=[];$seen=[];$totalCents=0;
        foreach($allocations as $item){
            if(!is_array($item))$this->reject('Invalid bill allocation row.');
            $ref=trim((string)($item['ref']??''));$amount=(float)($item['amount']??0);
            if($ref===''||strlen($ref)>180||!is_finite($amount)||$amount<=0||abs($amount-round($amount,2))>0.00001)
                $this->reject('Enter a valid positive amount for every selected bill.');
            if(isset($seen[$ref]))$this->reject('Duplicate Purchase Bill '.$ref.' selected.');
            $seen[$ref]=true;$amount=round($amount,2);$totalCents+=(int)round($amount*100);
            $items[]=['ref'=>$ref,'amount'=>$amount];
        }
        if($totalCents!==array_sum($debits))
            $this->reject('Total bill allocation must exactly match the selected existing payment amount.');
        $vendorDebits=[];
        foreach($debits as $sourceId=>$cents)$vendorDebits[]=['voucher_id'=>(int)$sourceId,'amount'=>round($cents/100,2)];
        $voucher=app(MultiPurchasePaymentService::class)->save([
            'source_type'=>'PURCHASE_INVOICE','amount'=>0,'payment_mode'=>'Cash',
            'payment_date'=>now('Asia/Kolkata')->toDateString(),'request_key'=>$match['key'],
            'allocations'=>$items,'vendor_debits'=>$vendorDebits,
            'notes'=>'Against existing vendor payment(s); bill allocation only. No new cash/bank payment.',
        ],$actor);
        $saved=DB::table('workshop_payment_allocations')->where('payment_voucher_id',$voucher->id)->where('request_key',$match['key'])->count();
        if($saved!==count($items))$this->reject('Bill allocation verification failed. No cash/bank payment was created.');
        return $voucher;
    }

PHP;
am297_replace($files['app/Services/VendorDocumentDebitService.php'],"    public function expense(int $expenseId,array $match,string $actor): WorkshopPaymentVoucher",$billsMethod."    public function expense(int $expenseId,array $match,string $actor): WorkshopPaymentVoucher",'VENDOR_DEBIT_MULTI_BILL_METHOD');

$purchaseRouteAnchor="    Route::get('/purchases/{purchase}/edit', [AdminPurchasePageController::class,'edit'])->whereNumber('purchase')->name('erp.purchases.edit');";
$purchaseRoutes=<<<'PHP'
    Route::get('/purchases/{purchase}/bill-allocation', [\App\Http\Controllers\Web\AdminVendorBillAllocationController::class,'purchase'])->whereNumber('purchase')->name('erp.vendor-bill-allocation.purchase');
    Route::post('/purchases/{purchase}/bill-allocation', [\App\Http\Controllers\Web\AdminVendorBillAllocationController::class,'savePurchase'])->whereNumber('purchase')->name('erp.vendor-bill-allocation.purchase.save');
PHP;
am297_replace($files['routes/web.php'],$purchaseRouteAnchor,$purchaseRoutes."\n".$purchaseRouteAnchor,'PURCHASE_ALLOCATION_ROUTES');

$paymentRouteAnchor="    Route::get('/payments/{payment}', [AdminExpensePaymentPageController::class,'showPayment'])->whereNumber('payment')->name('erp.payments.show');";
$paymentRoutes=<<<'PHP'
    Route::get('/payments/{payment}/bill-allocation', [\App\Http\Controllers\Web\AdminVendorBillAllocationController::class,'payment'])->whereNumber('payment')->name('erp.vendor-bill-allocation.payment');
    Route::post('/payments/{payment}/bill-allocation', [\App\Http\Controllers\Web\AdminVendorBillAllocationController::class,'savePayment'])->whereNumber('payment')->name('erp.vendor-bill-allocation.payment.save');
PHP;
am297_replace($files['routes/web.php'],$paymentRouteAnchor,$paymentRoutes."\n".$paymentRouteAnchor,'PAYMENT_ALLOCATION_ROUTES');

$backup=base_path('storage/app/am-backups/AM297_VENDOR_BILL_ALLOCATION');
if(!is_dir($backup)&&!mkdir($backup,0700,true)&&!is_dir($backup))throw new RuntimeException('AM297_STOP_BACKUP_DIR');
$written=[];
try{
    foreach($files as $relative=>$contents){
        $path=base_path($relative);$backupFile=$backup.'/'.str_replace('/','__',$relative).'.before';
        if(!is_file($backupFile)&&!copy($path,$backupFile))throw new RuntimeException('AM297_STOP_BACKUP_FAILED_'.$relative);
        am297_put($relative,$contents);$written[]=$relative;
    }
    foreach([
        'app/Http/Controllers/Web/AdminVendorBillAllocationController.php'=>$controllerSource,
        'resources/views/vendor-bill-allocation/purchase.blade.php'=>$purchaseView,
        'resources/views/vendor-bill-allocation/payment.blade.php'=>$paymentView,
    ] as $relative=>$contents){am297_put($relative,$contents);$written[]=$relative;}
    \Illuminate\Support\Facades\Artisan::call('view:clear');
    \Illuminate\Support\Facades\Artisan::call('route:clear');
    am297_verify();
    echo "AM297_VENDOR_BILL_ALLOCATION_AND_VENDOR_DEDUP_UPDATED\n";
}catch(Throwable $e){
    foreach($written as $relative){
        $path=base_path($relative);$backupFile=$backup.'/'.str_replace('/','__',$relative).'.before';
        if(is_file($backupFile))copy($backupFile,$path);elseif(is_file($path))@unlink($path);
    }
    try{\Illuminate\Support\Facades\Artisan::call('view:clear');\Illuminate\Support\Facades\Artisan::call('route:clear');}catch(Throwable $ignored){}
    throw $e;
}

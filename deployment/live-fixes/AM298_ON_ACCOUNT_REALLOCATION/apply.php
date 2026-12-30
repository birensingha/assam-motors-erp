<?php
declare(strict_types=1);
/** AM298 guarded staging patch: reallocate partially allocated On Account cash vouchers. */
$root=realpath($argv[1]??'');
if(!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan')){fwrite(STDERR,"AM298_STOP_NOT_STAGING_ERP\n");exit(2);}
chdir($root);require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function ok(bool $v,string $name):void{if(!$v)throw new RuntimeException('AM298_VERIFY_FAIL_'.$name);echo "AM298_VERIFY_PASS_{$name}\n";}
function putFile(string $relative,string $contents):void{
 $path=base_path($relative);$tmp=tempnam(dirname($path),'.am298_');
 if($tmp===false)throw new RuntimeException('AM298_STOP_TEMP_'.$relative);
 try{if(file_put_contents($tmp,$contents,LOCK_EX)===false)throw new RuntimeException('AM298_STOP_WRITE_'.$relative);@chmod($tmp,0644);if(!rename($tmp,$path))throw new RuntimeException('AM298_STOP_RENAME_'.$relative);}
 finally{if(is_file($tmp))@unlink($tmp);}
}
function verifyAm298(string $sourceController,string $sourceView):void{
 $controller=file_get_contents(base_path('app/Http/Controllers/Web/AdminVendorBillAllocationController.php'));
 $view=file_get_contents(resource_path('views/vendor-bill-allocation/purchase.blade.php'));
 ok(str_contains($controller,'AM297_VENDOR_BILL_ALLOCATION'),'AM297_CONTROLLER_BASELINE');
 ok(str_contains($controller,"return count(\$this->sourceUses((int)\$voucher->id))>0 ? 'DEBIT_SOURCE' : 'CASH_PAYMENT';"),'OA_CASH_REALLOCATION_MODE');
 ok(!str_contains($controller,'This payment has an On Account balance. Allocate that balance'),'OA_CASH_REALLOCATION_GUARD_REMOVED');
 ok(str_contains($controller,'$reallocatable=min((float)$amount,$maxDue)'),'REALLOCATED_BILL_OUTSTANDING_CAPPED');
 ok(str_contains($view,'id="am298-purchase-allocation"'),'PURCHASE_ALLOCATION_UI_GUARD');
 ok(class_exists(\App\Http\Controllers\Web\AdminVendorBillAllocationController::class),'CONTROLLER_AUTOLOAD');
 $compiled=app('blade.compiler')->compileString($view);
 ok($compiled!==''&&(str_contains($compiled,'<?php')||str_contains($compiled,'<?=')||!str_contains($compiled,'@extends')),'PURCHASE_BLADE_COMPILES');
 $paymentCompiled=app('blade.compiler')->compileString(file_get_contents(resource_path('views/vendor-bill-allocation/payment.blade.php')));
 ok($paymentCompiled!==''&&(str_contains($paymentCompiled,'<?php')||str_contains($paymentCompiled,'<?=')||!str_contains($paymentCompiled,'@extends')),'PAYMENT_BLADE_COMPILES');
 ok(hash('sha256',$controller)===hash('sha256',$sourceController),'CONTROLLER_SOURCE_MATCH');
 ok(hash('sha256',$view)===hash('sha256',$sourceView),'PURCHASE_VIEW_SOURCE_MATCH');
 echo "AM298_READ_ONLY_VERIFICATION_COMPLETE_NO_FINANCIAL_WRITES\n";
}
$targetController=base_path('app/Http/Controllers/Web/AdminVendorBillAllocationController.php');
$targetView=resource_path('views/vendor-bill-allocation/purchase.blade.php');
if(!is_file($targetController)||!is_file($targetView))throw new RuntimeException('AM298_STOP_AM297_NOT_DEPLOYED');
$sourceController=file_get_contents(__DIR__.'/src/AdminVendorBillAllocationController.php');
$sourceView=file_get_contents(__DIR__.'/src/views/purchase.blade.php');
if(!is_string($sourceController)||!is_string($sourceView))throw new RuntimeException('AM298_STOP_SOURCE_MISSING');
if(hash('sha256',file_get_contents($targetController))===hash('sha256',$sourceController) &&
   hash('sha256',file_get_contents($targetView))===hash('sha256',$sourceView)){
 verifyAm298($sourceController,$sourceView);echo "AM298_ALREADY_APPLIED\n";exit(0);
}
$backup=base_path('storage/app/am-backups/AM298_ON_ACCOUNT_REALLOCATION');
if(!is_dir($backup)&&!mkdir($backup,0700,true)&&!is_dir($backup))throw new RuntimeException('AM298_STOP_BACKUP_DIR');
$written=[];
try{
 foreach([
  'app/Http/Controllers/Web/AdminVendorBillAllocationController.php'=>$sourceController,
  'resources/views/vendor-bill-allocation/purchase.blade.php'=>$sourceView,
 ] as $relative=>$contents){
  $path=base_path($relative);$backupFile=$backup.'/'.str_replace('/','__',$relative).'.before';
  if(!is_file($backupFile)&&!copy($path,$backupFile))throw new RuntimeException('AM298_STOP_BACKUP_'.$relative);
  putFile($relative,$contents);$written[]=$relative;
 }
 \Illuminate\Support\Facades\Artisan::call('view:clear');
 verifyAm298($sourceController,$sourceView);
 echo "AM298_ON_ACCOUNT_CASH_REALLOCATION_UPDATED\n";
}catch(Throwable $e){
 foreach($written as $relative){
  $path=base_path($relative);$backupFile=$backup.'/'.str_replace('/','__',$relative).'.before';
  if(is_file($backupFile))copy($backupFile,$path);
 }
 try{\Illuminate\Support\Facades\Artisan::call('view:clear');}catch(Throwable $ignored){}
 throw $e;
}

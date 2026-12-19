<?php
/**
 * AM282 READ-ONLY Staging accounting source map.
 * No financial record details, voucher amounts, or private customer/staff information.
 * Inspect exact table schemas, staff foreign keys, routes, finance controller method signatures.
 */
declare(strict_types=1);
if (!is_file(getcwd().'/artisan')) {echo "AM282_STOP_NOT_LARAVEL_ROOT\n";exit(3);}
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
$names=[];
foreach(DB::select('SHOW TABLES') as $item){
 $n=(string)array_values((array)$item)[0];
 if (preg_match('/staff|salary|payroll|coupon|advance|journal|ledger|purchase|expense|payment|receipt|voucher|cash|bank|account|vendor|employee|credit/i',$n)){
   $names[]=$n;
 }
}
sort($names);
foreach($names as $name){
 try{
  $cols=Schema::getColumnListing($name);
  echo "TABLE $name COLUMNS ".implode(',',$cols)."\n";
  if (in_array('staff_id',$cols,true)){
   $total=DB::table($name)->whereNotNull('staff_id')->count();
   echo "  STAFF_ID_ROWS $total\n";
   if(in_array('record_status',$cols,true)){
     foreach(DB::table($name)->select('record_status',DB::raw('COUNT(*) n'))->whereNotNull('staff_id')
      ->groupBy('record_status')->get() as $v){
       echo "  STAFF_STATUS ".(string)$v->record_status." COUNT ".(int)$v->n."\n";
     }
   }
  }
 }catch(\Throwable $e){
  echo "SCHEMA_ERROR $name ".get_class($e)."\n";
 }
}
foreach(app('router')->getRoutes() as $route) {
 $n=$route->getName()??'';
 if (preg_match('/staff|salary|payroll|coupon|journal|ledger|payment|expense|receipt|voucher|purchase|account/', $n)){
  echo "ROUTE ".implode(',',array_diff($route->methods(),['HEAD']))." ".$route->uri()." NAME $n ACTION ".$route->getActionName()."\n";
 }
}
foreach([
 'app/Http/Controllers/Web/AdminExpensePaymentPageController.php',
 'app/Http/Controllers/Web/AdminNativeModuleController.php',
 'app/Http/Controllers/Web/AdminMoneyReceiptController.php',
 'app/Services/ExpensePaymentService.php',
 'app/Services/MultiPurchasePaymentService.php',
 'app/Services/JournalVoucherService.php',
 'app/Http/Controllers/Web/AdminStaffExpensePaymentController.php',
 'app/Http/Controllers/Web/AdminStaffMultiExpensePaymentController.php',
] as $path){
 if (!is_file($path))continue;
 echo "FILE $path\n";
 foreach(file($path) as $line){
  if(preg_match('/^\s*(?:public|private|protected)\s+(?:static\s+)?function\s+([A-Za-z0-9_]+)\s*\(/',$line,$m)){
   echo "METHOD ".$m[1]."\n";
  }
 }
}
echo "AM282_AUDIT_READ_ONLY_COMPLETE\n";

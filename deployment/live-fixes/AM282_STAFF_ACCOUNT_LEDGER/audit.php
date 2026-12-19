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

echo "AM282_FINANCE_DISTRIBUTIONS_BEGIN\n";
foreach([
 'workshop_staff_finance_journals'=>['entry_type','reversal_of'],
 'workshop_staff_finance_lines'=>['account_code','account_group'],
 'workshop_payment_vouchers'=>['source_type','payee_type','record_status'],
 'workshop_expenses'=>['expense_category','expense_against','payment_status','record_status','coupon_company'],
] as $table=>$groupCols) {
 if (!Schema::hasTable($table))continue;
 foreach ($groupCols as $field) {
  if (!Schema::hasColumn($table,$field))continue;
  try{
   $q=DB::table($table)->select($field,DB::raw('COUNT(*) AS n'))
    ->when(Schema::hasColumn($table,'staff_id'),
      fn($q)=>$q->whereNotNull('staff_id'))
    ->groupBy($field)->limit(40)->get();
   foreach($q as $one) {
    $key = (string)($one->{$field}??'NULL');
    if ($field==='coupon_company') $key = $key ? 'SET' : 'BLANK';
    if ($field==='reversal_of') $key = $key ? 'REVERSED_REF_SET' : 'ORIGINAL';
    echo "GROUP $table $field=".substr($key,0,55)." COUNT=".(int)$one->n."\n";
   }
  }catch(\Throwable $e){echo "GROUP_ERROR $table $field ".get_class($e)."\n";}
 }
}
foreach([
 'app/Http/Controllers/Web/AdminStaffFinanceLedgerController.php',
 'app/Http/Controllers/Web/AdminStaffMultiExpensePaymentController.php',
 'app/Http/Controllers/Web/AdminPaymentVoucherEditController.php'
] as $path) {
 if (!is_file($path))continue;
 echo "SOURCE_REVIEW $path\n";
 $lines=file($path);$matches=[];
 foreach($lines as $i=>$line){
  if(preg_match('/staff_finance|staff_id|journal|entry_type|account_code|account_group|reversal_of|salary|coupon|purchase|void|record_status|source_type/i',$line)
    && !preg_match('/password|secret|token|smtp|\\.env|private.key/i',$line))$matches[]=$i;
 }
 $taken=[];
 foreach(array_slice($matches,0,105) as $pos) {
  foreach(range(max(0,$pos-1),min(count($lines)-1,$pos+1)) as $i) $taken[$i]=true;
 }
 foreach(array_keys($taken) as $i) {
  $line=trim($lines[$i]);
  if (!preg_match('/password|secret|token|smtp|\\.env|private.key/i',$line))
   echo "L".($i+1)." ".substr($line,0,250)."\n";
 }
}
echo "AM282_SOURCE_REVIEW_COMPLETE\n";

foreach([
 'app/Http/Controllers/Web/AdminStaffFinanceLedgerController.php'=>[[64,125]],
 'app/Http/Controllers/Web/AdminStaffMultiExpensePaymentController.php'=>[[13,175]],
] as $path=>$ranges){
 if(!is_file($path))continue;
 echo "SELECTED_SOURCE $path\n";
 $lines=file($path);
 foreach($ranges as [$begin,$end]){
  for($i=$begin-1;$i<min($end,count($lines));$i++){
   $line=trim($lines[$i]);
   if(preg_match('/password|secret|token|smtp|private.key|\.env/i',$line))continue;
   echo "S".($i+1)." ".substr($line,0,245)."\n";
  }
 }
}

echo "AM282_AUDIT_READ_ONLY_COMPLETE\n";

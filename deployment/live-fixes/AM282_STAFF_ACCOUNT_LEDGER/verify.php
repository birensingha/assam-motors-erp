<?php
/** AM282 actual staging Laravel controller and accounting-read verification.
    Reads aggregates only; does not print staff PII, financial amounts, or write to DB. */
declare(strict_types=1);
if(!is_file(getcwd().'/artisan')){echo "AM282_QA_NOT_LARAVEL\n";exit(2);}
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Http\Controllers\Web\AdminStaffLedgerController;

function qa(string $x):never{echo "AM282_QA_FAIL_$x\n";exit(4);}
foreach(['workshop_expenses','workshop_payment_vouchers','workshop_staff_finance_journals'] as $table){
 if(!DB::getSchemaBuilder()->hasTable($table))qa('SCHEMA_'.$table);
}
$ids=[
 DB::table('workshop_expenses')->where('record_status','ACTIVE')->whereNotNull('staff_id')->value('staff_id'),
 DB::table('workshop_payment_vouchers')->where('payee_type','STAFF')->where('record_status','ACTIVE')->whereNotNull('staff_id')->value('staff_id'),
 DB::table('workshop_staff_finance_journals')->whereNotNull('staff_id')->value('staff_id'),
];
$ids=array_values(array_unique(array_filter(array_map('intval',$ids))));
if(!$ids)qa('NO_LINKED_STAFF_SOURCE_TO_TEST');
$hasExpense=false;$hasPayment=false;$hasJournal=false;
foreach($ids as $id){
 try {
  $request=Request::create('/erp/staff-ledger','GET',['staff_id'=>$id]);
  $app->instance('request',$request);
  \Illuminate\Support\Facades\Request::swap($request);
  $view=app(AdminStaffLedgerController::class)->index($request);
  $data=$view->getData();
  if(!($data['ready']??false) || ($data['error']??null)!==null)qa('NOT_READY');
  if(!($data['selected']??null))qa('STAFF_MISSING');
  $debit=0;$credit=0;$prior=$data['opening'];
  foreach($data['rows'] as $row){
   $debit+=$row->debit; $credit+=$row->credit;
   $prior+=$row->credit-$row->debit;
   if($prior!==$row->balance)qa('RUNNING_BALANCE');
  }
  if($data['sumDr']!==$debit || $data['sumCr']!==$credit ||
     $prior!==$data['closing'])qa('TOTAL_BALANCE');
  if(($data['sourceCounts']['payments']??0)>0)$hasPayment=true;
  if(($data['sourceCounts']['claims']??0)>0)$hasExpense=true;
  if(($data['sourceCounts']['journals']??0)>0)$hasJournal=true;
 }catch(\Throwable $t){
  echo 'AM282_QA_EXCEPTION_CLASS='.get_class($t)."\n";
  echo 'AM282_QA_EXCEPTION_MESSAGE='.substr($t->getMessage(),0,180)."\n";
  qa('CONTROLLER_ERROR');
 }
}
if(!$hasExpense || !$hasPayment || !$hasJournal)qa('SOURCE_NOT_COVERED');
echo "AM282_QA_SOURCE_LINKED_EXPENSES_PASS\n";
echo "AM282_QA_SOURCE_LINKED_PAYMENTS_PASS\n";
echo "AM282_QA_SALARY_JOURNAL_INTEGRATION_PASS\n";
echo "AM282_QA_DR_CR_RUNNING_BALANCE_PASS\n";
echo "AM282_QA_READ_ONLY_COMPLETE\n";

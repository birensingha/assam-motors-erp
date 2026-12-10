<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Http\Controllers\Web\AdminReceiptReconciliationController;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'RECEIPT_MATCH_VERIFY_FAIL: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function cents($x){return (int)round((float)$x*100);}
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$c=app(AdminReceiptReconciliationController::class);
function req(string $path,string $method,array $data=[],string $route='erp.money-receipts.reconcile'){
 global $user,$session,$app;
 $r=Request::create($path,$method,$data);$r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);
 $r->setRouteResolver(fn()=>\Illuminate\Support\Facades\Route::getRoutes()->getByName($route));$app->instance('request',$r);return $r;
}
check(\Illuminate\Support\Facades\Route::has('erp.money-receipts.reconcile.post'),'Missing POST route');
$records=DB::table('customer_payments')->where('payment_status','posted')->whereNull('reversed_at')->whereNull('invoice_id')->whereRaw('total_amount > allocated_amount')->get();
$eligible=0;$withInvoices=0;
foreach($records as $p){
 $v=$c->show(req('/erp/money-receipts/'.$p->id.'/reconcile','GET'),(int)$p->id);$d=$v->getData();
 if($d['available']>0&&!$d['blocked']){$eligible++;if($d['invoices']->isNotEmpty())$withInvoices++;}
 check(str_contains($v->render(),'Invoice Allocation History'),'Match page render failed');
}
echo "RECEIPT_MATCH_REAL_READ_ONLY_CHECK ELIGIBLE=$eligible WITH_OUTSTANDING=$withInvoices TOTAL=".$records->count().PHP_EOL;
$reg=app(\App\Http\Controllers\Web\AdminMoneyReceiptController::class)->index(req('/erp/money-receipts','GET',[],'erp.money-receipts.index'))->render();
check(str_contains($reg,'Money Receipt Register')&&str_contains($reg,'Match Invoice'),'Register match action missing');
echo "RECEIPT_MATCH_REGISTER_RENDER_PASS\n";
check(in_array('sqlite',PDO::getAvailableDrivers(),true),'SQLite unavailable');
$tables=['am_customer_master','customer_payments','customer_payment_allocations','customer_ledger','invoices','invoice_credit_notes','customer_advance_transfers'];
$schemas=[];
foreach($tables as $t){
 $schemas[$t]=DB::select("SELECT COLUMN_NAME AS c,DATA_TYPE AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION",[$t]);
 check(count($schemas[$t])>0,'Schema missing '.$t);
}
config(['database.connections.receipt_match_test'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
DB::setDefaultConnection('receipt_match_test');
foreach($schemas as $table=>$columns)Schema::create($table,function(Blueprint $t)use($columns){
 foreach($columns as $col){
  if($col->c==='id'){$t->increments('id');continue;}
  if(in_array($col->d,['int','bigint','smallint','tinyint','mediumint'],true))$t->integer($col->c)->nullable();
  elseif(in_array($col->d,['decimal','numeric','double','float'],true))$t->decimal($col->c,18,4)->nullable();
  else $t->text($col->c)->nullable();
 }
});
foreach([1,2] as $id)DB::table('am_customer_master')->insert(['id'=>$id,'name'=>'QA customer '.$id]);
function receipt($id,$customer,$value,$kind='on_account',$job=null){
 DB::table('customer_payments')->insert(['id'=>$id,'customer_id'=>$customer,'receipt_no'=>'RCPT-QA-'.$id,'reference_type'=>$kind,'reference_kind'=>$kind,'invoice_id'=>null,'job_card_id'=>$job,'cash_amount'=>$value,'online_amount'=>0,'amount'=>$value,'total_amount'=>$value,'allocated_amount'=>0,'payment_mode'=>'Cash','payment_status'=>'posted','created_at'=>'2026-12-01 09:00:00','receipt_date'=>'2026-12-01']);
 DB::table('customer_ledger')->insert(['customer_id'=>$customer,'payment_id'=>$id,'reference_type'=>'PAYMENT','reference_id'=>$id,'entry_type'=>'CREDIT','amount'=>$value,'credit'=>$value,'debit'=>0,'job_card_id'=>$job,'created_at'=>'2026-12-01 09:00:00']);
}
function invoice($id,$customer,$value,$job=null){
 DB::table('invoices')->insert(['id'=>$id,'invoice_no'=>'QA-INV-'.$id,'customer_id'=>$customer,'job_card_id'=>$job,'invoice_date'=>'2026-12-02','status'=>'issued','grand_total'=>$value,'paid_amount'=>0,'paid_total'=>0,'balance_due'=>$value,'balance_total'=>$value]);
 DB::table('customer_ledger')->insert(['customer_id'=>$customer,'invoice_id'=>$id,'reference_type'=>'INVOICE','entry_type'=>'DEBIT','amount'=>$value,'debit'=>$value,'credit'=>0,'created_at'=>'2026-12-02 09:00:00']);
}
function net($customer){return cents(DB::table('customer_ledger')->where('customer_id',$customer)->sum('debit'))-cents(DB::table('customer_ledger')->where('customer_id',$customer)->sum('credit'));}
function postMatch($receipt,$invoice,$amount,$allocated,$due){
 global $c;
 return $c->post(req('/erp/money-receipts/'.$receipt.'/reconcile','POST',['invoice_id'=>$invoice,'amount'=>$amount,'expected_allocated'=>$allocated,'expected_due'=>$due,'reason'=>'QA allocation test','confirm'=>'1'],'erp.money-receipts.reconcile.post'),$receipt);
}
function blocked($fn,$label){
 $count=DB::table('customer_payment_allocations')->count();$ledger=DB::table('customer_ledger')->count();
 try{$fn();}catch(ValidationException $e){check($count===DB::table('customer_payment_allocations')->count()&&$ledger===DB::table('customer_ledger')->count(),'Blocked operation wrote data');echo "RECEIPT_MATCH_BLOCKED_PASS $label\n";return;}
 throw new RuntimeException('Unsafe match accepted: '.$label);
}
receipt(1,1,10000);invoice(1,1,8000);invoice(2,1,5000);invoice(3,2,7000);
$original=(array)DB::table('customer_payments')->where('id',1)->first();
$net=net(1);
blocked(fn()=>postMatch(1,3,100,0,7000),'cross customer');
blocked(fn()=>postMatch(1,1,9000,0,8000),'excess invoice amount');
postMatch(1,1,8000,0,8000);
check(DB::table('invoices')->where('id',1)->value('status')==='paid','Full settlement failed');
blocked(fn()=>postMatch(1,1,8000,0,8000),'duplicate stale submit');
blocked(fn()=>postMatch(1,2,3000,8000,5000),'excess receipt amount');
postMatch(1,2,1500,8000,5000);
check(DB::table('invoices')->where('id',2)->value('status')==='part_paid','Partial settlement failed');
check(cents(DB::table('invoices')->where('id',2)->value('balance_due'))===350000,'Partial invoice due wrong');
postMatch(1,2,500,9500,3500);
check(cents(DB::table('invoices')->where('id',2)->value('balance_due'))===300000,'Remaining due wrong');
check(cents(DB::table('customer_payments')->where('id',1)->value('allocated_amount'))===1000000,'Receipt not fully allocated');
$after=(array)DB::table('customer_payments')->where('id',1)->first();$original['allocated_amount']=$after['allocated_amount'];
check($after===$original,'Original receipt mutated');
check(net(1)===$net,'Customer ledger net changed');
check(DB::table('customer_payments')->count()===1,'Duplicate receipt created');
check(DB::table('customer_ledger')->where('reference_type','PAYMENT')->count()===1,'Original credit duplicated');
check(DB::table('customer_ledger')->where('reference_type','RECEIPT_MATCH_OUT')->count()===3&&DB::table('customer_ledger')->where('reference_type','RECEIPT_MATCH_IN')->count()===3,'Match audit journal missing');
echo "RECEIPT_MATCH_FULL_PARTIAL_MULTI_INVOICE_NET_AND_ORIGINAL_RECEIPT_PASS\n";
receipt(2,1,2000,'new_reference',99);invoice(4,1,3000,99);invoice(5,1,3000,98);
blocked(fn()=>postMatch(2,5,1000,0,3000),'different original JC');
postMatch(2,4,1000,0,3000);
check(cents(DB::table('customer_payments')->where('id',2)->value('allocated_amount'))===100000,'New reference matching failed');
echo "RECEIPT_MATCH_NEW_REFERENCE_PASS\n";
receipt(3,1,2000);invoice(6,1,2000);
DB::table('customer_advance_transfers')->insert(['receipt_id'=>3]);
blocked(fn()=>postMatch(3,6,1000,0,2000),'credit note advance');
receipt(4,2,1000);invoice(7,2,1000);
DB::table('customer_ledger')->where('invoice_id',7)->update(['debit'=>999]);
blocked(fn()=>postMatch(4,7,1000,0,1000),'invoice ledger mismatch');
receipt(5,2,1000);invoice(8,2,1000);
DB::table('customer_ledger')->insert(['customer_id'=>2,'entry_type'=>'DEBIT','reference_type'=>'PAYMENT_VOUCHER','debit'=>100,'credit'=>0,'created_at'=>'2026-12-03 09:00:00']);
blocked(fn()=>postMatch(5,8,100,0,1000),'possible consumed customer credit');
DB::purge('receipt_match_test');
echo "RECEIPT_MATCH_ISOLATED_TESTS_COMPLETE_NO_REAL_DATA_WRITES\n";

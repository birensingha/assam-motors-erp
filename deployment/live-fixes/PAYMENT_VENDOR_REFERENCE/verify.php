<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Services\ExpensePaymentService;
use App\Services\MultiPurchasePaymentService;
use App\Http\Controllers\Web\AdminExpensePaymentPageController;
use Illuminate\Support\Str;
set_exception_handler(static function(\Throwable $e){fwrite(STDERR,'VENDOR_EXPENSE_VERIFY_FAIL '.$e->getMessage().PHP_EOL);exit(1);});
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function reject($f,$label){try{$f();}catch(ValidationException $e){echo 'VENDOR_EXPENSE_BLOCK_PASS '.$label.PHP_EOL;return;}throw new RuntimeException('Unsafe request accepted: '.$label);}
check(basename(getcwd())==='assam-erp-staging','Staging only');
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
function req($name,$payload=[],$method='GET'){
 global $app,$user,$session;
 $r=Request::create(route($name),$method,$payload);$r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);$route=app('router')->getRoutes()->getByName($name);$route->bind($r);$r->setRouteResolver(fn()=>$route);$app->instance('request',$r);$app['url']->setRequest($r);return $r;
}
$svc=app(ExpensePaymentService::class);$multi=app(MultiPurchasePaymentService::class);$ctrl=app(AdminExpensePaymentPageController::class);
$src=collect($svc->payableSources())->keyBy('key');
$e=$src->get('EXPENSE_VOUCHER::27');$other=$src->get('EXPENSE_VOUCHER::40');
check($e && (int)$e['vendor_id']===6 && (int)$e['staff_id']===0 && $e['bill_date']==='2026-11-07' && (float)$e['outstanding']===3481.0,'Target expense balance has changed; review before deployment');
check($other && (int)$other['vendor_id']===6 && (float)$other['outstanding']===2897.0,'Second expense balance changed');
echo "VENDOR_EXPENSE_TARGET_SOURCES_PASS 3481.00 2897.00\n";
$r=req('erp.payments.create');$html=$ctrl->createPayment($r,$svc)->render();
foreach(['am-vendor-expense-reference','am_vendor_expense_ref','EXPENSE_VOUCHER::27','EXPENSE_VOUCHER::40','vendorExpenses','POST EXPENSE PAYMENT'] as $n)check(str_contains($html,$n),'Payment form missing '.$n);
echo "VENDOR_EXPENSE_FORM_RENDER_PASS\n";
foreach(['workshop_expenses','workshop_payment_vouchers','workshop_payment_allocations'] as $t){
 $engine=DB::selectOne('SELECT ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);check(strtoupper($engine->e??'')==='INNODB','Nontransactional test table '.$t);
}
$before=(array)DB::table('workshop_expenses')->where('id',27)->first();
$otherBefore=(array)DB::table('workshop_expenses')->where('id',40)->first();
$paymentCount=DB::table('workshop_payment_vouchers')->count();$allocationCount=DB::table('workshop_payment_allocations')->count();
$data=['payee_category'=>'VENDOR','am_vendor_expense_ref'=>'1','vendor_id'=>6,'source_type'=>'EXPENSE_VOUCHER','source_key'=>'EXPENSE_VOUCHER::27','payment_date'=>'2026-11-26','amount'=>3481,'payment_mode'=>'UPI','account_name'=>'QA ROLLBACK ONLY','notes'=>'QA rollback verification, not actual payment','request_key'=>(string)Str::uuid()];
$save=fn($d)=>$ctrl->storePayment(req('erp.payments.store',$d,'POST'),$svc,$multi);
DB::beginTransaction();
try{
 $bad=$data;$bad['vendor_id']=(int)DB::table('workshop_vendors')->where('active',1)->where('id','<>',6)->value('id');check($bad['vendor_id']>0,'Other vendor missing');
 reject(fn()=>$save($bad),'wrong vendor');
 $bad=$data;$bad['source_key']='EXPENSE_VOUCHER::40';$bad['amount']=2897;
 reject(fn()=>$save($bad),'expense dated after payment');
 $bad=$data;$bad['amount']=3481.01;reject(fn()=>$save($bad),'overpayment');
 $bad=$data;$bad['source_key']='EXPENSE_VOUCHER::1';$bad['amount']=1;reject(fn()=>$save($bad),'already paid bill');
 $partial=$data;$partial['amount']=1000;$partial['request_key']=(string)Str::uuid();
 $save($partial);
 $p=DB::table('workshop_payment_vouchers')->where('request_key',$partial['request_key'])->first();
 check($p && $p->source_type==='EXPENSE_VOUCHER' && (int)$p->source_id===27 && (int)$p->vendor_id===6 && (float)$p->amount===1000.0,'Partial payment reference wrong');
 $due=collect($svc->payableSources())->firstWhere('key','EXPENSE_VOUCHER::27');
 check($due && (float)$due['outstanding']===2481.0,'Partial outstanding wrong');
 $save($partial);check(DB::table('workshop_payment_vouchers')->where('request_key',$partial['request_key'])->count()===1,'Duplicate payment saved');
 echo "VENDOR_EXPENSE_PARTIAL_AND_IDEMPOTENCY_PASS\n";
 $last=$data;$last['amount']=2481;$save($last);
 $p=DB::table('workshop_payment_vouchers')->where('request_key',$last['request_key'])->first();
 check($p&&(int)$p->source_id===27&&$p->source_reference==='EXP-20261118-000027'&&(int)$p->vendor_id===6,'Final expense link wrong');
 $paid=DB::table('workshop_expenses')->where('id',27)->first();
 check(strtoupper($paid->payment_status)==='PAID','Expense payment status not PAID');
 check(!collect($svc->payableSources())->firstWhere('key','EXPENSE_VOUCHER::27'),'Paid expense still outstanding');
 check((array)DB::table('workshop_expenses')->where('id',40)->first()===$otherBefore,'Unselected expense changed');
 echo "VENDOR_EXPENSE_FULL_SETTLEMENT_LINK_PASS\n";
 $save($last);check(DB::table('workshop_payment_vouchers')->where('request_key',$last['request_key'])->count()===1,'Duplicate full payment');
 $bad=$last;$bad['request_key']=(string)Str::uuid();$bad['amount']=1;reject(fn()=>$save($bad),'paid after settlement');
}finally{DB::rollBack();}
check((array)DB::table('workshop_expenses')->where('id',27)->first()===$before,'Original expense changed');
check((array)DB::table('workshop_expenses')->where('id',40)->first()===$otherBefore,'Other expense changed');
check(DB::table('workshop_payment_vouchers')->count()===$paymentCount&&DB::table('workshop_payment_allocations')->count()===$allocationCount,'Payment records retained after rollback');
echo "VENDOR_EXPENSE_ROLLBACK_PASS_NO_REAL_PAYMENT_POSTED\n";

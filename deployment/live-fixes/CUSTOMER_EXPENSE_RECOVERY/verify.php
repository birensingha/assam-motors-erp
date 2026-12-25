<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Services\ExpenseRecoveryLedger as L;
function ck($v,$s){if(!$v)throw new RuntimeException($s);}
function rejected(callable $f,string $msg){try{$f();throw new RuntimeException($msg);}catch(ValidationException $ex){}}
ck(basename(getcwd())==='assam-erp-staging','Staging only');
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
$customer=DB::table('am_customer_master')->orderBy('id')->first();
ck($admin&&$customer,'Admin and customer fixture required');
$session=$app->make('session')->driver();$session->start();Auth::setUser($admin);$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
$r=function($verb,$data=[],$path='/erp/payments/journals/expense-recovery')use($app,$admin,$session){
 $r=Request::create($path,$verb,$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);return $r;
};
$c=app(\App\Http\Controllers\Web\AdminCustomerExpenseRecoveryController::class);
$original=app(\App\Http\Controllers\Web\AdminCustomerJournalVoucherController::class);
ck(str_contains($original->index($r('GET'))->render(),'Customer Expense Recovery'),'Existing journal navigation missing');
ck(str_contains($c->index($r('GET'))->render(),'Post Recovery Journal'),'Recovery page did not render');
$unauth=Request::create('/erp/payments/journals/expense-recovery','GET');$unauth->setUserResolver(fn()=>null);
try{$c->index($unauth);throw new RuntimeException('Anonymous access allowed');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $ex){ck($ex->getStatusCode()===403,'Incorrect access denial');}
echo "EXPENSE_RECOVERY_NAVIGATION_RENDER_ADMIN_GUARD_PASS\n";
$key=(string)Str::uuid();$token=strtoupper(bin2hex(random_bytes(6)));$date=now('Asia/Kolkata')->toDateString();$j=null;$expenseId=null;$paymentId=null;
DB::beginTransaction();
try{
 $before=round((float)DB::table('customer_ledger')->where('customer_id',$customer->id)->selectRaw('COALESCE(SUM(debit-credit),0) AS net')->value('net'),2);
 $netBefore=L::netOverall();
 $periodBefore=L::period($date,$date);
 $expenseId=DB::table('workshop_expenses')->insertGetId(['expense_no'=>'QA-ER-'.$token,'expense_date'=>$date,'expense_category'=>'FREIGHT','expense_against'=>'REFERENCE','expense_reference'=>'Rollback verification only','description'=>'Rollback-only courier fixture','taxable_amount'=>560,'gst_percent'=>0,'gst_amount'=>0,'total_amount'=>560,'paid_amount'=>560,'payment_status'=>'PAID','record_status'=>'ACTIVE','created_by'=>'ROLLBACK TEST']);
 $paymentId=DB::table('workshop_payment_vouchers')->insertGetId(['voucher_no'=>'QA-PAY-'.$token,'payment_date'=>$date,'source_type'=>'EXPENSE_VOUCHER','source_id'=>$expenseId,'source_reference'=>'QA-ER-'.$token,'payee_type'=>'OTHER','payee_name'=>'Rollback fixture','amount'=>560,'payment_mode'=>'Cash','record_status'=>'ACTIVE','created_by'=>'ROLLBACK TEST']);
 $expenseBefore=(array)DB::table('workshop_expenses')->where('id',$expenseId)->first();$payBefore=(array)DB::table('workshop_payment_vouchers')->where('id',$paymentId)->first();
 ck(str_contains($c->index($r('GET',['expense'=>$expenseId]))->render(),'QA-ER-'.$token),'Paid expense source missing from picker');
 $d=['customer_id'=>$customer->id,'expense_id'=>$expenseId,'entry_date'=>$date,'amount'=>'560.00','narration'=>'Rollback only courier recovery','tax_review_note'=>'Synthetic fixture for reviewed non-tax adjustment only','request_key'=>$key,'confirm_review'=>'1'];
 $bad=$d;$bad['amount']='910.00';$c->store($r('POST',$bad));
 $bad=$d;$bad['confirm_review']='0';rejected(fn()=>$c->store($r('POST',$bad)),'Unreviewed treatment accepted');
 $c->store($r('POST',$d));$c->store($r('POST',$d));
 $j=DB::table('customer_expense_recovery_vouchers')->where('request_key',$key)->first();ck($j,'Missing recovery voucher');
 $dr=DB::table('customer_ledger')->where('reference_type','EXPENSE_RECOVERY')->where('reference_id',$j->id)->get();
 $cr=DB::table('expense_recovery_ledger')->where('journal_id',$j->id)->get();
 ck($dr->count()===1&&$cr->count()===2&&L::cents($dr[0]->debit)===91000&&L::cents($cr->where('entry_type','CREDIT')->first()->credit)===56000&&L::cents($cr->where('entry_type','MARGIN_CREDIT')->first()->credit)===35000,'Split recovery journal is unbalanced');
 ck($dr[0]->invoice_id===null&&$dr[0]->payment_id===null,'Unexpected invoice/payment reference');
 ck(L::netForExpense($expenseId)===56000&&L::activeCents($expenseId)===56000,'Expense net not zero');
 ck(round(L::netOverall()-$netBefore,2)===560.0&&round((float)L::period($date,$date)->other_credit-(float)$periodBefore->other_credit,2)===560.0,'Original expense summary or period credit mismatch');
 $after=round((float)DB::table('customer_ledger')->where('customer_id',$customer->id)->selectRaw('COALESCE(SUM(debit-credit),0) AS net')->value('net'),2);ck(round($after-$before,2)===910.0,'Customer receivable not increased by 910');
 ck((array)DB::table('workshop_expenses')->where('id',$expenseId)->first()===$expenseBefore,'Original expense changed');
 ck((array)DB::table('workshop_payment_vouchers')->where('id',$paymentId)->first()===$payBefore,'Original payment changed');
 $bad=$d;$bad['request_key']=(string)Str::uuid();$bad['amount']='0.01';rejected(fn()=>$c->store($r('POST',$bad)),'Duplicate recovery capacity accepted');
 $svc=app(\App\Services\ExpensePaymentService::class);
 rejected(fn()=>$svc->voidExpense($expenseId,'Rollback test expense void','QA'),'Expense void with active recovery accepted');
 rejected(fn()=>$svc->voidPayment($paymentId,'Rollback test payment void','QA'),'Payment void with active recovery accepted');
 $ex=app(\App\Http\Controllers\Web\AdminExpensePaymentPageController::class);
 $detail=$ex->showExpense($r('GET',[],'/erp/expenses/'.$expenseId),$expenseId,$svc)->render();ck(str_contains($detail,'Expense Recovery Journal')&&str_contains($detail,$j->voucher_no),'Expense detail recovery missing');
 $reg=$ex->expenses($r('GET',['q'=>'QA-ER-'.$token],'/erp/expenses'),$svc)->render();ck(str_contains($reg,'Recovery Credit')&&str_contains($reg,'Net Expense'),'Expense register net display missing');
 ck(str_contains($c->print($r('GET'),$j->id)->render(),$j->voucher_no),'Printable voucher missing');
 echo "EXPENSE_RECOVERY_560_BALANCED_CUSTOMER_DR_EXPENSE_CR_PASS; ORIGINAL_EXPENSE_PAYMENT_UNCHANGED; NET_COST_ZERO; DUPLICATE_AND_VOID_GUARDS_PASS\n";
 $c->reverse($r('POST',['reason'=>'Rollback-only reversal check']),$j->id);
 $dr2=DB::table('customer_ledger')->where('reference_type','EXPENSE_RECOVERY_REVERSAL')->where('reference_id',$j->id)->get();
 ck($dr2->count()===1&&L::cents($dr2[0]->credit)===91000&&L::netForExpense($expenseId)===0&&L::activeCents($expenseId)===0,'Reversal mismatch');
 ck(round(L::netOverall()-$netBefore,2)===0.0,'Expense summary not restored');
 $end=round((float)DB::table('customer_ledger')->where('customer_id',$customer->id)->selectRaw('COALESCE(SUM(debit-credit),0) AS net')->value('net'),2);ck(round($end-$before,2)===0.0,'Customer balance not restored');
 rejected(fn()=>$c->reverse($r('POST',['reason'=>'Duplicate reversal check']),$j->id),'Duplicate reversal accepted');
 echo "EXPENSE_RECOVERY_REVERSAL_PASS\n";
}finally{while(DB::transactionLevel()>0)DB::rollBack();}
ck(!DB::table('customer_expense_recovery_vouchers')->where('request_key',$key)->exists(),'QA voucher retained');
ck(!$expenseId||!DB::table('workshop_expenses')->where('id',$expenseId)->exists(),'QA expense retained');
ck(!$paymentId||!DB::table('workshop_payment_vouchers')->where('id',$paymentId)->exists(),'QA payment retained');
ck(!$j||!DB::table('expense_recovery_ledger')->where('journal_id',$j->id)->exists(),'QA expense ledger retained');
ck(!$j||!DB::table('customer_ledger')->whereIn('reference_type',['EXPENSE_RECOVERY','EXPENSE_RECOVERY_REVERSAL'])->where('reference_id',$j->id)->exists(),'QA customer ledger retained');
echo "EXPENSE_RECOVERY_ROLLBACK_TEST_PASS; NO_TEST_FINANCIAL_ROWS_RETAINED\n";

<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
function ck($v,$s){if(!$v)throw new RuntimeException($s);}
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));ck($admin,'Missing admin');
$session=$app->make('session')->driver();$session->start();\Illuminate\Support\Facades\Auth::setUser($admin);$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
$c=$app->make(\App\Http\Controllers\Web\AdminCustomerJournalMatchController::class);
$jc=$app->make(\App\Http\Controllers\Web\AdminCustomerJournalVoucherController::class);
$r=function($verb,$data=[])use($app,$admin,$session){$r=Request::create('/erp/payments/journals/2/match',$verb,$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);return $r;};
$i=DB::table('invoices')->where('invoice_no','INV-2026-00060')->first();
$j=DB::table('customer_journal_vouchers')->where('voucher_no','JV-2DB6261DAA2491F1')->first();
ck($i&&$j&&$j->status==='POSTED'&&(int)$i->customer_id===(int)$j->credit_customer_id&&(float)$i->balance_due===2000.0&&(float)$j->amount===2000.0,'Target changed; stop before testing');
ck(str_contains($c->show($r('GET'),$j->id)->render(),$i->invoice_no),'Match screen missing invoice');
ck(str_contains(file_get_contents(resource_path('views/customer-journals/index.blade.php')),'erp.customer-journals.match'),'Register navigation missing');
$net=function($id){return round((float)DB::table('customer_ledger')->where('customer_id',$id)->sum('debit')-(float)DB::table('customer_ledger')->where('customer_id',$id)->sum('credit'),2);};
$before=[$net($j->credit_customer_id),$net($j->debit_customer_id),DB::table('customer_payments')->count(),DB::table('customer_payment_allocations')->count(),DB::table('customer_journal_allocations')->count(),DB::table('customer_ledger')->count()];
$payload=['invoice_id'=>$i->id,'expected_available'=>'2000','expected_due'=>'2000','amount'=>'1000','reason'=>'Rollback-only journal matching test'];
DB::beginTransaction();
try{
 $c->store($r('POST',$payload),$j->id);
 $p=DB::table('invoices')->where('id',$i->id)->first();ck((float)$p->balance_due===1000.0&&(float)$p->paid_total===9500.0&&$p->status==='part_paid','Partial match failed');
 $mr=$app->make(\App\Http\Controllers\Web\AdminMoneyReceiptController::class);
 $m=new ReflectionMethod($mr,'verifyInvoice');$m->setAccessible(true);
 $state=$m->invoke($mr,$p);ck($state===[100000,950000,1050000],'Receipt compatibility failed');
 try{$c->store($r('POST',$payload),$j->id);throw new RuntimeException('Stale duplicate accepted');}catch(\Illuminate\Validation\ValidationException $e){}
 $payload['expected_available']='1000';$payload['expected_due']='1000';
 $c->store($r('POST',$payload),$j->id);
 $p=DB::table('invoices')->where('id',$i->id)->first();
 ck((float)$p->balance_due===0.0&&(float)$p->balance_total===0.0&&(float)$p->paid_total===10500.0&&(float)$p->paid_amount===10500.0&&$p->status==='paid','Full match failed');
 ck($net($j->credit_customer_id)===$before[0]&&$net($j->debit_customer_id)===$before[1],'Customer net changed');
 ck(DB::table('customer_payments')->count()===$before[2]&&DB::table('customer_payment_allocations')->count()===$before[3],'Fake receipt created');
 try{$jc->reverse($r('POST',['reason'=>'Rollback-only reverse guard']),$j->id);throw new RuntimeException('Matched journal reverse allowed');}catch(\Illuminate\Validation\ValidationException $e){}
 $allocs=DB::table('customer_journal_allocations')->where('journal_id',$j->id)->where('status','POSTED')->get();
 ck($allocs->count()===2,'Allocation count mismatch');
 foreach($allocs as $a)$c->unmatch($r('POST',['reason'=>'Rollback-only unmatch test']),$j->id,$a->id);
 $p=DB::table('invoices')->where('id',$i->id)->first();
 ck((float)$p->balance_due===2000.0&&(float)$p->paid_total===8500.0&&$p->status==='part_paid','Unmatch failed');
 ck($net($j->credit_customer_id)===$before[0]&&$net($j->debit_customer_id)===$before[1],'Unmatch customer net changed');
 echo "JOURNAL_MATCH_PARTIAL_FULL_UNMATCH_PASS; RECEIPT_VALIDATOR_PASS; DUPLICATE_AND_REVERSAL_GUARDS_PASS; NET_LEDGER_UNCHANGED; NO_CASH_RECEIPT\n";
}finally{while(DB::transactionLevel()>0)DB::rollBack();}
$p=DB::table('invoices')->where('id',$i->id)->first();
ck((float)$p->balance_due===2000.0&&DB::table('customer_journal_allocations')->count()===$before[4]&&DB::table('customer_ledger')->count()===$before[5],'Rollback failed');
echo "JOURNAL_MATCH_ROLLBACK_TEST_PASS; ORIGINAL_INVOICE_UNCHANGED\n";

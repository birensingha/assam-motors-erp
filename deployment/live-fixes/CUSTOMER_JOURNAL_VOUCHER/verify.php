<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
function ck($v,$s){if(!$v)throw new RuntimeException($s);}
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
$dr=DB::table('am_customer_master')->where('customer_code','CUST-000017')->first();
$cr=DB::table('am_customer_master')->where('customer_code','CUS-00061')->first();
ck($admin&&$dr&&$cr,'Missing verified fixtures');
$session=$app->make('session')->driver();$session->start();\Illuminate\Support\Facades\Auth::setUser($admin);$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
$c=$app->make(\App\Http\Controllers\Web\AdminCustomerJournalVoucherController::class);
$r=function($verb,$data=[])use($app,$admin,$session){$r=Request::create('/erp/payments/journals',$verb,$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);return $r;};
ck(str_contains($c->index($r('GET'))->render(),'Post Journal Voucher'),'Missing journal screen');
ck(str_contains(file_get_contents(resource_path('views/layouts/erp.blade.php')),'erp.customer-journals.index'),'Missing navigation');
$key=(string)Str::uuid();
DB::beginTransaction();
try {
 $before=DB::table('customer_ledger')->whereIn('customer_id',[$dr->id,$cr->id])->count();
 $data=['debit_customer_id'=>$dr->id,'credit_customer_id'=>$cr->id,'amount'=>'2000.00','entry_date'=>now('Asia/Kolkata')->toDateString(),'narration'=>'Rollback-only acceptance test','request_key'=>$key,'confirm_on_account'=>'1'];
 $bad=$data;$bad['credit_customer_id']=$dr->id;
 try{$c->store($r('POST',$bad));throw new RuntimeException('Same account accepted');}catch(\Illuminate\Validation\ValidationException $e){}
 $c->store($r('POST',$data));$c->store($r('POST',$data));
 $j=DB::table('customer_journal_vouchers')->where('request_key',$key)->first();ck($j,'Missing voucher');
 $rows=DB::table('customer_ledger')->where('reference_type','CUSTOMER_JOURNAL')->where('reference_id',$j->id)->get();
 ck($rows->count()===2&&$rows->where('customer_id',$dr->id)->sum('debit')==2000&&$rows->where('customer_id',$cr->id)->sum('credit')==2000,'Debit credit mismatch');
 ck($rows->every(fn($x)=>$x->invoice_id===null&&$x->payment_id===null),'Unexpected allocation');
 ck(str_contains($c->print($r('GET'),$j->id)->render(),$j->voucher_no),'Print missing');
 $c->reverse($r('POST',['reason'=>'Rollback-only reversal test']),$j->id);
 $rev=DB::table('customer_ledger')->where('reference_type','CUSTOMER_JOURNAL_REVERSAL')->where('reference_id',$j->id)->get();
 ck($rev->count()===2&&$rev->where('customer_id',$dr->id)->sum('credit')==2000&&$rev->where('customer_id',$cr->id)->sum('debit')==2000,'Reversal mismatch');
 ck(DB::table('customer_ledger')->whereIn('customer_id',[$dr->id,$cr->id])->count()===$before+4,'Unexpected ledger rows');
 try{$c->reverse($r('POST',['reason'=>'Duplicate reversal test']),$j->id);throw new RuntimeException('Duplicate reversal allowed');}catch(\Illuminate\Validation\ValidationException $e){}
 echo "CUSTOMER_JOURNAL_BALANCED_POST_REVERSE_PRINT_PASS; IDEMPOTENCY_PASS\n";
}finally{while(DB::transactionLevel()>0)DB::rollBack();}
ck(!DB::table('customer_journal_vouchers')->where('request_key',$key)->exists(),'Test voucher retained');
ck(!DB::table('customer_ledger')->where('reference_type','CUSTOMER_JOURNAL')->where('reference_id',$j->id)->exists(),'Test ledger retained');
echo "CUSTOMER_JOURNAL_ROLLBACK_TEST_PASS; NO_TEST_ROWS_RETAINED\n";

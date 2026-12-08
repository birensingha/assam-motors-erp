<?php
// Real staging preflight is read-only; all financial mutations use an isolated in-memory database.
require 'vendor/autoload.php';
if(isset($argv[1]))require $argv[1];
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Services\PaidInvoiceAdvanceService as Advance;
use App\Http\Controllers\Web\AdminReturnToJobCardController;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'PAID_RETURN_VERIFY_FAILED: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function cents($v){return (int)round((float)$v*100);}
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();
$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$date=now('Asia/Kolkata')->toDateString();
$job=DB::table('job_cards')->where('job_no','JC-20261122-00066')->first();
$inv=DB::table('invoices')->where('invoice_no','INV-2026-00038')->first();
if($job&&$inv){
 try{
  $p=Advance::transfer((int)$job->id,(int)$inv->id,'Read-only eligibility verification',$date,(int)$user->id,'Verification',true);
  check($p['receipt_count']===2&&cents($p['advance_amount'])===1550000,'Reported two-receipt amount mismatch');
  echo 'PAID_MULTI_REPORTED_CASE_ELIGIBLE RECEIPTS='.$p['receipt_count'].' AMOUNT='.$p['advance_amount'].PHP_EOL;
 }catch(ValidationException $e){throw new RuntimeException('Actual reported case remains blocked: '.implode('; ',array_merge(...array_values($e->errors()))));}
 $req=Request::create('/erp/job-cards/'.$job->id.'/billing-correction','GET');
 $req->setUserResolver(fn()=>$user);$req->setLaravelSession($session);
 $req->setRouteResolver(fn()=>\Illuminate\Support\Facades\Route::getRoutes()->getByName('erp.job-cards.credit-correction'));$app->instance('request',$req);
 $view=$app->call([$app->make(\App\Http\Controllers\Web\AdminJobCardBillingCorrectionPageController::class),'index'],['request'=>$req,'job'=>(int)$job->id]);
 $html=$view->render();
 check(str_contains($html,'name="confirmed_advance"')&&str_contains($html,'am63-commit-return'),'Actual paid billing confirmation missing');
 echo "PAID_RETURN_REPORTED_BILLING_RENDER_PASS\n";
}else throw new RuntimeException('Reported invoice missing');
check(in_array('sqlite',PDO::getAvailableDrivers(),true),'SQLite unavailable; no mutation attempted');
$tables=['am_customer_master','job_cards','invoices','job_card_parts','job_card_labour','invoice_credit_notes','customer_payments','customer_payment_allocations','customer_ledger','customer_advance_transfers','customer_advance_applications','job_card_change_audits','rot_sessions'];
$schemas=[];
foreach($tables as $t){
 $schemas[$t]=DB::select("SELECT COLUMN_NAME AS c, DATA_TYPE AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION",[$t]);
 check(count($schemas[$t])>0,'Actual schema missing '.$t);
}
config(['database.connections.paid_return_test'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
DB::setDefaultConnection('paid_return_test');
check((new \App\Models\JobCard)->getConnection()->getName()==='paid_return_test','JobCard model not isolated');
foreach($schemas as $table=>$columns)Schema::create($table,function(Blueprint $t)use($columns,$table){
 foreach($columns as $c){
  if($c->c==='id'){$t->increments('id');continue;}
  if(in_array($c->d,['int','bigint','smallint','tinyint','mediumint'],true))$t->integer($c->c)->nullable();
  elseif(in_array($c->d,['decimal','numeric','double','float'],true))$t->decimal($c->c,18,4)->nullable();
  else $t->text($c->c)->nullable();
 }
 if($table==='customer_advance_transfers'){$t->unique('receipt_id');$t->index('original_invoice_id');$t->index('credit_note_id');}
 if($table==='customer_advance_applications'){$t->unique('allocation_id');$t->unique(['advance_transfer_id','invoice_id']);}
});
function fixture(int $paid,int $id){
 global $date;
 $gross=15500;$customer=$id;
 DB::table('am_customer_master')->insert(['id'=>$customer]);
 DB::table('job_cards')->insert(['id'=>$id,'job_no'=>'QA-JC-'.$id,'customer_id'=>$customer,'status'=>'invoiced','invoice_id'=>$id,'customer_public_status'=>'Invoiced','closed_at'=>now(),'completed_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
 DB::table('invoices')->insert(['id'=>$id,'invoice_no'=>'QA-INV-'.$id,'job_card_id'=>$id,'customer_id'=>$customer,'invoice_date'=>$date,'status'=>$paid===$gross?'paid':'part_paid','grand_total'=>$gross,'subtotal'=>$gross,'gst_total'=>0,'paid_amount'=>$paid,'paid_total'=>$paid,'balance_due'=>$gross-$paid,'balance_total'=>$gross-$paid]);
 DB::table('job_card_parts')->insert(['job_card_id'=>$id,'total'=>$gross,'gst_percent'=>0]);
 DB::table('customer_payments')->insert(['id'=>$id,'invoice_id'=>$id,'customer_id'=>$customer,'receipt_no'=>'QA-RCPT-'.$id,'payment_status'=>'posted','reference_kind'=>'invoice','total_amount'=>$paid,'allocated_amount'=>$paid,'reversed_at'=>null]);
 DB::table('customer_payment_allocations')->insert(['id'=>$id,'invoice_id'=>$id,'payment_id'=>$id,'amount'=>$paid,'status'=>'posted','reversed_at'=>null]);
 DB::table('customer_ledger')->insert([
  ['customer_id'=>$customer,'invoice_id'=>$id,'job_card_id'=>$id,'payment_id'=>null,'entry_type'=>'DEBIT','reference_type'=>'INVOICE','debit'=>$gross,'credit'=>0],
  ['customer_id'=>$customer,'invoice_id'=>$id,'job_card_id'=>$id,'payment_id'=>$id,'entry_type'=>'CREDIT','reference_type'=>'RECEIPT','debit'=>0,'credit'=>$paid],
 ]);
}
function req($id,$confirmed=true){
 global $user,$session,$date;
 $data=['reason'=>'QA financial correction test','credit_date'=>$date,'confirmed_finance'=>'1'];
 if($confirmed)$data['confirmed_advance']='1';
 $r=Request::create('/erp/job-cards/'.$id.'/return-to-jc/'.$id,'POST',$data);
 $r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);return $r;
}
function blocked($fn,$label){
 try{$fn();}catch(ValidationException $e){echo 'PAID_RETURN_BLOCKED_PASS '.$label.PHP_EOL;return;}
 throw new RuntimeException('Unsafe operation accepted: '.$label);
}
$c=$app->make(AdminReturnToJobCardController::class);
foreach([[15500,14000,10],[15500,15500,20],[15500,17000,30],[6000,14000,40],[6000,5000,50]] as [$paid,$new,$id]){
 fixture($paid,$id);
 $receipt=(array)DB::table('customer_payments')->where('id',$id)->first();
 $c->post(req($id),$id,$id);
 $job=DB::table('job_cards')->where('id',$id)->first();$old=DB::table('invoices')->where('id',$id)->first();
 check($job->status==='in-progress'&&$job->invoice_id===null&&$old->status==='reversed','Not atomic WIP reversal');
 $cn=DB::table('invoice_credit_notes')->where('invoice_id',$id)->first();
 check(cents($cn->credit_amount)===1550000,'Not full credit');
 $advance=DB::table('customer_advance_transfers')->where('original_invoice_id',$id)->first();
 check(cents($advance->remaining_amount)===cents($paid),'Wrong transfer');
 $receipt['allocated_amount']=0;
 check((array)DB::table('customer_payments')->where('id',$id)->first()===$receipt,'Original receipt modified beyond allocation');
 check(DB::table('customer_payment_allocations')->where('id',$id)->value('status')==='reversed','Allocation not reversed');
 check(cents(DB::table('customer_ledger')->where('invoice_id',$id)->sum('debit')-DB::table('customer_ledger')->where('invoice_id',$id)->sum('credit'))===0,'Old invoice ledger imbalance');
 blocked(fn()=>$c->post(req($id),$id,$id),'duplicate');
 $newId=100+$id;
 DB::table('invoices')->insert(['id'=>$newId,'job_card_id'=>$id,'customer_id'=>$id,'invoice_no'=>'QA-NEW-'.$id,'grand_total'=>$new,'paid_amount'=>0,'paid_total'=>0,'balance_due'=>$new,'balance_total'=>$new,'status'=>'issued']);
 DB::table('customer_ledger')->insert(['customer_id'=>$id,'invoice_id'=>$newId,'job_card_id'=>$id,'entry_type'=>'DEBIT','reference_type'=>'INVOICE','debit'=>$new,'credit'=>0]);
 $applied=DB::transaction(fn()=>Advance::applyToNewInvoice($id,$newId,(int)$user->id,'QA'));
 $use=min($paid,$new);$fresh=DB::table('invoices')->where('id',$newId)->first();
 check(cents($applied)===cents($use)&&cents($fresh->balance_due)===cents($new-$use),'Wrong corrected invoice payment');
 check(cents(DB::table('customer_advance_transfers')->where('id',$advance->id)->value('remaining_amount'))===cents($paid-$use),'Wrong surplus advance');
 check(cents(DB::table('customer_ledger')->where('customer_id',$id)->sum('debit')-DB::table('customer_ledger')->where('customer_id',$id)->sum('credit'))===cents($new-$paid),'Customer ledger net wrong');
 echo "PAID_RETURN_CASE_PASS PAID=$paid NEW=$new ADVANCE=".($paid-$use)." DUE=".($new-$use).PHP_EOL;
}
fixture(6000,60);
blocked(fn()=>$c->post(req(60,false),60,60),'missing advance confirmation');
DB::table('customer_payment_allocations')->where('id',60)->update(['amount'=>5999]);
blocked(fn()=>$c->post(req(60),60,60),'mismatched allocation');
check(DB::table('invoice_credit_notes')->where('invoice_id',60)->count()===0,'Blocked invoice mutated');
fixture(15500,70);
DB::table('invoices')->insert(['id'=>207,'invoice_no'=>'QA-OTHER','job_card_id'=>70,'customer_id'=>70,'status'=>'issued']);
blocked(fn()=>$c->post(req(70),70,70),'reopen failure rollback');
check(DB::table('invoices')->where('id',70)->value('status')==='paid'&&DB::table('job_cards')->where('id',70)->value('invoice_id')===70&&DB::table('invoice_credit_notes')->where('invoice_id',70)->count()===0&&DB::table('customer_advance_transfers')->where('original_invoice_id',70)->count()===0&&DB::table('customer_payment_allocations')->where('id',70)->value('status')==='posted','Partial write despite reopen failure');
echo "PAID_RETURN_OUTER_ROLLBACK_PASS\n";
// Multiple receipt fixture matching the actual report (two distinct payments).
function splitFixture(int $id,int $paid,int $first){
 fixture($paid,$id);$second=$paid-$first;
 DB::table('customer_payments')->where('id',$id)->update(['total_amount'=>$first,'allocated_amount'=>$first]);
 DB::table('customer_payment_allocations')->where('id',$id)->update(['amount'=>$first]);
 DB::table('customer_ledger')->where('payment_id',$id)->update(['credit'=>$first]);
 DB::table('customer_payments')->insert(['id'=>$id+1,'invoice_id'=>$id,'customer_id'=>$id,'receipt_no'=>'QA-RCPT-'.($id+1),'payment_status'=>'posted','reference_kind'=>'invoice','total_amount'=>$second,'allocated_amount'=>$second,'reversed_at'=>null]);
 DB::table('customer_payment_allocations')->insert(['id'=>$id+1,'invoice_id'=>$id,'payment_id'=>$id+1,'amount'=>$second,'status'=>'posted','reversed_at'=>null]);
 DB::table('customer_ledger')->insert(['customer_id'=>$id,'invoice_id'=>$id,'job_card_id'=>$id,'payment_id'=>$id+1,'entry_type'=>'CREDIT','reference_type'=>'PAYMENT','debit'=>0,'credit'=>$second]);
}
foreach([[15500,9500,14000,300],[15500,9500,15500,320],[15500,9500,17000,340],[15500,9500,5000,360],[9000,5000,14000,380],[9000,5000,7000,400]] as [$paid,$first,$new,$id]){
 splitFixture($id,$paid,$first);
 $receipts=DB::table('customer_payments')->where('invoice_id',$id)->orderBy('id')->get();
 $c->post(req($id),$id,$id);
 check(DB::table('job_cards')->where('id',$id)->value('status')==='in-progress','Multiple receipt WIP failed');
 check(DB::table('invoice_credit_notes')->where('invoice_id',$id)->count()===1,'More than one CN');
 check(cents(DB::table('invoice_credit_notes')->where('invoice_id',$id)->value('credit_amount'))===1550000,'Full CN missing');
 $advances=DB::table('customer_advance_transfers')->where('original_invoice_id',$id)->get();
 check($advances->count()===2&&cents($advances->sum('remaining_amount'))===cents($paid),'Two advances do not reconcile');
 foreach($receipts as $before){
  $after=(array)DB::table('customer_payments')->where('id',$before->id)->first();$before=(array)$before;$before['allocated_amount']=0;
  check($before===$after,'Receipt changed beyond released allocation');
 }
 check(DB::table('customer_payment_allocations')->where('invoice_id',$id)->where('status','reversed')->count()===2,'Both allocations not released');
 check(cents(DB::table('customer_ledger')->where('invoice_id',$id)->sum('debit')-DB::table('customer_ledger')->where('invoice_id',$id)->sum('credit'))===0,'Old invoice ledger not zero');
 $newId=1000+$id;
 DB::table('invoices')->insert(['id'=>$newId,'job_card_id'=>$id,'customer_id'=>$id,'invoice_no'=>'QA-NEW-'.$id,'grand_total'=>$new,'paid_amount'=>0,'paid_total'=>0,'balance_due'=>$new,'balance_total'=>$new,'status'=>'issued']);
 DB::table('customer_ledger')->insert(['customer_id'=>$id,'invoice_id'=>$newId,'job_card_id'=>$id,'entry_type'=>'DEBIT','reference_type'=>'INVOICE','debit'=>$new,'credit'=>0]);
 $used=DB::transaction(fn()=>Advance::applyToNewInvoice($id,$newId,(int)$user->id,'QA'));
 $use=min($paid,$new);
 check(cents($used)===cents($use),'Wrong combined advance allocation');
 check(cents(DB::table('invoices')->where('id',$newId)->value('balance_due'))===cents($new-$use),'New balance wrong');
 check(cents(DB::table('customer_advance_transfers')->where('original_invoice_id',$id)->sum('remaining_amount'))===cents($paid-$use),'Remaining advance wrong');
 check(cents(DB::table('customer_ledger')->where('customer_id',$id)->sum('debit')-DB::table('customer_ledger')->where('customer_id',$id)->sum('credit'))===cents($new-$paid),'Customer ledger net wrong');
 check(cents(DB::table('customer_payment_allocations')->where('invoice_id',$newId)->sum('amount'))===cents($use),'New allocation sum wrong');
 echo "PAID_MULTI_CASE_PASS RECEIPTS=2 PAID=$paid NEW=$new ADVANCE=".($paid-$use)." DUE=".($new-$use).PHP_EOL;
}
splitFixture(440,15500,9500);
DB::table('customer_payment_allocations')->where('id',441)->update(['amount'=>5999]);
blocked(fn()=>$c->post(req(440),440,440),'second receipt mismatch');
check(DB::table('invoice_credit_notes')->where('invoice_id',440)->count()===0&&DB::table('customer_payment_allocations')->where('invoice_id',440)->where('status','posted')->count()===2,'Mismatch mutated receipts');
splitFixture(460,15500,9500);
try{
 DB::transaction(function()use($date,$user){
  Advance::transfer(460,460,'QA forced outer rollback',$date,(int)$user->id,'QA');
  throw new RuntimeException('INTENTIONAL_ROLLBACK');
 });
 throw new RuntimeException('Expected rollback');
}catch(RuntimeException $e){if($e->getMessage()!=='INTENTIONAL_ROLLBACK')throw $e;}
check(DB::table('invoice_credit_notes')->where('invoice_id',460)->count()===0&&DB::table('customer_advance_transfers')->where('original_invoice_id',460)->count()===0&&DB::table('customer_payment_allocations')->where('invoice_id',460)->where('status','posted')->count()===2,'Multiple transfer rollback failed');
echo "PAID_MULTI_OUTER_ROLLBACK_PASS\n";
DB::purge('paid_return_test');
echo "PAID_RETURN_ISOLATED_TESTS_COMPLETE_NO_REAL_DATA_WRITES\n";

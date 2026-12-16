<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
function ck($v,$s){if(!$v)throw new RuntimeException($s);}
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
ck($admin,'Missing admin');
$session=$app->make('session')->driver();$session->start();\Illuminate\Support\Facades\Auth::setUser($admin);$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
$ctrl=$app->make(\App\Http\Controllers\Web\AdminCustomerChargeTransferController::class);
$req=function($verb,$data=[])use($app,$admin,$session){$r=Request::create('/erp/job-cards/89/charge-transfer',$verb,$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);return $r;};
ck(str_ends_with(parse_url(route('erp.job-cards.charge-transfer.show',89),PHP_URL_PATH),'/job-cards/89/charge-transfer'),'Route incorrect');
ck(str_contains(file_get_contents(resource_path('views/job-cards/lifecycle-panel.blade.php')),'erp.job-cards.charge-transfer.show'),'Job navigation missing');
$view=$ctrl->show($req('GET'),89);$html=$view->render();$d=$view->getData();
ck(str_contains($html,'Save Transfer Draft')&&str_contains($html,'Financial posting locked')&&str_contains($html,'JC-20261216-00089')&&str_contains($html,'Software Flash/Reset'),'Missing form');
$to=$d['customers']->first(fn($x)=>$x->customer_code==='CUST-000017');
ck($to&&$d['labour']->contains('id',286),'Target fixtures missing');
ck($d['original']&&$d['original']->customer_code==='CUST-000061','Original identity not verified');
$engine=DB::selectOne("SELECT ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_charge_transfer_drafts'");
ck($engine&&strtoupper($engine->e)==='INNODB','Draft table must be transactional');
ck(!DB::select("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='customer_charge_transfer_drafts'"),'Unexpected trigger');
DB::beginTransaction();
try{
 $before=DB::table('customer_ledger')->whereIn('customer_id',[$d['original']->id,$to->id])->count();
 $data=['labour_id'=>286,'to_customer_id'=>$to->id,'reason'=>'Rollback-only draft acceptance test'];
 $ctrl->store($req('POST',$data),89);
 $draft=DB::table('customer_charge_transfer_drafts')->where('labour_id',286)->where('status','DRAFT')->first();
 ck($draft&&(int)$draft->from_customer_id===(int)$d['original']->id&&(int)$draft->to_customer_id===(int)$to->id,'Draft not saved correctly');
 ck(abs((float)$draft->amount-1999.99)<0.001,'Draft amount mismatch');
 try{$ctrl->store($req('POST',$data),89);throw new RuntimeException('Duplicate draft allowed');}catch(\Illuminate\Validation\ValidationException $e){}
 $ctrl->cancel($req('POST',['cancel_reason'=>'Rollback-only cancellation test']),89,$draft->id);
 ck(DB::table('customer_charge_transfer_drafts')->where('id',$draft->id)->value('status')==='CANCELLED','Cancel failed');
 ck($before===DB::table('customer_ledger')->whereIn('customer_id',[$d['original']->id,$to->id])->count(),'Ledger unexpectedly changed');
 echo "CUSTOMER_TRANSFER_DRAFT_CREATE_CANCEL_PASS; NO_LEDGER_WRITES\n";
}finally{while(DB::transactionLevel()>0)DB::rollBack();}
echo "CUSTOMER_TRANSFER_DRAFT_RENDER_PASS; CUSTOMER_IDENTITY_VERIFIED; ROLLBACK_TEST; NO_TEST_DRAFT_RETAINED\n";

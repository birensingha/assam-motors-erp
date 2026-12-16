<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
function ck($v,$s){if(!$v)throw new RuntimeException($s);}
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
ck($admin,'Missing admin');
$session=$app->make('session')->driver();$session->start();\Illuminate\Support\Facades\Auth::setUser($admin);$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
$c=$app->make(\App\Http\Controllers\Web\AdminCustomerChargeTransferController::class);
$r=function($job,$verb,$data=[])use($app,$admin,$session){$r=Request::create('/erp/job-cards/'.$job.'/charge-transfer',$verb,$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);return $r;};
$v=$c->show($r(89,'GET'),89);$d=$v->getData();$html=$v->render();
ck(str_contains($html,'PARTS')&&str_contains($html,'LABOUR / ROT')&&str_contains($html,'OUTSIDE LABOUR')&&str_contains($html,'Engine Oil Filter')&&str_contains($html,'Software Flash/Reset'),'Category options missing');
ck($d['original']&&$d['original']->customer_code==='CUS-00061','Original identity not verified');
$to=$d['customers']->first(fn($x)=>$x->customer_code==='CUST-000017');ck($to,'Missing recipient');
$p=$d['items']->first(fn($x)=>$x->kind==='PART'&&!DB::table('customer_charge_transfer_drafts')->where('job_card_id',89)->where('part_id',$x->id)->where('status','DRAFT')->exists());
ck($p,'No unused part fixture');
$osl=DB::table('job_card_labour')->where('billing_included',1)->where('total','>',0)->whereRaw("UPPER(COALESCE(mechanic_name,''))='OSL'")->first();
ck($osl,'Missing OSL fixture');
$ov=$c->show($r($osl->job_card_id,'GET'),$osl->job_card_id);$od=$ov->getData();
ck($od['items']->contains('key','OSL:'.$osl->id)&&str_contains($ov->render(),'OSL:'.$osl->id),'OSL classification failed');
$before=DB::table('customer_charge_transfer_drafts')->count();
DB::beginTransaction();
try {
 $ledger=DB::table('customer_ledger')->count();
 $payload=['line_key'=>$p->key,'to_customer_id'=>$to->id,'reason'=>'Rollback-only parts transfer test'];
 $c->store($r(89,'POST',$payload),89);
 $draft=DB::table('customer_charge_transfer_drafts')->where('job_card_id',89)->where('part_id',$p->id)->where('status','DRAFT')->first();
 ck($draft&&$draft->source_kind==='PART'&&$draft->labour_id===null&&$draft->part_code===$p->code,'Part source not persisted');
 $src=DB::table('job_card_parts')->where('id',$p->id)->first();
 ck(abs((float)$draft->amount-round((float)$src->total+round((float)$src->total*(float)$src->gst_percent/100,2),2))<0.001,'Part amount mismatch');
 try{$c->store($r(89,'POST',$payload),89);throw new RuntimeException('Duplicate accepted');}catch(\Illuminate\Validation\ValidationException $e){}
 $bad=$payload;$bad['line_key']='OSL:'.$d['items']->firstWhere('kind','LABOUR')->id;
 try{$c->store($r(89,'POST',$bad),89);throw new RuntimeException('Forged category accepted');}catch(\Illuminate\Validation\ValidationException $e){}
 $c->cancel($r(89,'POST',['cancel_reason'=>'Rollback-only cancellation test']),89,$draft->id);
 ck(DB::table('customer_charge_transfer_drafts')->where('id',$draft->id)->value('status')==='CANCELLED','Cancellation failed');
 $eligible=$od['original']&&(int)$od['original']->id!==(int)$to->id&&!DB::table('customer_charge_transfer_drafts')->where('labour_id',$osl->id)->where('status','DRAFT')->exists();
 if($eligible){
  $c->store($r($osl->job_card_id,'POST',['line_key'=>'OSL:'.$osl->id,'to_customer_id'=>$to->id,'reason'=>'Rollback-only OSL transfer test']),$osl->job_card_id);
  ck(DB::table('customer_charge_transfer_drafts')->where('labour_id',$osl->id)->where('source_kind','OSL')->where('status','DRAFT')->exists(),'OSL draft not saved');
  echo "OSL_DRAFT_SAVE_PASS\n";
 }else echo "OSL_RENDER_ONLY; NO_ELIGIBLE_IDENTITY_FIXTURE\n";
 ck($ledger===DB::table('customer_ledger')->count(),'Ledger changed unexpectedly');
 echo "CUSTOMER_TRANSFER_PART_SAVE_DUPLICATE_CANCEL_PASS; NO_LEDGER_WRITES\n";
}finally{while(DB::transactionLevel()>0)DB::rollBack();}
ck($before===DB::table('customer_charge_transfer_drafts')->count(),'Test drafts retained');
echo 'TARGET_JOB_89_ITEM_COUNTS '.json_encode($d['items']->countBy('kind')).PHP_EOL;
echo "CUSTOMER_TRANSFER_ALL_ITEMS_TEST_PASS; NO_TEST_DRAFT_RETAINED\n";

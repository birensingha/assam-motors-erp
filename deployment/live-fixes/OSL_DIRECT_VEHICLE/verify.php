<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Services\PurchaseService;
use App\Http\Controllers\Web\AdminPurchasePageController;
use App\Http\Controllers\Web\AdminOslPurchaseBatchController;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'OSL_DIRECT_VERIFY_FAIL '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$mode=$argv[1]??'';
check(in_array($mode,['schema-check','schema-apply','verify'],true),'Unknown mode');
foreach(['job_card_id','labour_line_id'] as $column){
 $c=DB::selectOne('SELECT IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',['workshop_purchases',$column]);
 check($c&&$c->n==='YES','Nullable JC link schema not confirmed');
}
if(Schema::hasColumn('workshop_purchases','direct_vehicle_reg_no')){
 $c=DB::selectOne('SELECT IS_NULLABLE AS n,CHARACTER_MAXIMUM_LENGTH AS l FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',['workshop_purchases','direct_vehicle_reg_no']);
 check($c&&$c->n==='YES'&&(int)$c->l>=20,'Incompatible direct vehicle column');
}elseif($mode==='schema-apply'){
 Schema::table('workshop_purchases',function(Blueprint $t){$t->string('direct_vehicle_reg_no',40)->nullable();});
 echo "OSL_DIRECT_VEHICLE_NULLABLE_COLUMN_ADDED\n";
}elseif($mode==='verify')throw new RuntimeException('Direct vehicle column missing');
echo "OSL_DIRECT_VEHICLE_SCHEMA_PASS\n";
if($mode!=='verify')exit(0);
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$routes=app('router')->getRoutes();
function req($name,$params=[],$payload=[],$method='GET'){
 global $app,$session,$user,$routes;
 $url=route($name,$params);$r=Request::create($url,$method,$payload);
 $r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);$r->setRouteResolver(fn()=>$routes->getByName($name));$app->instance('request',$r);$app['url']->setRequest($r);return $r;
}
$vendor=DB::table('workshop_vendors')->where('active',1)->first();check($vendor!==null,'Active vendor missing');
$master=DB::table('workshop_osl_master')->where('active',1)->first();check($master!==null,'Active OSL master missing');
$s=app(PurchaseService::class);$create=app(AdminPurchasePageController::class);$edit=app(AdminOslPurchaseBatchController::class);
$counts=[];foreach(['job_cards','job_card_labour','invoices','inventory_movements','customer_ledger','workshop_purchases','workshop_purchase_batches'] as $t)$counts[$t]=DB::table($t)->count();
$header=['vendor_id'=>$vendor->id,'purchase_date'=>now('Asia/Kolkata')->toDateString(),'supplier_invoice'=>'QA-ROLLBACK-ONLY','notes'=>'Isolated rollback test'];
$line=['direct_vehicle_reg_no'=>'zz 99-qa 0001','osl_master_id'=>$master->id,'description'=>'QA TEST ONLY','qty'=>1,'unit_cost'=>100,'discount_percent'=>0,'gst_mode'=>'EXTRA','gst_percent'=>18,'customer_rate'=>500,'customer_gst_percent'=>18];
DB::beginTransaction();
try{
 $html=$create->createOsl(req('erp.purchases.osl.create'),$s)->render();
 check(str_contains($html,'am-direct-vehicle')&&str_contains($html,'Use vehicle directly:'),'Create picker not rendered');
 echo "OSL_DIRECT_VEHICLE_CREATE_PICKER_RENDER_PASS\n";
 $r=$create->storeOsl(req('erp.purchases.osl.store',[], $header+['lines'=>[$line]],'POST'),$s);
 $p=DB::table('workshop_purchases')->where('supplier_invoice','QA-ROLLBACK-ONLY')->where('direct_vehicle_reg_no','ZZ99QA0001')->orderByDesc('id')->first();
 check($p&&$p->job_card_id===null&&$p->labour_line_id===null&&$p->customer_billing_status==='DIRECT_PENDING','Direct vehicle purchase failed or linked unexpectedly');
 check((float)$p->total_amount===118.0&&(float)$p->customer_amount===500.0,'Purchase or customer amount mismatch');
 echo "OSL_DIRECT_VEHICLE_CREATE_SAVE_PASS\n";
 foreach(['job_cards','job_card_labour','invoices','inventory_movements','customer_ledger'] as $t)check(DB::table($t)->count()===$counts[$t],'Unexpected transaction '.$t);
 $view=$edit->edit(req('erp.purchases.osl-batch.edit',['purchase'=>$p->id]),(int)$p->id);
 $html=$view->render();check(str_contains($html,'ZZ99QA0001')&&str_contains($html,'am241-direct-plate')&&str_contains($html,'am241-vehicle-picker'),'Edit vehicle reference missing');
 echo "OSL_DIRECT_VEHICLE_EDIT_RENDER_PASS\n";
 $changed=$line;$changed['purchase_id']=$p->id;$changed['direct_vehicle_reg_no']='ZZ99QA0002';
 $added=$line;$added['direct_vehicle_reg_no']='ZZ99QA0003';
 $payload=$header+['reason'=>'QA vehicle number correction','expected_total'=>118,'lines'=>[$changed,$added]];
 $edit->update(req('erp.purchases.osl-batch.update',['purchase'=>$p->id],$payload,'PUT'),(int)$p->id);
 $fresh=DB::table('workshop_purchases')->where('id',$p->id)->first();
 check($fresh->direct_vehicle_reg_no==='ZZ99QA0002'&&$fresh->purchase_no===$p->purchase_no&&$fresh->job_card_id===null,'Vehicle edit failed');
 $batch=DB::table('workshop_purchase_batches')->where('batch_no',$p->purchase_batch_no)->first();
 check($batch&&(int)$batch->item_count===2&&(float)$batch->grand_total===236.0,'Added row/batch totals failed');
 echo "OSL_DIRECT_VEHICLE_EDIT_AND_ADD_LINE_PASS\n";
 $html=$create->show(req('erp.purchases.show',['purchase'=>$p->id]),(int)$p->id,$s)->render();
 check(str_contains($html,'ZZ99QA0002')&&str_contains($html,'Direct OSL'),'Purchase detail direct vehicle display missing');
 $html=$create->print(req('erp.purchases.print',['purchase'=>$p->id]),(int)$p->id,$s)->render();
 check(str_contains($html,'ZZ99QA0002')&&str_contains($html,'DIRECT OSL'),'Purchase print direct vehicle display missing');
 echo "OSL_DIRECT_VEHICLE_DETAIL_PRINT_PASS\n";
 $invalid=$line;$invalid['job_card_id']=1;
 try{$s->saveOslBatch($header+['lines'=>[$invalid]],'QA');throw new RuntimeException('Mixed JC/direct reference accepted');}
 catch(ValidationException $e){echo "OSL_DIRECT_VEHICLE_MIXED_REF_BLOCK_PASS\n";}
 $invalid=$line;$invalid['direct_vehicle_reg_no']='INVALID!';
 try{$s->saveOslBatch($header+['lines'=>[$invalid]],'QA');throw new RuntimeException('Invalid registration accepted');}
 catch(ValidationException $e){echo "OSL_DIRECT_VEHICLE_INVALID_REF_BLOCK_PASS\n";}
 foreach(['job_cards','job_card_labour','invoices','inventory_movements','customer_ledger'] as $t)check(DB::table($t)->count()===$counts[$t],'Unexpected transaction '.$t);
 echo "OSL_DIRECT_VEHICLE_NO_JC_STOCK_SALE_SIDE_EFFECT_PASS\n";
}finally{DB::rollBack();}
foreach($counts as $t=>$n)check(DB::table($t)->count()===$n,'Rollback count mismatch '.$t);
echo "OSL_DIRECT_VEHICLE_ROLLBACK_PASS_NO_TEST_RECORDS_RETAINED\n";

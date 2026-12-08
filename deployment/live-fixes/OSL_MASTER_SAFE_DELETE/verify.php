<?php
// Verify actual register and isolated delete tests. Never delete real catalog rows.
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Http\Controllers\Web\AdminOslQuickMasterController;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'OSL_DELETE_VERIFY_FAILED: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();
$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$c=app(AdminOslQuickMasterController::class);
$req=Request::create('/erp/osl-masters','GET');$req->setUserResolver(fn()=>$user);
$html=$c->index($req)->render();
check(str_contains($html,'am233-delete-form')&&str_contains($html,'Bulk Upload / Update OSL Master')&&str_contains($html,'am233-create-category'),'Delete or existing bulk panel missing');
check(\Illuminate\Support\Facades\Route::has('erp.osl-masters.destroy'),'Delete route missing');
echo "OSL_DELETE_ACTUAL_REGISTER_RENDER_PASS\n";
$usage=new ReflectionMethod($c,'deletionUsage');$usage->setAccessible(true);
$rows=DB::table('workshop_osl_master')->get();
$used=0;$unused=0;
foreach($rows as $row){if($usage->invoke($c,$row)===null)$unused++;else $used++;}
echo 'OSL_REAL_READ_ONLY_USED='.$used.' UNUSED='.$unused.' TOTAL='.$rows->count().PHP_EOL;
check(in_array('sqlite',PDO::getAvailableDrivers(),true),'SQLite unavailable, no writes attempted');
config(['database.connections.osl_delete_test'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
DB::setDefaultConnection('osl_delete_test');
$schemas=[
 'workshop_osl_master'=>['osl_code','osl_name','category','sac_code','default_cost','gst_percent','active','created_at','updated_at'],
 'workshop_purchases'=>['osl_master_id','purchase_type','description'],
 'job_card_labour'=>['mechanic_name','rot_code','description'],
 'job_estimate_items'=>['item_type','reference_id','item_code','description'],
 'workshop_osl_requests'=>['description'],
 'rot_sessions'=>['rot_code','rot_desc'],
 'am_purchase_return_lines'=>['item_description'],
 'job_card_change_audits'=>['before_json','after_json'],
 'purchase_audit_logs'=>['before_json','after_json'],
 'invoice_credit_notes'=>['original_snapshot'],
 'am193_deleted_job_card_audits'=>['snapshot_json'],
 'job_card_delete_audit'=>['snapshot_json'],
 'workshop_owner_audit_logs'=>['admin_user_id','admin_name','action','entity_type','entity_id','job_card_id','staff_id','reason','before_json','after_json','meta_json','created_at'],
];
foreach($schemas as $table=>$cols)Schema::create($table,function(Blueprint $t)use($cols){
 $t->id();foreach($cols as $col)$t->text($col)->nullable();
});
foreach(range(1,7) as $i)DB::table('workshop_osl_master')->insert(['id'=>$i,'osl_code'=>'OSL-T-'.$i,'osl_name'=>'Test Service '.$i]);
DB::table('workshop_purchases')->insert(['osl_master_id'=>2,'purchase_type'=>'OSL','description'=>'Historical cost']);
DB::table('job_card_labour')->insert(['mechanic_name'=>'OSL','rot_code'=>'OSL-T-3','description'=>'Changed name']);
DB::table('job_estimate_items')->insert(['item_type'=>'OSL','reference_id'=>4,'description'=>'Estimate item']);
DB::table('invoice_credit_notes')->insert(['original_snapshot'=>json_encode(['lines'=>[['osl_master_id'=>5]]])]);
DB::table('job_card_change_audits')->insert(['before_json'=>json_encode(['description'=>'Test Service 6','rot_code'=>'OSL-T-6'])]);
DB::table('workshop_osl_requests')->insert(['description'=>'test service 7']);
function requestDelete($user,$session,int $id):Request{
 $req=Request::create('/erp/osl-masters/'.$id,'DELETE',['reason'=>'Isolated deletion test','confirm_delete'=>'1']);
 $req->setUserResolver(fn()=>$user);$req->setLaravelSession($session);return $req;
}
foreach(range(2,7) as $id){
 try{$c->destroy(requestDelete($user,$session,$id),$id);throw new RuntimeException('Used item deletion accepted: '.$id);}catch(ValidationException $e){}
 check(DB::table('workshop_osl_master')->where('id',$id)->exists(),'Used row removed');
}
echo "OSL_DELETE_PURCHASE_JC_ESTIMATE_INVOICE_AUDIT_REQUEST_GUARDS_PASS\n";
$c->destroy(requestDelete($user,$session,1),1);
check(!DB::table('workshop_osl_master')->where('id',1)->exists(),'Unused row not deleted');
check(DB::table('workshop_owner_audit_logs')->where('action','OSL_MASTER_DELETE_UNUSED')->where('entity_id','1')->exists(),'Deletion audit missing');
check(DB::table('workshop_osl_master')->count()===6,'Unexpected deletion count');
echo "OSL_DELETE_UNUSED_AND_AUDIT_PASS\n";
$create=Request::create('/erp/osl-masters/quick-create','POST',['name'=>'Mixed Case new service','category'=>'body Painting','sac_code'=>'998729']);
$create->setUserResolver(fn()=>$user);
$result=$c->store($create)->getData(true);
check(DB::table('workshop_osl_master')->where('id',$result['id'])->value('category')==='body Painting','Category create lost case');
$edit=Request::create('/erp/osl-masters/'.$result['id'],'POST',['name'=>'Mixed Case new service','category'=>'small letter category','default_cost'=>10,'gst_percent'=>18,'active'=>'1','reason'=>'Isolated category test','sac_code'=>'998729']);
$edit->setUserResolver(fn()=>$user);$edit->setLaravelSession($session);$c->update($edit,(int)$result['id']);
check(DB::table('workshop_osl_master')->where('id',$result['id'])->value('category')==='small letter category','Category update lost case');
$create=Request::create('/erp/osl-masters/quick-create','POST',['name'=>'Default category test','sac_code'=>'998729']);
$create->setUserResolver(fn()=>$user);$result=$c->store($create)->getData(true);
check(DB::table('workshop_osl_master')->where('id',$result['id'])->value('category')==='outside labour','Default category not lowercase');
echo "OSL_CATEGORY_CREATE_UPDATE_DEFAULT_CASE_PASS\n";
DB::purge('osl_delete_test');
echo "OSL_DELETE_ISOLATED_TESTS_COMPLETE_REAL_DATA_UNCHANGED\n";

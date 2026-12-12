<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
set_exception_handler(static function(\Throwable $e){fwrite(STDERR,'OSL_ROLLBACK_VERIFY_FAIL '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
if(Schema::hasColumn('workshop_purchases','direct_vehicle_reg_no')){
 $n=DB::table('workshop_purchases')->whereNotNull('direct_vehicle_reg_no')->count();
 echo 'OSL_ROLLBACK_DIRECT_RECORD_COUNT='.$n.PHP_EOL;
 check($n===0,'Vehicle-only purchase rows exist; rollback would hide references. No data or files changed by guard.');
}
if(($argv[1]??'')==='guard')exit(0);
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
function req($name,$params=[]){
 global $app,$session,$user;
 $r=Request::create(route($name,$params),'GET');$r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);$r->setRouteResolver(fn()=>app('router')->getRoutes()->getByName($name));$app->instance('request',$r);$app['url']->setRequest($r);return $r;
}
$s=app(\App\Services\PurchaseService::class);
$create=app(\App\Http\Controllers\Web\AdminPurchasePageController::class);
$html=$create->createOsl(req('erp.purchases.osl.create'),$s)->render();
check(str_contains($html,'am232-job-menu')&&!str_contains($html,'am-direct-vehicle')&&!str_contains($html,'Use vehicle directly:'),'Original create selector not restored');
echo "OSL_ROLLBACK_ORIGINAL_CREATE_RENDER_PASS\n";
$p=DB::table('workshop_purchases')->where('purchase_type','OSL')->where('record_status','ACTIVE')->whereNotNull('job_card_id')->whereNotNull('purchase_batch_no')->orderByDesc('id')->first();
check($p!==null,'Existing OSL purchase not found');
$edit=app(\App\Http\Controllers\Web\AdminOslPurchaseBatchController::class);
$html=$edit->edit(req('erp.purchases.osl-batch.edit',['purchase'=>$p->id]),(int)$p->id)->render();
check(str_contains($html,'Select JC OSL billing line')&&!str_contains($html,'am241-vehicle-picker'),'Original edit dropdown not restored');
echo "OSL_ROLLBACK_ORIGINAL_EDIT_RENDER_PASS\n";
echo "OSL_ROLLBACK_VERIFY_COMPLETE_NO_FINANCIAL_WRITES\n";

<?php
// Staging-only: render actual master and test CSV create/update against isolated SQLite.
// No customer or real master row is changed.
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Http\Controllers\Web\AdminOslQuickMasterController;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
set_exception_handler(static function(\Throwable $e):void {fwrite(STDERR,'OSL_MASTER_VERIFY_FAILED: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function requirePass(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$app['session']->driver()->start();
$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
$app['auth']->setUser($user);
$c=app(AdminOslQuickMasterController::class);
$req=Request::create('/erp/osl-masters','GET');$req->setUserResolver(fn()=>$user);
$html=$c->index($req)->render();
requirePass(str_contains($html,'Bulk Upload / Update OSL Master')&&str_contains($html,'Download Template'),'Bulk UI missing');
echo 'OSL_MASTER_ACTUAL_RENDER_PASS BYTES='.strlen($html).PHP_EOL;
requirePass(\Illuminate\Support\Facades\Route::has('erp.osl-masters.bulk-csv')&&\Illuminate\Support\Facades\Route::has('erp.osl-masters.export-csv'),'Routes missing');
echo "OSL_MASTER_ROUTES_PASS\n";
requirePass(in_array('sqlite',PDO::getAvailableDrivers(),true),'SQLite unavailable; no writes attempted');
config(['database.connections.osl_test'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
DB::setDefaultConnection('osl_test');
Schema::create('workshop_osl_master',function(Blueprint $t){
 $t->id();$t->string('osl_code')->unique();$t->string('osl_name');$t->string('category');$t->string('sac_code')->nullable();
 $t->decimal('default_cost',12,2);$t->decimal('gst_percent',5,2);$t->boolean('active');$t->timestamps();
});
DB::table('workshop_osl_master')->insert(['osl_code'=>'OSL-TEST-001','osl_name'=>'OLD TEST SERVICE','category'=>'OUTSIDE LABOUR','sac_code'=>'998729','default_cost'=>100,'gst_percent'=>18,'active'=>1,'created_at'=>now(),'updated_at'=>now()]);
$tmp=tempnam(sys_get_temp_dir(),'osl_csv_');
$session=$app['session']->driver();
function bulkRequest($user,$session,$tmp,string $mode):Request{
 $file=new UploadedFile($tmp,'osl-test.csv','text/csv',null,true);
 $req=Request::create('/erp/osl-masters/bulk-csv','POST',['mode'=>$mode,'reason'=>'Isolated automated CSV test','confirm'=>'1'],[],['csv_file'=>$file]);
 $req->setUserResolver(fn()=>$user);$req->setLaravelSession($session);return $req;
}
try{
 file_put_contents($tmp,"osl_code,osl_name,sac_code,category,default_cost,gst_percent,active\nOSL-TEST-001,Old Test Service,998729,Painting,125,18,1\n,New mixed Case Service,998729,Painting,200,18,1\n");
 $c->bulkCsv(bulkRequest($user,$session,$tmp,'preview'));
 requirePass(DB::table('workshop_osl_master')->count()===1,'Preview made writes');
 echo "OSL_BULK_PREVIEW_NO_WRITES_PASS\n";
 $c->bulkCsv(bulkRequest($user,$session,$tmp,'apply'));
 $updated=DB::table('workshop_osl_master')->where('osl_code','OSL-TEST-001')->first();
 requirePass((int)$updated->id===1&&$updated->osl_name==='Old Test Service'&&(float)$updated->default_cost===125.0,'Update lost case or identity');
 requirePass(DB::table('workshop_osl_master')->where('osl_name','New mixed Case Service')->exists(),'New service missing');
 requirePass(DB::table('workshop_osl_master')->count()===2,'Unexpected duplicate');
 echo "OSL_BULK_CREATE_UPDATE_STABLE_ID_CASE_PASS\n";
 file_put_contents($tmp,"osl_code,osl_name,sac_code,category,default_cost,gst_percent,active\n,old test service,998729,Painting,200,18,1\n");
 try{$c->bulkCsv(bulkRequest($user,$session,$tmp,'preview'));throw new RuntimeException('Duplicate accepted');}catch(ValidationException $e){}
 requirePass(DB::table('workshop_osl_master')->count()===2,'Duplicate wrote rows');
 echo "OSL_BULK_CASE_INSENSITIVE_DUPLICATE_REJECT_PASS\n";
 file_put_contents($tmp,"osl_code,osl_name,sac_code,category,default_cost,gst_percent,active\nOSL-TEST-001,Old Test Service Updated,998729,Painting,150,18,1\n");
 $c->bulkCsv(bulkRequest($user,$session,$tmp,'preview'));
 DB::table('workshop_osl_master')->where('id',1)->update(['default_cost'=>130]);
 try{$c->bulkCsv(bulkRequest($user,$session,$tmp,'apply'));throw new RuntimeException('Stale preview accepted');}catch(ValidationException $e){}
 requirePass((float)DB::table('workshop_osl_master')->where('id',1)->value('default_cost')===130.0,'Stale overwrite');
 echo "OSL_BULK_STALE_PREVIEW_REJECT_PASS\n";
 $create=Request::create('/erp/osl-masters/quick-create','POST',['name'=>'Single mixed Case Service','sac_code'=>'998729']);
 $create->setUserResolver(fn()=>$user);$res=$c->store($create)->getData(true);
 requirePass($res['name']==='Single mixed Case Service','Single creation uppercase regression');
 $edit=Request::create('/erp/osl-masters/'.$res['id'],'POST',['name'=>'single Mixed Case Service','category'=>'Outside Labour','default_cost'=>100,'gst_percent'=>18,'active'=>'1','reason'=>'Isolated test','sac_code'=>'998729']);
 $edit->setUserResolver(fn()=>$user);$edit->setLaravelSession($session);$c->update($edit,(int)$res['id']);
 requirePass(DB::table('workshop_osl_master')->where('id',$res['id'])->value('osl_name')==='single Mixed Case Service','Single update uppercase regression');
 echo "OSL_SINGLE_CREATE_UPDATE_CASE_PASS\n";
}finally{unlink($tmp);DB::purge('osl_test');}
echo "OSL_MASTER_ISOLATED_TESTS_COMPLETE_REAL_DATA_UNCHANGED\n";

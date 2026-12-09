<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use App\Services\RotWorkflowService;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'JC_OPEN_VERIFY_FAILED: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$now=CarbonImmutable::now('Asia/Kolkata');
$due=DB::table('rot_sessions')->where('status','Running')->whereNotNull('start_time')->get()->filter(fn($r)=>$now->gte(RotWorkflowService::midnightCutoff(CarbonImmutable::parse($r->start_time,'Asia/Kolkata'))))->values();
echo 'JC_ROT_OVERDUE_BEFORE='.$due->count().PHP_EOL;
// Invoke existing authorized midnight job, not a manual financial/attendance change.
$count=app(RotWorkflowService::class)->pauseMidnightOverdueRot();
echo 'JC_ROT_AUTO_PAUSED_NOW='.$count.PHP_EOL;
foreach($due as $r){
 $fresh=DB::table('rot_sessions')->where('id',$r->id)->first();
 check($fresh&&$fresh->status==='Paused'&&$fresh->start_time===null,'Overdue session not paused');
 $history=json_decode($fresh->pauses??'[]',true);
 $last=end($history);
 $cutoff=RotWorkflowService::midnightCutoff(CarbonImmutable::parse($r->start_time,'Asia/Kolkata'));
 check(($last['reason']??'')==='AUTO_MIDNIGHT_PAUSE'&&($last['paused_at']??'')===$cutoff->toDateTimeString(),'Incorrect midnight history');
 check((int)$fresh->total_seconds===(int)$r->total_seconds+max(0,(int)CarbonImmutable::parse($r->start_time,'Asia/Kolkata')->diffInSeconds($cutoff,false)),'Incorrect ROT elapsed time');
 check($fresh->last_action_by===null,'System actor incorrectly stored');
}
echo 'JC_ROT_MIDNIGHT_HISTORY_AND_SECONDS_PASS'.PHP_EOL;
check(app(RotWorkflowService::class)->pauseMidnightOverdueRot()===0,'Duplicate pause');
echo "JC_ROT_IDEMPOTENT_PASS\n";
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$route=\Illuminate\Support\Facades\Route::getRoutes()->getByName('erp.job-cards.show');
$ids=collect([66])->merge($due->pluck('job_card_id'))->merge(DB::table('job_cards')->orderByDesc('id')->limit(2)->pluck('id'))->unique()->filter(fn($id)=>DB::table('job_cards')->where('id',$id)->exists())->values();
check($ids->isNotEmpty(),'No Job Cards for verification');
foreach($ids as $id){
 $req=Request::create('/erp/job-cards/'.$id,'GET');$req->setUserResolver(fn()=>$user);$req->setLaravelSession($session);$req->setRouteResolver(fn()=>$route);$app->instance('request',$req);
 $view=$app->call([$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class),'show'],['request'=>$req,'job'=>(int)$id]);
 $html=$view->render();
 check(strlen($html)>1000,'Empty Job Card view');
 echo 'JC_DETAIL_RENDER_PASS ID='.$id.' BYTES='.strlen($html).PHP_EOL;
}
echo "JC_OPEN_VERIFICATION_COMPLETE\n";

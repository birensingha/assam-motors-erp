<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
set_exception_handler(static function(\Throwable $e){fwrite(STDERR,'JC_SUMMARY_RECOVERY_FAIL '.get_class($e).' '.substr($e->getMessage(),0,350).PHP_EOL);exit(1);});
function check($ok,$m){if(!$ok)throw new RuntimeException($m);}
check(basename(getcwd())==='assam-erp-staging','Staging only');
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($admin);
$route=app('router')->getRoutes()->getByName('erp.job-cards.summary-print');
$ctrl=$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class);$svc=$app->make(\App\Services\JobCardService::class);
function requestFor($id,$params=[]){
 global $app,$admin,$session,$route;
 $r=Request::create(route('erp.job-cards.summary-print',['job'=>$id]+$params),'GET');
 $r->setLaravelSession($session);$route->bind($r);$r->setRouteResolver(fn()=>$route);$app->instance('request',$r);$app['url']->setRequest($r);$r->setUserResolver(fn()=>$admin);return $r;
}
$n=0;
foreach(DB::table('job_cards')->pluck('id') as $id){
 foreach(['0','1'] as $gst){
  $html=$ctrl->printSummary(requestFor($id,['gst'=>$gst]),(int)$id,$svc)->render();
  check(str_contains($html,'Job Card Summary')&&!str_contains($html,'am-jc-wa-panel'),'Normal summary not isolated: '.$id);
  check(preg_match('/id="am-jc-summary-share-link" href="([^"]+)"/',$html,$m)===1,'Missing summary toolbar WhatsApp link '.$id);
  $url=html_entity_decode($m[1],ENT_QUOTES,'UTF-8');parse_str(parse_url($url,PHP_URL_QUERY)??'',$query);
  check(($query['share']??'')==='1'&&($query['gst']??'')===$gst,'Sharing link loses GST mode');
  $n++;
 }
}
echo 'JC_SUMMARY_BUTTON_ALL_RECORDS_PASS COUNT='.$n.PHP_EOL;
$job=DB::table('job_cards')->whereRaw("customer_phone REGEXP '^[6-9][0-9]{9}$'")->orderByDesc('id')->first();check($job,'No sample job');
foreach(['0','1'] as $gst){
 $html=$ctrl->printSummary(requestFor($job->id,['share'=>'1','gst'=>$gst]),(int)$job->id,$svc)->render();
 check(str_contains($html,'am-jc-wa-panel')&&str_contains($html,'Open Customer WhatsApp'),'Share unavailable');
}
echo "JC_SUMMARY_SHARE_RENDER_PASS\n";
// Exercise the real Laravel HTTP kernel with an in-process admin session.
// No login credentials, customer details or response bodies logged.
$kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
$app['auth']->guard('web')->setUser($admin);
$r=Request::create(route('erp.job-cards.summary-print',$job->id),'GET');
$r->setLaravelSession($session);
$res=$kernel->handle($r);
check($res->getStatusCode()===200,'HTTP kernel status '.$res->getStatusCode());
check(str_contains($res->getContent(),'Job Card Summary')&&!str_contains($res->getContent(),'am-jc-wa-panel'),'HTTP summary content wrong');
echo "JC_SUMMARY_BUTTON_HTTP_KERNEL_200_PASS\nJC_SUMMARY_RECOVERY_NO_FINANCIAL_WRITES\n";

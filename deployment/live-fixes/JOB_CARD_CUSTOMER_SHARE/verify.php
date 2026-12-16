<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
set_exception_handler(static function(\Throwable $e){fwrite(STDERR,'JC_SHARE_VERIFY_FAIL '.get_class($e).' '.substr($e->getMessage(),0,500).PHP_EOL);exit(1);});
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
check(basename(getcwd())==='assam-erp-staging','Staging only');
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$app['auth']->setUser($admin);$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
$job=DB::table('job_cards')->whereRaw("customer_phone REGEXP '^[6-9][0-9]{9}$'")->orderByDesc('id')->first();check($job,'No job with valid mobile');
function req($name,$id,$params=[]){
 global $app,$admin,$session;
 $route=app('router')->getRoutes()->getByName($name);
 check(in_array('auth:web',$route->gatherMiddleware(),true)&&in_array(\App\Http\Middleware\EnsureErpAdmin::class,$route->gatherMiddleware(),true),'Admin middleware missing');
 $r=Request::create(route($name,['job'=>$id]+$params),'GET');$r->setLaravelSession($session);$route->bind($r);$r->setRouteResolver(fn()=>$route);$app->instance('request',$r);$app['url']->setRequest($r);$r->setUserResolver(fn()=>$admin);return $r;
}
$ctrl=$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class);$svc=$app->make(\App\Services\JobCardService::class);
$html=$ctrl->show(req('erp.job-cards.show',$job->id),(int)$job->id,$svc)->render();
check(str_contains($html,'Send to Customer')&&str_contains($html,'share=1'),'Job Card shortcut missing');
echo "JC_SHARE_JOB_CARD_SHORTCUT_PASS\n";
foreach(['0','1'] as $gst){
 $html=$ctrl->printSummary(req('erp.job-cards.summary-print',$job->id,['share'=>'1','gst'=>$gst]),(int)$job->id,$svc)->render();
 foreach(['am-jc-wa-panel','Open Customer WhatsApp','Copy Message','Share PDF + Message','navigator.canShare','@media print{.am-jc-share{display:none!important}}','NOT A TAX INVOICE'] as $n)check(str_contains($html,$n),'Missing summary share control');
 check(preg_match('/id="am-jc-customer-chat" href="([^"]+)"/',$html,$m)===1,'Missing chat link');
 $url=html_entity_decode($m[1],ENT_QUOTES,'UTF-8');$parts=parse_url($url);parse_str($parts['query']??'',$query);
 check(($parts['host']??'')==='wa.me'&&($parts['path']??'')==='/91'.$job->customer_phone,'Wrong customer destination');
 foreach([$job->job_no,$job->vehicle_reg_no,$job->customer_name] as $n)if(trim((string)$n)!=='')check(str_contains($query['text']??'',(string)$n),'Message record mismatch');
 check(str_contains($html,'aria-expanded="true"'),'Share panel not open');
 echo "JC_SHARE_SUMMARY_MESSAGE_AND_DESTINATION_PASS GST=$gst\n";
}
$bad=clone $job;$bad->customer_phone='123';
$html=view('job-cards.partials.customer-whatsapp',['job'=>$bad,'amMismatch'=>false])->render();
check(str_contains($html,'Valid customer mobile number required')&&!str_contains($html,'https://wa.me/'),'Invalid mobile link not blocked');
echo "JC_SHARE_INVALID_PHONE_BLOCK_PASS\nJC_SHARE_READ_ONLY_NO_MESSAGES_SENT\n";

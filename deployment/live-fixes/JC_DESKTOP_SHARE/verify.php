<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
function check($ok,$m){if(!$ok)throw new RuntimeException($m);}
check(basename(getcwd())==='assam-erp-staging','Staging only');
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$app['auth']->setUser($admin);$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
$job=DB::table('job_cards')->where('id',57)->first();check($job,'Reported Job Card missing');
$route=app('router')->getRoutes()->getByName('erp.job-cards.summary-print');
$ctrl=$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class);$svc=$app->make(\App\Services\JobCardService::class);
foreach([false,true] as $share){
 $r=Request::create(route('erp.job-cards.summary-print',['job'=>57,'gst'=>'0']+($share?['share'=>'1']:[])),'GET');$r->setLaravelSession($session);$route->bind($r);$r->setRouteResolver(fn()=>$route);$app->instance('request',$r);$app['url']->setRequest($r);$r->setUserResolver(fn()=>$admin);
 $html=$ctrl->printSummary($r,57,$svc)->render();
 check(str_contains($html,'Job Card Summary'),'Summary missing');
 if(!$share){check(!str_contains($html,'am-jc-desktop-guide'),'Normal print must remain isolated');continue;}
 foreach(['am-jc-desktop-guide','https://web.whatsapp.com/send','if(!mobile||windows)','navigator.share(data)','Open Customer WhatsApp Web','am-jc-customer-chat'] as $s)check(str_contains($html,$s),'Missing desktop/mobile control');
 check(strpos($html,'if(!mobile||windows)')<strpos($html,'navigator.share(data)'),'Desktop gate must precede native share');
 check(preg_match('/id="am-jc-customer-chat" href="([^"]+)"/',$html,$m)===1,'Customer chat missing');
 $parts=parse_url(html_entity_decode($m[1],ENT_QUOTES,'UTF-8'));parse_str($parts['query']??'',$q);
 check(($parts['host']??'')==='wa.me'&&str_ends_with($parts['path']??'',substr(preg_replace('/\D/','',$job->customer_phone),-10)),'Wrong customer destination');
 check(str_contains($q['text']??'',$job->job_no),'Wrong job reference');
}
echo "JC_DESKTOP_SHARE_JOB_57_RENDER_PASS\nJC_DESKTOP_SHARE_NORMAL_PRINT_ISOLATED_PASS\nJC_DESKTOP_SHARE_NO_MESSAGES_SENT\n";

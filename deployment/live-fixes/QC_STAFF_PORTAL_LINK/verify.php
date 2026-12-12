<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'STAFF_QC_VERIFY_FAIL '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$routes=app('router')->getRoutes();
$matches=[];
foreach($routes as $r){
 if(in_array('GET',$r->methods(),true)&&preg_match('~^staff/qc/\{[^}]+\}$~',trim($r->uri(),'/')))$matches[]=$r;
}
check(count($matches)===1,'Expected one Staff Portal QC review GET route');
$route=$matches[0];$name=$route->getName();
check(is_string($name)&&$name!=='','Staff QC route unnamed');
$middleware=$route->gatherMiddleware();
check(in_array('staff_web',$middleware,true)||count(array_filter($middleware,fn($x)=>stripos($x,'staff')!==false))>0,'Staff auth middleware not confirmed');
echo 'STAFF_QC_ROUTE_META='.json_encode(['name'=>$name,'uri'=>$route->uri(),'middleware'=>$middleware,'action'=>$route->getActionName()]).PHP_EOL;
if(($argv[1]??'')==='route')exit(0);
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$id=66;
$job=\Illuminate\Support\Facades\DB::table('job_cards')->where('id',$id)->first();
check($job&&$job->job_no==='JC-20261122-00066','Target identity mismatch');
$req=\Illuminate\Http\Request::create('https://staging.assammotors.com/erp/job-cards/'.$id,'GET');
$req->setUserResolver(fn()=>$user);$req->setLaravelSession($session);
$req->setRouteResolver(fn()=>$routes->getByName('erp.job-cards.show'));$app->instance('request',$req);
$app['url']->setRequest($req);
$view=$app->call([$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class),'show'],['request'=>$req,'job'=>$id]);
$html=$view->render();
check(preg_match('~<a\b[^>]*href="([^"]+)"[^>]*>[^<]*(?:<[^>]+>[^<]*){0,4}Open Staff QC Review~i',$html,$m)===1,'Staff QC link not rendered on JC66');
$href=html_entity_decode($m[1],ENT_QUOTES);
check(parse_url($href,PHP_URL_PATH)==='/staff/qc/66','Wrong Staff QC target: '.$href);
check(!str_contains($html,'Open Admin QC Review'),'Old Admin QC button remains');
$staffReq=\Illuminate\Http\Request::create($href,'GET');
$matched=$routes->match($staffReq);
check($matched->getName()===$name,'Rendered link fails route matching');
echo 'STAFF_QC_JC66_RENDER_PASS URL='.$href.PHP_EOL;
echo 'STAFF_QC_EXISTING_STAFF_ROUTE_AND_AUTH_RETAINED'.PHP_EOL;
echo 'STAFF_QC_VERIFY_COMPLETE_NO_QC_SUBMISSION'.PHP_EOL;

<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
// Only relevant exception header; no request bodies, SQL bindings or stack arguments.
$files=glob(storage_path('logs/laravel*.log'));usort($files,fn($a,$b)=>filemtime($b)<=>filemtime($a));
foreach(array_slice($files,0,3) as $f){
 $h=fopen($f,'rb');fseek($h,max(0,filesize($f)-3000000));$s=stream_get_contents($h);fclose($h);
 foreach(array_slice(array_values(array_filter(explode("\n",$s),fn($l)=>preg_match('/^\[.*\].*ERROR:/',$l)&&preg_match('/summary-print|customer-whatsapp|JobCardSummary|job-cards\/.*summary/i',$l))),-15) as $l){
   $l=explode(' {"',$l,2)[0];echo 'SUMMARY_ERROR '.substr(preg_replace('/\b[0-9]{10,}\b/','[redacted]',$l),0,1200).PHP_EOL;
 }
}
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$app['auth']->setUser($admin);$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
$ctrl=$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class);$svc=$app->make(\App\Services\JobCardService::class);
$route=app('router')->getRoutes()->getByName('erp.job-cards.summary-print');
$ids=DB::table('job_cards')->orderByDesc('id')->pluck('id');$ok=0;$failed=0;
foreach($ids as $id){
 try{
  $r=Request::create(route('erp.job-cards.summary-print',$id),'GET');$r->setLaravelSession($session);$route->bind($r);$r->setRouteResolver(fn()=>$route);$app->instance('request',$r);$app['url']->setRequest($r);$r->setUserResolver(fn()=>$admin);
  $ctrl->printSummary($r,(int)$id,$svc)->render();$ok++;
 }catch(Throwable $e){$failed++;echo 'RENDER_FAIL JOB='.$id.' '.get_class($e).' '.substr(preg_replace('/\b[0-9]{10,}\b/','[redacted]',$e->getMessage()),0,600).PHP_EOL;}
}
echo 'SUMMARY_RENDER_TOTAL OK='.$ok.' FAIL='.$failed.PHP_EOL;
foreach(['resources/views/job-cards/summary-print.blade.php','resources/views/job-cards/partials/customer-whatsapp.blade.php'] as $p){echo 'SOURCE_HASH '.$p.' '.hash_file('sha256',base_path($p)).PHP_EOL;}
echo 'SUMMARY_AUDIT_COMPLETE_NO_WRITES'.PHP_EOL;

<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
set_exception_handler(static function(\Throwable $e){fwrite(STDERR,'ROT_SINGLE_ROW_VERIFY_FAIL '.get_class($e).' '.substr($e->getMessage(),0,500).PHP_EOL);exit(1);});
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
check(basename(getcwd())==='assam-erp-staging','Staging only');
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$app['auth']->setUser($admin);$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
$target=DB::table('job_card_labour as l')->join('job_cards as j','j.id','=','l.job_card_id')->join('rot_sessions as r','r.labour_line_id','=','l.id')->whereRaw('LOWER(r.status)=?',['completed'])->whereRaw("LOWER(l.description) LIKE ?",['%comprehensive oil service%'])->orderByDesc('l.id')->first(['j.id as job_id','l.id as labour_id']);
if(!$target)$target=DB::table('job_card_labour as l')->join('job_cards as j','j.id','=','l.job_card_id')->join('rot_sessions as r','r.labour_line_id','=','l.id')->whereRaw('LOWER(r.status)=?',['completed'])->orderByDesc('l.id')->first(['j.id as job_id','l.id as labour_id']);
check($target!==null,'No completed ROT found');
$id=(int)$target->job_id;
$route=app('router')->getRoutes()->getByName('erp.job-cards.show');
$r=Request::create(route('erp.job-cards.show',$id),'GET');$r->setLaravelSession($session);$route->bind($r);$r->setRouteResolver(fn()=>$route);$app->instance('request',$r);$app['url']->setRequest($r);$r->setUserResolver(fn()=>$admin);
$html=$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class)->show($r,$id,$app->make(\App\Services\JobCardService::class))->render();
foreach(['id="AM_ROT_SINGLE_ACTION_ROW_V2"','rot-meta','rot-status-block','am95-completed-actions','data-am-clock','data-am-balance','data-am-progress','data-am-percent','Report Work Complaint','Edit ROT Start / End / Time','History','height:30px!important'] as $token)check(str_contains($html,$token),'Missing rendered control '.$token);
foreach(['am122-rot-inline-tools','flex-flow:row nowrap!important','display:contents!important','row.appendChild(bar)','Admin Full ROT Correction','Void ROT','Edit Billing'] as $token)check(str_contains($html,$token),'Missing single-row integration '.$token);
echo 'ROT_SINGLE_ROW_COMPLETED_CARD_RENDER_PASS JOB='.$id.PHP_EOL;
echo 'ROT_SINGLE_ROW_CLOCK_AND_ORIGINAL_ACTIONS_PRESENT'.PHP_EOL;
echo 'ROT_SINGLE_ROW_READ_ONLY_VERIFICATION_PASS'.PHP_EOL;

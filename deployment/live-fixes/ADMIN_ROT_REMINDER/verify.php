<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Http\Controllers\Web\AdminRotReminderController as C;
use Carbon\CarbonImmutable as T;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
function ck($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function ts($s){return T::parse('2026-12-19 '.$s,'Asia/Kolkata');}
function fixture(array $changes=[]){return (object)array_replace(['id'=>'QA-ROT','status'=>'Running','std_hours'=>'1.00','total_seconds'=>0,'start_time'=>'2026-12-19 10:00:00','staff_id'=>10],$changes);}
ck(basename(getcwd())==='assam-erp-staging','Staging only');
$x=C::timing(fixture(),ts('10:54:59'));ck($x['remaining_seconds']===301&&$x['stage']==='upcoming','Warning too early');
$x=C::timing(fixture(),ts('10:55:00'));ck($x['remaining_seconds']===300&&$x['stage']==='warning'&&$x['due_at']==='11:00:00','Five-minute boundary failed');
$next=C::timing(fixture(),ts('10:55:01'));ck($next['key']===$x['key']&&$next['remaining_seconds']===299,'Warning identity/countdown failed');
ck(C::timing(fixture(),ts('11:00:00'))['stage']==='due','Due time wrong');
ck(C::timing(fixture(),ts('11:02:00'))['remaining_seconds']===-120,'Overtime wrong');
$paused=fixture(['status'=>'Paused','start_time'=>null,'total_seconds'=>1200]);ck(C::timing($paused,ts('10:30:00'))===null,'Paused alert generated');
$resumed=fixture(['total_seconds'=>1200,'start_time'=>'2026-12-19 10:30:00']);
$rt=C::timing($resumed,ts('11:05:00'));ck($rt['remaining_seconds']===300&&$rt['due_at']==='11:10:00'&&$rt['key']!==$x['key'],'Resume/10-minute pause calculation failed');
ck(C::timing($resumed,ts('11:04:59'))['stage']==='upcoming','Resume warning too early');
foreach(['Assigned','Completed','Paused'] as $s)ck(C::timing(fixture(['status'=>$s]),ts('11:00:00'))===null,'Non-running alert generated');
ck(C::timing(fixture(['std_hours'=>0]),ts('10:55:00'))===null,'Zero standard alert');
ck(C::timing(fixture(['start_time'=>'2026-12-18 23:59:00']),ts('10:55:00'))===null,'Stale midnight row notified');
ck(C::timing(fixture(['start_time'=>'2026-12-19 11:00:00']),ts('10:55:00'))===null,'Future start notified');
ck(C::timing(fixture(['std_hours'=>'0.05']),ts('10:00:00'))['stage']==='warning','Short ROT must warn immediately');
echo "ROT_REMINDER_5_MIN_BOUNDARY_PAUSE_RESUME_COMPLETE_OVERTIME_PASS\n";
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
ck($admin,'Missing authorized admin fixture');
$c=app(C::class);
$session=$app->make('session')->driver();$session->start();Auth::setUser($admin);$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
$r=function($user)use($app,$session){$r=Request::create('/erp/rot-reminders/poll','GET');$r->setLaravelSession($session);$app->instance('request',$r);$r->setUserResolver(fn()=>$user);return $r;};
$response=$c->poll($r($admin));$json=$response->getData(true);
ck($response->getStatusCode()===200&&$json['warning_seconds']===300&&is_array($json['items']),'Actual poll response invalid');
ck(str_contains($response->headers->get('Cache-Control'),'no-store'),'Reminder must not cache');
foreach($json['items'] as $item)ck($item['remaining_seconds']<=300&&str_contains($item['job_url'],'job-cards'),'Bad live reminder');
$anonymous=$r(null);ck($anonymous->user()===null,'Anonymous test resolver not isolated');try{$c->poll($anonymous);throw new RuntimeException('Anonymous admitted');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $ex){ck($ex->getStatusCode()===403,'Wrong access denial');}
$staff=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>!$u->isAdmin());
if($staff){$staffReq=$r($staff);ck($staffReq->user()===$staff,'Staff test resolver not isolated');try{$c->poll($staffReq);throw new RuntimeException('Staff admitted');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $ex){ck($ex->getStatusCode()===403,'Wrong staff denial');}}
ck(\Illuminate\Support\Facades\Route::has('erp.rot-reminders.poll'),'Poll route missing');
echo 'ROT_REMINDER_LIVE_POLL_AND_ADMIN_GUARD_PASS; LIVE_RUNNING='.$json['running_count'].' ALERTS='.count($json['items']).' SUPPRESSED='.$json['suppressed_count'].PHP_EOL;
// Render an existing authenticated ERP view that inherits the shared layout.
$req=$r($admin);
$jc=app(\App\Http\Controllers\Web\AdminCustomerJournalVoucherController::class);
$html=$jc->index($req)->render();
ck(str_contains($html,'id="amrot-trigger"')&&str_contains($html,'id="amrot-panel"')&&str_contains($html,'Snooze 2 min')&&str_contains($html,'rot-reminders/poll'),'Shared Admin layout mount missing');
echo "ROT_REMINDER_SHARED_ADMIN_LAYOUT_RENDER_PASS; NO_DATABASE_WRITES\n";

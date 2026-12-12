<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Http\Request;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'QC_BACK_NAV_VERIFY_FAIL: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$routes=app('router')->getRoutes();
foreach(['erp.job-cards.show','erp.dashboard'] as $name){
 $m=$routes->getByName($name)->gatherMiddleware();
 check(in_array('auth:web',$m,true)&&in_array(\App\Http\Middleware\EnsureErpAdmin::class,$m,true),'ERP authentication changed: '.$name);
}
$m=$routes->getByName('staff.qc.show')->gatherMiddleware();
check(in_array('auth:staff_web',$m,true)&&in_array(\App\Http\Middleware\EnsureStaffUser::class,$m,true),'Staff authentication changed');
echo "QC_BACK_NAV_AUTH_ROUTES_PASS\n";
$id=66;$card=DB::table('job_cards')->where('id',$id)->first();
check($card&&$card->job_no==='JC-20261122-00066','Target identity mismatch');
$qc=DB::table('workshop_qc_checks')->where('job_card_id',$id)->orderByDesc('id')->first();
check($qc&&$qc->assigned_staff_id>0,'Assigned QC missing');
$staff=\App\Models\ErpAuthUser::query()->where('active',1)->where('staff_id',$qc->assigned_staff_id)->get()->first(fn($u)=>$u->isStaff());
check($staff!==null,'Active linked staff missing');
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->get()->first(fn($u)=>$u->isAdmin());
check($admin!==null,'Admin missing');
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
function bindRequest($url,$name,$user,$guard){
 global $app,$routes,$session;
 Auth::shouldUse($guard);Auth::guard($guard)->setUser($user);
 $r=Request::create($url,'GET');$r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);
 $r->setRouteResolver(fn()=>$routes->getByName($name));$app->instance('request',$r);$app['url']->setRequest($r);return $r;
}
$req=bindRequest('https://staging.assammotors.com/staff/qc/66','staff.qc.show',$staff,'staff_web');
$view=$app->make(\App\Http\Controllers\Web\StaffQcController::class)->show($req,$id);
$html=$view->render();
$href='https://staging.assammotors.com/erp/job-cards/66#workshop-lifecycle-billing';
check(str_contains($html,'href="'.$href.'"')&&str_contains($html,'Back to Job Card'),'QC header return missing');
$data=$view->getData();$data['qc']=clone $data['qc'];$data['qc']->result='PASS';
$session->put('success','QC PASS submitted. Admin can continue to Ready for Delivery.');
$passHtml=view('staff.qc-review',$data)->render();
check(preg_match('~<div class="note success"[^>]*>.*?href="'.preg_quote($href,'~').'".*?Back to Job Card.*?</div>~s',$passHtml)===1,'QC success banner return missing');
$session->forget('success');
echo 'QC_BACK_NAV_STAFF_QC_HEADER_AND_PASS_BANNER_PASS URL='.$href.PHP_EOL;
$portal=file_get_contents(resource_path('views/staff/portal.blade.php'));
check(preg_match('~<nav class="staff-top-actions"[^>]*>.*?</nav>~s',$portal,$match)===1,'Portal nav missing');
$nav=Blade::render($match[0]);
check(str_contains($nav,'href="https://staging.assammotors.com/erp/dashboard"')&&str_contains($nav,'Back to Workshop ERP'),'Portal return missing');
echo "QC_BACK_NAV_STAFF_PORTAL_NAV_RENDER_PASS\n";
$req=bindRequest('https://staging.assammotors.com/erp/job-cards/66','erp.job-cards.show',$admin,'web');
// Render actual Job Card within a rollback transaction: controller may invoke normal ROT housekeeping.
DB::beginTransaction();
try{
 $html=$app->call([$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class),'show'],['request'=>$req,'job'=>$id])->render();
 check(substr_count($html,'id="workshop-lifecycle-billing"')===1&&str_contains($html,'Workshop Lifecycle & Billing'),'Lifecycle anchor missing or duplicate');
 echo "QC_BACK_NAV_ACTUAL_JC66_ANCHOR_RENDER_PASS\n";
}finally{DB::rollBack();}
echo "QC_BACK_NAV_VERIFICATION_COMPLETE_NO_QC_SUBMISSION\n";

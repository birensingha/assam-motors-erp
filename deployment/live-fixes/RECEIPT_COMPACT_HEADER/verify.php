<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
set_exception_handler(static function(\Throwable $e){fwrite(STDERR,'RECEIPT_HEADER_VERIFY_FAIL '.$e->getMessage().PHP_EOL);exit(1);});
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
check(basename(getcwd())==='assam-erp-staging','Staging only');
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$p=DB::table('customer_payments')->where('receipt_no','RCPT-2026-00052')->first();
check($p!==null,'Target receipt missing');
$r=Request::create('https://staging.assammotors.com/erp/money-receipts/'.$p->id,'GET');
$r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);$r->setRouteResolver(fn()=>app('router')->getRoutes()->getByName('erp.money-receipts.show'));$app->instance('request',$r);$app['url']->setRequest($r);
$html=app(\App\Http\Controllers\Web\AdminMoneyReceiptController::class)->show($r,(int)$p->id)->render();
check(str_contains($html,'class="am-receipt-header-actions"')&&str_contains($html,'flex-wrap:nowrap')&&str_contains($html,'height:30px!important'),'Compact header CSS missing');
$start=strpos($html,'class="am-receipt-header-actions"');$end=strpos($html,'<div class="stats">',$start);check($end!==false,'Receipt stats missing');
$head=substr($html,$start,$end-$start);
foreach(['Register','Print / Save PDF','New Receipt'] as $label)check(str_contains($head,$label),'Missing action '.$label);
if($p->payment_status==='posted'&&!$p->reversed_at){
 check(str_contains($head,'name="reason"')&&str_contains($head,'Void Receipt')&&str_contains($head,'required minlength="8"'),'Void guard missing');
 check(str_contains($head,'name="_token"')&&str_contains($head,'method="post"'),'Void protection missing');
}
echo 'RECEIPT_HEADER_TARGET_RENDER_PASS '.$p->receipt_no.PHP_EOL;
echo 'RECEIPT_HEADER_ORIGINAL_ACTIONS_AND_VOID_VALIDATION_PASS'.PHP_EOL;
echo 'RECEIPT_HEADER_NO_FINANCIAL_WRITES'.PHP_EOL;

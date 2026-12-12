<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'RETURN_JC_COMPACT_VERIFY_FAIL: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
foreach(['index'=>'am62-ack','credit-correction'=>'am63-consent'] as $name=>$cls){
 $source=file_get_contents(resource_path('views/job-cards/'.$name.'.blade.php'));
 foreach(['confirmed_finance','confirmed_advance'] as $field){
  check(preg_match('~<label\b[^>]*class="[^"]*'.$cls.'[^"]*"[^>]*>(?:(?!</label>).)*<input\b(?=[^>]*name="'.$field.'")(?=[^>]*\brequired\b)(?=[^>]*type="checkbox")[^>]*>.*?</label>~s',$source)===1,'Missing mandatory confirmation '.$name.' '.$field);
 }
 check(str_contains($source,'width:16px!important;height:16px!important')&&str_contains($source,'flex-direction:row!important'),'Compact CSS missing '.$name);
 echo 'RETURN_JC_COMPACT_SOURCE_PASS '.$name.PHP_EOL;
}
$r=Request::create('https://staging.assammotors.com/erp/job-cards','GET');
$r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);
$r->setRouteResolver(fn()=>app('router')->getRoutes()->getByName('erp.job-cards.index'));$app->instance('request',$r);$app['url']->setRequest($r);
DB::beginTransaction();
try{
 $html=$app->call([$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class),'index'],['request'=>$r])->render();
 foreach(['.am62-dialog label.am62-ack > input[type="checkbox"]','name="confirmed_finance"','name="confirmed_advance"','CONFIRM &amp; RETURN TO JC'] as $token){
  if($token==='CONFIRM &amp; RETURN TO JC')check(str_contains(html_entity_decode($html),'CONFIRM & RETURN TO JC'),'Submit button missing');
  else check(str_contains($html,$token),'Register render missing '.$token);
 }
 echo "RETURN_JC_COMPACT_REGISTER_RENDER_PASS\n";
}finally{DB::rollBack();}
echo "RETURN_JC_COMPACT_VERIFY_COMPLETE_NO_FINANCIAL_WRITES\n";

<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'ERP_MODULE_VERIFY_FAILED: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$req=\Illuminate\Http\Request::create('/erp/configuration','GET');$req->setUserResolver(fn()=>$user);
$route=\Illuminate\Support\Facades\Route::getRoutes()->getByName('erp.configuration');
$req->setRouteResolver(fn()=>$route);$app->instance('request',$req);
$html=view('dashboard.configuration')->render();
if(!preg_match('/const CATALOG=(\[[^\r\n]*\]);/',$html,$match))throw new RuntimeException('Rendered catalog missing');
$catalog=json_decode($match[1],true,512,JSON_THROW_ON_ERROR);
foreach(['Purchase','Sales','Estimate','Job Cards','Payments','Receipts'] as $m){
 $rows=array_filter($catalog,fn($x)=>$x['module']===$m);
 if(!count($rows))throw new RuntimeException('Module missing '.$m);
 echo 'ERP_MODULE_RENDERED='.$m.' TABLES='.count($rows).PHP_EOL;
}
if(str_contains($html,'data-title="') && preg_match('/id="am-column-width-context"[^>]*data-title=/', $html))throw new RuntimeException('Transaction page title still in context');
foreach($catalog as $item){
 if(preg_match('/\bJC-\d{6,}/',$item['label']))throw new RuntimeException('Job card number leaked into settings');
 if(count($item['headers'])<2)throw new RuntimeException('Missing headings');
}
echo 'ERP_MODULE_STATIC_CATALOG_RENDER_PASS TOTAL='.count($catalog).PHP_EOL;
$req=\Illuminate\Http\Request::create('/erp/osl-masters','GET');$req->setUserResolver(fn()=>$user);
$route=\Illuminate\Support\Facades\Route::getRoutes()->getByName('erp.osl-masters.index');$req->setRouteResolver(fn()=>$route);$app->instance('request',$req);
$html=$app->make(\App\Http\Controllers\Web\AdminOslQuickMasterController::class)->index($req)->render();
if(!str_contains($html,'data-route="erp.osl-masters.index"')||!str_contains($html,'am233-delete-form')||!str_contains($html,'am-column-widths-script'))throw new RuntimeException('OSL page regression');
echo "ERP_MODULE_OSL_RENDER_PASS\n";
echo "ERP_MODULE_READ_ONLY_VERIFY_COMPLETE\n";

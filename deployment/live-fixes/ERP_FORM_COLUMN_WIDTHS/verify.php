<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'ERP_COLUMN_VERIFY_FAILED: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$req=\Illuminate\Http\Request::create('/erp/osl-masters','GET');$req->setUserResolver(fn()=>$user);
$route=\Illuminate\Support\Facades\Route::getRoutes()->getByName('erp.osl-masters.index');
$req->setRouteResolver(fn()=>$route);$app->instance('request',$req);
$html=$app->make(\App\Http\Controllers\Web\AdminOslQuickMasterController::class)->index($req)->render();
foreach(['am-column-widths-script','data-route="erp.osl-masters.index"','Service Name','am233-delete-form','am233-confirm-apply'] as $token)
 if(!str_contains($html,$token))throw new RuntimeException('OSL render missing '.$token);
echo 'ERP_COLUMN_OSL_ACTUAL_RENDER_PASS'.PHP_EOL;
$req=\Illuminate\Http\Request::create('/erp/configuration','GET');$req->setUserResolver(fn()=>$user);
$route=\Illuminate\Support\Facades\Route::getRoutes()->getByName('erp.configuration');
$req->setRouteResolver(fn()=>$route);$app->instance('request',$req);
$html=view('dashboard.configuration')->render();
foreach(['am-column-settings','Form / Column Width Settings','am-column-widths-script'] as $token)
 if(!str_contains($html,$token))throw new RuntimeException('Configuration render missing '.$token);
echo 'ERP_COLUMN_CONFIGURATION_ACTUAL_RENDER_PASS'.PHP_EOL;
echo 'ERP_COLUMN_READ_ONLY_TEST_COMPLETE'.PHP_EOL;

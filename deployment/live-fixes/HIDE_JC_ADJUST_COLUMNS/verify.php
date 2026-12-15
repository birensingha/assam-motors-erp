<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function check($x,$msg){if(!$x)throw new RuntimeException($msg);}
check(basename(getcwd())==='assam-erp-staging','Staging only');
$r=app('router')->getRoutes()->getByName('erp.job-cards.index');
check($r&&$r->uri()==='erp/job-cards','Register route mismatch');
$p=resource_path('views/partials/am-column-widths.blade.php');
$s=file_get_contents($p);
check(substr_count($s,"if(route==='erp.job-cards.index')return;")===1,'Route-specific exclusion missing');
check(strpos($s,"root.querySelectorAll('table').forEach(register);")<strpos($s,"if(route==='erp.job-cards.index')return;"),'Saved layouts must still apply');
check(strpos($s,"if(route==='erp.job-cards.index')return;")<strpos($s,"const toggle=el('button','Adjust columns'"),'Toolbar exclusion too late');
check(str_contains($s,"const config=document.getElementById('am-column-settings')")&&str_contains($s,"am-erp-column-widths-v2:"),'Column settings missing');
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$request=\Illuminate\Http\Request::create(route('erp.job-cards.index'),'GET');$request->setUserResolver(fn()=>$user);$request->setRouteResolver(fn()=>$r);$app->instance('request',$request);$app['url']->setRequest($request);$app['auth']->setUser($user);
$html=view('partials.am-column-widths')->render();
check(str_contains($html,'data-route="erp.job-cards.index"'),'Rendered route context mismatch');
check(str_contains($html,"if(route==='erp.job-cards.index')return;"),'Rendered exclusion missing');
echo "JC_ADJUST_BUTTON_ROUTE_RENDER_PASS\nJC_ADJUST_BUTTON_OTHER_MODULES_AND_SAVED_WIDTHS_RETAINED\n";

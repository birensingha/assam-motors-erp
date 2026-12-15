<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(DB::select("SELECT TABLE_NAME AS t,GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION SEPARATOR ',') AS cols FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME REGEXP '(estimate|invoice.*item|invoice.*line|counter|osl.*sale|labour_master|rot_master|attendance|procurement|goods_receipt|purchase_order|feedback|grn|diagnosis)' GROUP BY TABLE_NAME ORDER BY TABLE_NAME") as $t)echo 'SCHEMA '.$t->t.' '.$t->cols.PHP_EOL;
foreach(['erp.masters.item-ledger','erp.masters.parts','erp.masters.labour','erp.masters.vehicles','erp.osl-masters.index','erp.staff-finance.index','erp.attendance','erp.estimates.show','erp.invoices.show','erp.procurement.grn.show','erp.job-cards.admin-qc-review','erp.payments.show','am.customer-engagement.index','erp.hr.operations','erp.rot.history','erp.customers.show'] as $name){
 $r=app('router')->getRoutes()->getByName($name);if(!$r)continue;
 $a=explode('@',$r->getActionName());if(count($a)!==2||!class_exists($a[0]))continue;$m=new ReflectionMethod($a[0],$a[1]);$lines=file($m->getFileName());$s=implode('',array_slice($lines,$m->getStartLine()-1,$m->getEndLine()-$m->getStartLine()+1));echo 'METHOD '.$name.' '.$r->getActionName().PHP_EOL.substr($s,0,8500).PHP_EOL;
}
$p=resource_path('views/layouts/erp.blade.php');echo 'LAYOUT_HEADER '.PHP_EOL.implode('',array_slice(file($p),170,47)).PHP_EOL;
echo 'ROUTES_TOP '.PHP_EOL.implode('',array_slice(file(base_path('routes/web.php')),0,75)).PHP_EOL;
echo 'UNIVERSAL_SEARCH_DETAIL_AUDIT_PASS_NO_WRITES'.PHP_EOL;

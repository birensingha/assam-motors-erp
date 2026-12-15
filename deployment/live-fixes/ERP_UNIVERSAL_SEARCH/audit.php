<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(app('router')->getRoutes() as $r)if(in_array('GET',$r->methods())&&str_starts_with($r->uri(),'erp/'))echo 'ROUTE '.json_encode([$r->uri(),$r->getName()]).PHP_EOL;
$tables=DB::select("SELECT TABLE_NAME AS t,GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION SEPARATOR ',') AS cols FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_NAME REGEXP '^(job_card|workshop_|am_|staff|invoice|estimate|customer_payment|customer_ledger|parts|rot_|vehicles)' ) GROUP BY TABLE_NAME ORDER BY TABLE_NAME");
foreach($tables as $t)echo 'SCHEMA '.$t->t.' '.$t->cols.PHP_EOL;
$p=resource_path('views/layouts/erp.blade.php');$s=file_get_contents($p);$lines=explode("\n",$s);
foreach($lines as $i=>$l)if(preg_match('/topbar|page-shell|<header|<main|@yield|@stack|@include.*(nav|header)/i',$l))echo 'LAYOUT '.($i+1).' '.substr($l,0,1200).PHP_EOL;
echo 'ROUTE_GROUP '.PHP_EOL;foreach(explode("\n",file_get_contents(base_path('routes/web.php'))) as $i=>$l)if(preg_match('/Route::.*(prefix|middleware|dashboard|job-cards.*show)/',$l))echo ($i+1).' '.substr($l,0,700).PHP_EOL;
echo 'UNIVERSAL_SEARCH_AUDIT_PASS_NO_WRITES'.PHP_EOL;

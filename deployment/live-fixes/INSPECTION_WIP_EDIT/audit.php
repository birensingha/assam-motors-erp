<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$files=[];
foreach(app('router')->getRoutes() as $r){
 if(!preg_match('/inspection|job-cards.*(?:wip|start-work|lifecycle)/i',$r->uri()))continue;
 echo 'ROUTE '.json_encode([$r->uri(),$r->methods(),$r->getName(),$r->getActionName(),$r->gatherMiddleware()]).PHP_EOL;
 $a=explode('@',$r->getActionName());
 if(count($a)===2&&class_exists($a[0])){$m=new ReflectionMethod($a[0],$a[1]);$f=$m->getFileName();$lines=file($f);echo 'METHOD '.$a[0].'@'.$a[1].PHP_EOL.implode('',array_slice($lines,$m->getStartLine()-1,$m->getEndLine()-$m->getStartLine()+1)).PHP_EOL;$files[$f]=true;}
}
foreach(['resources/views/job-cards/show.blade.php','resources/views/job-cards/lifecycle-panel.blade.php','resources/views/staff/assigned-inspection.blade.php','resources/views/staff/portal.blade.php'] as $p){
 if(!is_file($p))continue;echo 'VIEW '.$p.PHP_EOL;$lines=file($p);$ix=[];
 foreach($lines as $i=>$l)if(preg_match('/inspection|start.work/i',$l))for($j=max(0,$i-2);$j<=min(count($lines)-1,$i+2);$j++)$ix[$j]=1;
 ksort($ix);foreach($ix as $i=>$v)echo ($i+1).' '.substr($lines[$i],0,1600);
}
foreach(DB::select("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_NAME LIKE '%inspection%' OR TABLE_NAME LIKE '%defect%')") as $t){echo 'SCHEMA '.$t->t.' '.json_encode(DB::select('SELECT COLUMN_NAME AS c,COLUMN_TYPE AS t,IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t->t])).PHP_EOL;}
echo 'JOB_STATES '.json_encode(DB::table('job_cards')->select('status','inspection_status',DB::raw('count(*) as n'))->groupBy('status','inspection_status')->get()).PHP_EOL;
echo 'INSPECTION_WIP_AUDIT_COMPLETE_NO_WRITES'.PHP_EOL;

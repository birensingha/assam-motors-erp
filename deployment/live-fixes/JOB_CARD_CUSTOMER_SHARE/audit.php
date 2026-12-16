<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(app('router')->getRoutes() as $r){
 if(!preg_match('/erp\/.*(?:grn|job-cards.*(?:print|share|pdf)|whatsapp)/i',$r->uri()))continue;
 echo 'ROUTE '.json_encode([$r->uri(),$r->getName(),$r->methods(),$r->getActionName()]).PHP_EOL;
 $a=explode('@',$r->getActionName());if(count($a)===2&&class_exists($a[0])&&preg_match('/share|pdf|print|summary/i',$a[1])){$m=new ReflectionMethod($a[0],$a[1]);echo 'METHOD '.$a[1].PHP_EOL.implode('',array_slice(file($m->getFileName()),$m->getStartLine()-1,$m->getEndLine()-$m->getStartLine()+1)).PHP_EOL;}
}
foreach(['resources/views/procurement/grn-show.blade.php','resources/views/job-cards/show.blade.php','resources/views/job-cards/summary-print.blade.php','routes/web.php'] as $p){
 if(!is_file($p))continue;$s=file_get_contents($p);echo 'SOURCE '.$p.PHP_EOL;
 $lines=explode("\n",$s);$ix=[];
 foreach($lines as $i=>$l)if(preg_match('/whatsapp|navigator.share|canShare|share.*pdf|pdf.*share|summary-print|print.*job.card|Job Card Summary|grn.*pdf|grn.*share/i',$l))for($j=max(0,$i-5);$j<=min(count($lines)-1,$i+10);$j++)$ix[$j]=true;
 ksort($ix);foreach($ix as $i=>$v)echo ($i+1).' '.substr($lines[$i],0,2200).PHP_EOL;
}
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(public_path('js'))) as $f){if($f->isFile()&&preg_match('/share|whatsapp|grn/i',$f->getFilename()))echo 'JS '.$f->getFilename().PHP_EOL.substr(file_get_contents($f->getPathname()),0,20000).PHP_EOL;}
echo 'JOB_CARD_SHARE_AUDIT_PASS_NO_WRITES'.PHP_EOL;

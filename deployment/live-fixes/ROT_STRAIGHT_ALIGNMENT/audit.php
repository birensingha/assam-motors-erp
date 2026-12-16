<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$s=file_get_contents(resource_path('views/job-cards/show.blade.php'));
$lines=explode("\n",$s);$ix=[];
foreach($lines as $i=>$l)if(preg_match('/rot-actions|Admin Full ROT Correction|Void ROT|Edit Billing|Edit ROT Billing|am95-completed|am-v647-time-editor|rot-full-correction|rot-billing/i',$l))for($j=max(0,$i-2);$j<=min(count($lines)-1,$i+3);$j++)$ix[$j]=true;
ksort($ix);foreach($ix as $i=>$v)echo ($i+1).' '.substr($lines[$i],0,2000).PHP_EOL;
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views/job-cards'))) as $f){if(!$f->isFile()||!str_ends_with($f->getFilename(),'.blade.php')||$f->getFilename()==='show.blade.php')continue;$s=file_get_contents($f->getPathname());if(!preg_match('/Admin Full ROT Correction|Void ROT|Edit Billing|am95-completed-actions|Edit ROT Billing|rot-actions/i',$s))continue;echo 'PARTIAL '.$f->getFilename().PHP_EOL;foreach(explode("\n",$s) as $i=>$l)if(preg_match('/Admin Full ROT Correction|Void ROT|Edit Billing|Edit ROT Billing|rot-actions|<script|appendChild|insertAdjacent|className|style|<form|<details/i',$l))echo ($i+1).' '.substr($l,0,1300).PHP_EOL;}
echo "ROT_ACTION_ROW_AUDIT_PASS\n";

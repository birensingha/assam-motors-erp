<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$p=resource_path('views/job-cards/show.blade.php');$s=file_get_contents($p);
$lines=explode("\n",$s);$indices=[];
foreach($lines as $i=>$l)if(preg_match('/class="rot-(main|meta|actions|status-block|card)|Edit ROT Billing|Report Work Complaint|Admin Full ROT Correction|Edit ROT Start|FIX94_COMPACT_MECHANIC_ROT_CARD|am94-clock-foot|rot-time-editor/',$l))for($j=max(0,$i-3);$j<=min(count($lines)-1,$i+4);$j++)$indices[$j]=true;
ksort($indices);foreach($indices as $i=>$v)echo ($i+1).' '.substr($lines[$i],0,1800).PHP_EOL;
foreach(['dashboard/partials/rot-live-clock.blade.php','job-cards/rot-time-editor.blade.php'] as $f){$p=resource_path('views/'.$f);if(is_file($p))echo 'PARTIAL '.$f.PHP_EOL.substr(file_get_contents($p),0,22000).PHP_EOL;}
echo 'ROT_ALIGNMENT_AUDIT_PASS_NO_WRITES'.PHP_EOL;

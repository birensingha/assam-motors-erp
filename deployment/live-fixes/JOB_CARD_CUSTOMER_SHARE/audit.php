<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(['resources/views/procurement/grn-print.blade.php','resources/views/job-cards/summary-print.blade.php'] as $p){echo 'SOURCE '.$p.PHP_EOL.file_get_contents(base_path($p)).PHP_EOL;}
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $f){if(!$f->isFile()||!str_ends_with($f->getFilename(),'.blade.php'))continue;$s=file_get_contents($f->getPathname());if(!preg_match('/navigator\.share|html2pdf|jsPDF|wa\.me|api\.whatsapp\.com/i',$s))continue;echo 'SHARE_VIEW '.str_replace(base_path().'/','',$f->getPathname()).PHP_EOL;foreach(explode("\n",$s) as $i=>$l)if(preg_match('/navigator\.share|html2pdf|jsPDF|wa\.me|api\.whatsapp\.com|canShare/i',$l))echo ($i+1).' '.substr($l,0,1200).PHP_EOL;}
echo 'PDF_LIBS '.json_encode(array_values(array_filter(array_keys(json_decode(file_get_contents(base_path('composer.json')),true)['require']),fn($x)=>preg_match('/pdf/i',$x)))).PHP_EOL;
echo 'JOB_CARD_SHARE_DETAIL_AUDIT_PASS'.PHP_EOL;

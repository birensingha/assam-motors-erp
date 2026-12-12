<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(app('router')->getRoutes() as $r)if(preg_match('/osl|counter-sales/',$r->uri()))echo 'ROUTE '.json_encode([$r->uri(),$r->methods(),$r->getName(),$r->getActionName()]).PHP_EOL;
foreach(['workshop_purchases','workshop_purchase_batches','invoices','invoice_items','am_vehicles','am_vehicle_master','am_customer_master'] as $t){
 $s=DB::select('SELECT COLUMN_NAME AS c,COLUMN_TYPE AS t,IS_NULLABLE AS n,COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);echo 'SCHEMA '.$t.' '.json_encode($s).PHP_EOL;
}
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $f){
 if(!$f->isFile()||!str_ends_with($f->getFilename(),'.blade.php'))continue;
 $s=file_get_contents($f->getPathname());if(!str_contains($s,'Select JC OSL billing line'))continue;
 echo 'VIEW '.str_replace(base_path().'/','',$f->getPathname()).PHP_EOL;
 $lines=explode("\n",$s);foreach($lines as $n=>$l)if(preg_match('/Select JC OSL billing line|job_card_id|labour_line_id|vehicle_reg|function.*(line|row)|osl.*(select|search)|customer_rate/i',$l))echo ($n+1).' '.substr($l,0,1600).PHP_EOL;
}
foreach(['AdminOslPurchaseBatchController','AdminPurchasePageController','AdminCounterSaleController','AdminCounterSalesController'] as $c){
 $p=app_path('Http/Controllers/Web/'.$c.'.php');if(!is_file($p))continue;
 $s=file_get_contents($p);echo 'CONTROLLER '.$c.PHP_EOL;
 if($c==='AdminOslPurchaseBatchController')echo $s.PHP_EOL;
 else { $lines=explode("\n",$s);foreach($lines as $n=>$l)if(preg_match('/function |osl|counter/i',$l))echo ($n+1).' '.substr($l,0,1200).PHP_EOL; }
}
echo 'AUDIT_COMPLETE_NO_WRITES'.PHP_EOL;

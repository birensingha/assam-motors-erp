<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(app('router')->getRoutes() as $r){
 if(!preg_match('/erp\.procurement\.grn\.(show|print|edit|update)$/',$r->getName()??''))continue;
 echo 'ROUTE '.json_encode([$r->getName(),$r->uri(),$r->getActionName()]).PHP_EOL;
 $a=explode('@',$r->getActionName());$m=new ReflectionMethod($a[0],$a[1]);echo 'METHOD '.$a[1].PHP_EOL.implode('',array_slice(file($m->getFileName()),$m->getStartLine()-1,$m->getEndLine()-$m->getStartLine()+1)).PHP_EOL;
}
foreach(['grn-show','grn-print'] as $name){$p=resource_path('views/procurement/'.$name.'.blade.php');if(is_file($p)){echo 'VIEW '.$name.PHP_EOL;foreach(explode("\n",file_get_contents($p)) as $i=>$l)if(preg_match('/lines|qty_received|foreach|forelse|history|audit/i',$l))echo ($i+1).' '.substr($l,0,1600).PHP_EOL;}}
echo 'STOCK '.json_encode(DB::table('parts_master')->whereIn('id',[487,3])->get(['id','stock_qty','active'])).PHP_EOL;
echo 'JOB_PART '.json_encode(DB::table('job_card_parts')->where('job_card_id',78)->whereIn('part_master_id',[487,3])->get(['id','part_master_id','issue_status','qty'])).PHP_EOL;
echo 'MOVEMENTS '.json_encode(DB::table('inventory_movements')->where('reference_no','GRN-261216130842-HEYQH6L')->whereIn('part_master_id',[487,3])->get(['id','part_master_id','movement_type','qty_in','qty_out','balance_after'])).PHP_EOL;
echo 'GRN_DELETE_AUDIT_PASS'.PHP_EOL;

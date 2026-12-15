<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(['resources/views/payments/create.blade.php','app/Http/Controllers/Web/AdminExpensePaymentPageController.php','app/Services/MultiPurchasePaymentService.php','app/Services/ExpensePaymentService.php'] as $p){
 $s=file_get_contents(base_path($p));echo 'SOURCE '.$p.PHP_EOL;
 if(str_contains($p,'ExpensePaymentService')){foreach(explode("\n",$s) as $i=>$l)if(preg_match('/function |outstanding|vendor_id|source_type/',$l))echo ($i+1).' '.substr($l,0,900).PHP_EOL;}
 elseif(str_contains($p,'Controller')){foreach(['createPayment','storePayment'] as $m){$a=strpos($s,'function '.$m.'(');if($a!==false){$b=preg_match('/\n    (?:public|private|protected) function /',substr($s,$a),$mm,PREG_OFFSET_CAPTURE)?$a+$mm[0][1]:strlen($s);echo substr($s,$a,$b-$a).PHP_EOL;}}}
 else echo $s.PHP_EOL;
}
foreach(app('router')->getRoutes() as $r)if(preg_match('/erp\/.*(?:payment|outstanding)/',$r->uri()))echo 'ROUTE '.json_encode([$r->uri(),$r->getName(),$r->getActionName()]).PHP_EOL;
foreach(['workshop_vendors','workshop_payment_vouchers','workshop_expense_vouchers','workshop_purchases','workshop_purchase_batches'] as $t)echo 'SCHEMA '.$t.' '.json_encode(DB::select('SELECT COLUMN_NAME AS c,COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t])).PHP_EOL;
$v=DB::table('workshop_vendors')->where('vendor_code','VEND-000006')->first(['id','vendor_code','active']);echo 'TARGET_VENDOR '.json_encode($v).PHP_EOL;
if($v){foreach(['workshop_expense_vouchers','workshop_purchases','workshop_purchase_batches','workshop_payment_vouchers'] as $t){if(\Illuminate\Support\Facades\Schema::hasColumn($t,'vendor_id')){ $rows=DB::table($t)->where('vendor_id',$v->id)->get();echo 'TARGET_ROWS '.$t.' '.json_encode($rows->map(fn($x)=>array_intersect_key((array)$x,array_flip(['id','voucher_no','purchase_no','batch_no','purchase_batch_no','purchase_type','purchase_date','expense_date','payment_date','amount','total_amount','grand_total','record_status','status','source_type','source_id','paid_amount','payment_status'])))).PHP_EOL;}}}
echo "PAYMENT_REFERENCE_AUDIT_COMPLETE_NO_WRITES\n";

<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
set_exception_handler(static function(\Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$j=DB::table('job_cards')->where('job_no','JC-20261123-00067')->first();
if(!$j)throw new RuntimeException('JC missing');
echo 'JC '.json_encode(array_intersect_key((array)$j,array_flip(['id','status','invoice_id','customer_id']))).PHP_EOL;
foreach(DB::table('invoices')->where('customer_id',$j->customer_id)->get() as $i)echo 'INVOICE '.json_encode(array_intersect_key((array)$i,array_flip(['id','invoice_no','job_card_id','status','grand_total','paid_amount','balance_due']))).PHP_EOL;
foreach(DB::table('customer_payments')->where('customer_id',$j->customer_id)->get() as $p)echo 'RECEIPT '.json_encode(array_intersect_key((array)$p,array_flip(['id','receipt_no','invoice_id','job_card_id','reference_kind','reference_type','total_amount','allocated_amount','payment_status','reversed_at']))).PHP_EOL;
foreach(DB::table('customer_advance_transfers')->where('customer_id',$j->customer_id)->get() as $a)echo 'ADVANCE '.json_encode(array_intersect_key((array)$a,array_flip(['id','receipt_id','job_card_id','original_invoice_id','amount','remaining_amount','status']))).PHP_EOL;
foreach(DB::table('customer_ledger')->where('customer_id',$j->customer_id)->get() as $l)echo 'LEDGER '.json_encode(array_intersect_key((array)$l,array_flip(['id','payment_id','invoice_id','reference_type','reference_id','reference_no','debit','credit']))).PHP_EOL;
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $f){
 if(!$f->isFile()||!str_ends_with($f->getFilename(),'.blade.php'))continue;
 $s=file_get_contents($f->getPathname());if(!str_contains($s,'Customer Account Statement'))continue;
 echo 'VIEW '.str_replace(base_path().'/','',$f->getPathname()).PHP_EOL;
 $lines=explode("\n",$s);foreach($lines as $n=>$l)if(str_contains($l,'Customer Account Statement'))echo implode("\n",array_slice($lines,max(0,$n-12),55)).PHP_EOL;
}
echo 'AUDIT_COMPLETE_NO_WRITES'.PHP_EOL;

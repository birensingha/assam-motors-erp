<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$inv=DB::table('invoices')->where('invoice_no','INV-2026-00038')->first();
if(!$inv)throw new RuntimeException('Invoice missing');
echo 'TARGET_INVOICE '.json_encode(array_intersect_key((array)$inv,array_flip(['id','job_card_id','status','grand_total','paid_amount','paid_total','balance_due','balance_total','subtotal','gst_total','invoice_date']))).PHP_EOL;
$allocs=DB::table('customer_payment_allocations')->where('invoice_id',$inv->id)->get();
echo 'TARGET_ALLOCATIONS '.json_encode($allocs->map(fn($r)=>array_intersect_key((array)$r,array_flip(['id','invoice_id','payment_id','amount','status','reversed_at'])))).PHP_EOL;
$receipts=DB::table('customer_payments')->where(function($q)use($inv,$allocs){$q->where('invoice_id',$inv->id)->orWhereIn('id',$allocs->pluck('payment_id')->all());})->get();
echo 'TARGET_RECEIPTS '.json_encode($receipts->map(fn($r)=>array_intersect_key((array)$r,array_flip(['id','invoice_id','receipt_no','reference_kind','total_amount','allocated_amount','payment_status','reversed_at'])))).PHP_EOL;
foreach($receipts as $r){
 echo 'RECEIPT_OTHER_ALLOCATIONS '.json_encode(DB::table('customer_payment_allocations')->where('payment_id',$r->id)->get(['id','invoice_id','payment_id','amount','status','reversed_at'])).PHP_EOL;
 echo 'RECEIPT_LEDGER '.json_encode(DB::table('customer_ledger')->where('payment_id',$r->id)->get(['id','invoice_id','payment_id','entry_type','reference_type','reference_id','debit','credit'])).PHP_EOL;
}
echo 'INVOICE_LEDGER '.json_encode(DB::table('customer_ledger')->where('invoice_id',$inv->id)->get(['id','invoice_id','payment_id','entry_type','reference_type','reference_id','debit','credit'])).PHP_EOL;
echo 'ADVANCE_EXISTING='.DB::table('customer_advance_transfers')->where('original_invoice_id',$inv->id)->orWhereIn('receipt_id',$receipts->pluck('id'))->count().PHP_EOL;
foreach(['customer_advance_transfers','customer_advance_applications','customer_payment_allocations','customer_payments','customer_ledger'] as $t){
 echo 'SCHEMA '.$t.' '.json_encode(DB::select("SELECT COLUMN_NAME AS c,DATA_TYPE AS d,IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION",[$t])).PHP_EOL;
 echo 'INDEX '.$t.' '.json_encode(DB::select("SELECT INDEX_NAME AS i,NON_UNIQUE AS n,COLUMN_NAME AS c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX",[$t])).PHP_EOL;
}
try{$tax=\App\Services\JobCardTaxTotals::forJob($inv->job_card_id);echo 'JC_TAX '.json_encode($tax).PHP_EOL;}catch(\Throwable $e){echo 'JC_TAX_ERROR '.$e->getMessage().PHP_EOL;}
echo "TARGET_ALLOCATION_AUDIT_COMPLETE_NO_WRITES\n";

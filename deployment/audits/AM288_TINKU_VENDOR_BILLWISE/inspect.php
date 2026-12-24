<?php
declare(strict_types=1);
/**
 * Read-only TINKU YADAV (PARTS) bill-wise settlement audit.
 * No UPDATE/INSERT/DELETE/transaction; no customer/employee personal details.
 * php inspect.php /absolute/path/to/assam-erp-staging
 */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){
  fwrite(STDERR,"AM288_STOP_NOT_STAGING_ERP\n");exit(2);
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$ref='PB-261224203505-160';
$invoice='TY/20122026/001';
$voucherNos=['PAY-20261220-000134','PAY-20261224-000148'];
$tables=['workshop_purchases','workshop_purchase_batches','workshop_payment_vouchers','workshop_payment_allocations','workshop_vendor_payments','workshop_vendors'];
foreach($tables as $name){
 if(!Schema::hasTable($name)){echo "AM288_TABLE_MISSING ".$name."\n";continue;}
 echo "AM288_COLUMNS ".$name." ".json_encode(Schema::getColumnListing($name),JSON_THROW_ON_ERROR)."\n";
}
function decimalCents($v): int {
  $s=trim((string)($v??'0'));$neg=str_starts_with($s,'-');
  if($neg)$s=substr($s,1);
  if(!preg_match('/^\d+(?:\.\d{1,2})?$/D',$s))throw new RuntimeException("INVALID_AMOUNT_FORMAT");
  [$whole,$frac]=array_pad(explode('.',$s,2),2,'');
  $value=(int)$whole*100+(int)str_pad($frac,2,'0');
  return $neg?-$value:$value;
}
function selected($obj,$cols): array {
 $r=(array)$obj;return array_intersect_key($r,array_flip($cols));
}
$bill=null;$billTotal=null;$purchaseVendor=null;
if(Schema::hasTable('workshop_purchase_batches')){
 $bill=DB::table('workshop_purchase_batches')->where('batch_no',$ref)->first();
 if($bill){
  echo "AM288_PURCHASE_BATCH ".json_encode(selected($bill,['id','batch_no','purchase_type','record_status','grand_total','round_off','created_at','updated_at']),JSON_THROW_ON_ERROR)."\n";
  if(property_exists($bill,'grand_total'))$billTotal=decimalCents($bill->grand_total);
 }
 else echo "AM288_PURCHASE_BATCH_NOT_FOUND\n";
}
if(Schema::hasTable('workshop_purchases')){
 $p=DB::table('workshop_purchases')->where(function($q)use($ref){
     $q->where('purchase_batch_no',$ref)->orWhere('purchase_no',$ref);
 })->get();
 $active=$p->filter(fn($x)=>($x->record_status??'ACTIVE')!=='DELETED');
 $vendors=$active->pluck('vendor_id')->unique()->values()->all();
 if(count($vendors)===1)$purchaseVendor=(int)$vendors[0];
 echo "AM288_PURCHASE_ROWS ".json_encode(['total_rows'=>$p->count(),'active_rows'=>$active->count(),'vendor_ids'=>$vendors,
     'sum_line_amount_cents'=>$active->sum(fn($x)=>decimalCents($x->total_amount??0))],JSON_THROW_ON_ERROR)."\n";
 if(!$bill && $active->count())$billTotal=$active->sum(fn($x)=>decimalCents($x->total_amount??0));
}
if($purchaseVendor && Schema::hasTable('workshop_vendors')){
 $v=DB::table('workshop_vendors')->where('id',$purchaseVendor)->first();
 echo "AM288_VENDOR ".json_encode($v?selected($v,['id','vendor_name','name','vendor_code']):['missing'=>true],JSON_THROW_ON_ERROR)."\n";
}
if(Schema::hasTable('workshop_payment_vouchers')){
 $all=DB::table('workshop_payment_vouchers')->whereIn('voucher_no',$voucherNos)->get();
 echo "AM288_SELECTED_PAYMENT_VOUCHERS ".json_encode($all->map(fn($r)=>selected($r,[
  'id','voucher_no','vendor_id','payee_name','source_type','source_reference','amount','payment_date','record_status','reversed_at','created_at'
 ]))->all(),JSON_THROW_ON_ERROR)."\n";
 if($all->count()!==2)echo "AM288_PAYMENT_VOUCHERS_NOT_BOTH_FOUND\n";
 if(Schema::hasTable('workshop_payment_allocations')){
  $ids=$all->pluck('id')->all();
  $rows=DB::table('workshop_payment_allocations')->whereIn('payment_voucher_id',$ids)->get();
  echo "AM288_ALLOCATIONS_FOR_VOUCHERS ".json_encode($rows->map(fn($r)=>selected($r,[
    'id','payment_voucher_id','purchase_ref','amount','created_at'
  ]))->all(),JSON_THROW_ON_ERROR)."\n";
  $linked=DB::table('workshop_payment_allocations as a')
    ->join('workshop_payment_vouchers as v','v.id','=','a.payment_voucher_id')
    ->where('a.purchase_ref',$ref)
    ->get(['a.payment_voucher_id','a.purchase_ref','a.amount','v.voucher_no','v.vendor_id','v.record_status','v.source_type']);
  $active=$linked->filter(fn($r)=>($r->record_status??'')==='ACTIVE');
  $allocated=$active->sum(fn($r)=>decimalCents($r->amount));
  echo "AM288_ACTIVE_BILL_ALLOCATIONS ".json_encode($linked->map(fn($r)=>selected($r,[
    'payment_voucher_id','purchase_ref','amount','voucher_no','vendor_id','record_status','source_type'
  ]))->all(),JSON_THROW_ON_ERROR)."\n";
  echo "AM288_BILL_ALLOCATED_CENTS ".$allocated."\n";
  if($billTotal!==null){
    $outstanding=$billTotal-$allocated;
    echo "AM288_BILL_TOTAL_CENTS ".$billTotal."\n";
    echo "AM288_BILL_AFTER_MULTIALLOC_OUTSTANDING_CENTS ".$outstanding."\n";
    echo "AM288_BILL_AFTER_MULTIALLOC_STATUS ".($outstanding===0?'SQUARE_OFF_BY_MULTI_ALLOC':($outstanding>0?'NOT_YET_SQUARE_OFF':'OVERALLOCATED_OR_OTHER_SOURCE'))."\n";
  }
 }
 // Direct single-bill payments have source_reference equal to the source bill.
 $direct=DB::table('workshop_payment_vouchers')->where('source_type','PURCHASE_INVOICE')
    ->where('source_reference',$ref)->get(['id','voucher_no','amount','vendor_id','record_status']);
 $single=$direct->filter(fn($r)=>($r->record_status??'')==='ACTIVE')
    ->sum(fn($r)=>decimalCents($r->amount));
 echo "AM288_DIRECT_BILL_VOUCHERS ".json_encode($direct->all(),JSON_THROW_ON_ERROR)."\n";
 echo "AM288_DIRECT_BILL_PAYMENT_CENTS ".$single."\n";
 if(isset($allocated) && $billTotal!==null){
   $outstanding=$billTotal-$allocated-$single;
   echo "AM288_ALL_KNOWN_ALLOCATED_CENTS ".($allocated+$single)."\n";
   echo "AM288_ALL_KNOWN_BILL_OUTSTANDING_CENTS ".$outstanding."\n";
   echo "AM288_FINAL_BILL_WISE_RESULT ".($outstanding===0?'SQUARE_OFF':($outstanding>0?'OPEN':'OVERPAY_OR_OTHER_ADJUSTMENT'))."\n";
 }
}
if(Schema::hasTable('workshop_vendor_payments')){
 $cols=Schema::getColumnListing('workshop_vendor_payments');
 $query=DB::table('workshop_vendor_payments');
 if(in_array('vendor_id',$cols) && $purchaseVendor)$query->where('vendor_id',$purchaseVendor);
 else $query->whereRaw('1=0');
 $old=$query->limit(30)->get();
 echo "AM288_LEGACY_VENDOR_PAYMENTS_COUNT ".$old->count()."\n";
}

// Investigate the earlier ₹500 allocation's original bill before any reallocation.
$previousRef='PB-261220003109-411';
if(Schema::hasTable('workshop_purchase_batches')){
 $priorBatch=DB::table('workshop_purchase_batches')->where('batch_no',$previousRef)->first();
 echo "AM288_PRIOR_500_PURCHASE_BATCH ".json_encode(
  $priorBatch?selected($priorBatch,['id','batch_no','vendor_id','supplier_invoice','purchase_date','grand_total','record_status','created_at']):['found'=>false],
  JSON_THROW_ON_ERROR)."\n";
}
if(Schema::hasTable('workshop_purchases')){
 $rows=DB::table('workshop_purchases')->where(function($q)use($previousRef){
   $q->where('purchase_batch_no',$previousRef)->orWhere('purchase_no',$previousRef);
 })->get();
 echo "AM288_PRIOR_500_PURCHASE_LINES ".json_encode($rows->map(fn($r)=>selected($r,[
  'id','purchase_no','purchase_batch_no','vendor_id','supplier_invoice','total_amount','record_status','job_card_id'
 ]))->all(),JSON_THROW_ON_ERROR)."\n";
}
if(Schema::hasTable('workshop_payment_allocations')&&Schema::hasTable('workshop_payment_vouchers')){
 $rows=DB::table('workshop_payment_allocations as a')
  ->join('workshop_payment_vouchers as v','v.id','=','a.payment_voucher_id')
  ->where('a.purchase_ref',$previousRef)
  ->get(['a.purchase_ref','a.amount','v.voucher_no','v.vendor_id','v.record_status']);
 echo "AM288_PRIOR_500_BILL_ALLOCATIONS ".json_encode($rows->all(),JSON_THROW_ON_ERROR)."\n";
}
echo "AM288_PRIOR_500_BILL_READONLY_REVIEW_COMPLETE\n";
echo "AM288_READ_ONLY_VENDOR_BILLWISE_AUDIT_COMPLETE\n";

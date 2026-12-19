<?php
declare(strict_types=1);
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Services\PurchaseService;
use App\Services\ExpensePaymentService;
use App\Services\VendorDocumentDebitService;
use App\Services\VendorDebitSettlementService;

require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function ensure($v,string $msg): void {if(!$v)throw new RuntimeException($msg);}
function cents($n): int {return (int)round((float)$n*100);}
function leftFor(int $vendor,int $source): int {
    foreach(app(VendorDebitSettlementService::class)->sources($vendor) as $r)
        if((int)$r['voucher_id']===$source)return cents($r['available']);
    return 0;
}
function rejects(callable $f,string $name): void {
    try{ $f(); }catch(ValidationException $e){echo $name."=PASS\n";return;}
    throw new RuntimeException($name.' did not reject invalid operation');
}
$vendor=(int)DB::table('workshop_vendors')->where('active',1)->orderBy('id')->value('id');
$part=(int)DB::table('parts_master')
    ->where(function($q){$q->whereNull('active')->orWhereRaw("LOWER(TRIM(COALESCE(active,''))) NOT IN ('no','inactive','0')");})
    ->orderBy('id')->value('id');
$categories=app(ExpensePaymentService::class)->expenseCategories();
$category=in_array('OTHER',$categories,true)?'OTHER':(array_values(array_diff($categories,['LUBRICASH_COUPON','SALARY_WAGES']))[0]??'');
ensure($vendor>0&&$part>0&&$category!=='','No suitable synthetic test fixture');
$stockBefore=DB::table('parts_master')->where('id',$part)->value('stock_qty');
$sourceKey=(string)Str::uuid();$date=now('Asia/Kolkata')->toDateString();$actor='AM_REFERENCE_ROLLBACK_TEST';
$expenseService=app(ExpensePaymentService::class);$reference=app(VendorDocumentDebitService::class);
$sourceId=0;
DB::beginTransaction();
try {
    // Synthetic source only, rolled back; never change PAY-20261218-000125.
    $source=$expenseService->savePayment([
        'source_type'=>'NEW_REFERENCE','source_reference'=>'TEST-'.$sourceKey,
        'vendor_id'=>$vendor,'amount'=>1000,'payment_date'=>$date,'payment_mode'=>'Cash',
        'notes'=>'SYNTHETIC - MUST ROLLBACK','request_key'=>$sourceKey,
    ],$actor);
    $sourceId=(int)$source->id;
    ensure(leftFor($vendor,$sourceId)===100000,'Original reference availability wrong');
    $bill=app(PurchaseService::class)->savePartBatch([
        'vendor_id'=>$vendor,'purchase_date'=>$date,'notes'=>'SYNTHETIC ROLLBACK TEST',
        'lines'=>[['part_master_id'=>$part,'allocation_type'=>'STOCK','qty'=>5,'unit_cost'=>100,'gst_percent'=>0,'discount_percent'=>0]],
    ],$actor);
    $batch=(string)$bill['batch_no'];$purchaseId=(int)($bill['items'][0]['id']??0);
    ensure($purchaseId>0,'Purchase batch missing id');
    $match=['source_id'=>$sourceId,'amount'=>500,'key'=>(string)Str::uuid()];
    $p=$reference->purchase($batch,$vendor,$match,$actor);
    ensure(cents($p->amount)===0 && leftFor($vendor,$sourceId)===50000,'Purchase reference did not reduce by exactly 500');
    ensure(cents(DB::table('workshop_payment_allocations')->where('payment_voucher_id',$p->id)->sum('amount'))===50000,'Purchase allocation not present');
    echo "PURCHASE_500_ADJUSTED_NO_NEW_CASH=PASS\n";
    rejects(fn()=>$reference->purchase($batch,$vendor,$match,$actor),'DUPLICATE_REQUEST_REJECTED');
    rejects(fn()=>$reference->protectParts($purchaseId),'MATCHED_PURCHASE_EDIT_DELETE_GUARD');
    $expense=$expenseService->saveExpense([
        'expense_date'=>$date,'expense_category'=>$category,'expense_against'=>'REFERENCE','expense_reference'=>'SYNTHETIC_ROLLBACK',
        'vendor_id'=>$vendor,'description'=>'SYNTHETIC ROLLBACK TEST','taxable_amount'=>500,'gst_percent'=>0,'pay_now'=>false,
    ],$actor);
    rejects(fn()=>$reference->expense((int)$expense->id,['source_id'=>$sourceId,'amount'=>501,'key'=>(string)Str::uuid()],$actor),'OVER_ALLOCATION_REJECTED');
    $e=$reference->expense((int)$expense->id,['source_id'=>$sourceId,'amount'=>500,'key'=>(string)Str::uuid()],$actor);
    ensure(cents($e->amount)===0 && leftFor($vendor,$sourceId)===0,'Expense reference did not close original payment');
    $expense=$expense->fresh();
    ensure(cents($expense->paid_amount)===50000 && $expense->payment_status==='PAID','Expense not fully paid');
    ensure(cents(DB::table('workshop_payment_allocations')->where('payment_voucher_id',$e->id)->sum('amount'))===50000,'Expense allocation not present');
    $history=$expenseService->showExpense((int)$expense->id);
    ensure(count(array_filter($history['payments'],fn($x)=>(int)$x['id']===(int)$e->id))===1,'Duplicate expense history entry');
    echo "EXPENSE_500_ADJUSTED_NO_NEW_CASH=PASS\n";
    $sum=DB::table('workshop_payment_vouchers')->whereIn('id',[$sourceId,$p->id,$e->id])->where('record_status','ACTIVE')->sum('amount');
    ensure(cents($sum)===100000,'Duplicate cash payment detected');
    echo "SAME_REFERENCE_FULLY_SQUARED=PASS\n";
    rejects(fn()=>$expenseService->voidPayment($sourceId,'Synthetic source still used',$actor),'ORIGINAL_PAYMENT_VOID_GUARD');
    rejects(fn()=>$expenseService->voidExpense((int)$expense->id,'Synthetic expense still settled',$actor),'MATCHED_EXPENSE_VOID_GUARD');
    $expenseService->voidPayment((int)$e->id,'Synthetic adjustment reversal',$actor);
    ensure(leftFor($vendor,$sourceId)===50000 && $expense->fresh()->payment_status==='UNPAID','Expense void did not restore source/status');
    $expenseService->voidPayment((int)$p->id,'Synthetic adjustment reversal',$actor);
    ensure(leftFor($vendor,$sourceId)===100000,'Purchase void did not restore source');
    $reference->protectParts($purchaseId);
    echo "VOID_RESTORES_REFERENCE_AND_EXPENSE_STATUS=PASS\n";
} finally {
    while(DB::transactionLevel()>0) DB::rollBack();
}
ensure(!DB::table('workshop_payment_vouchers')->where('request_key',$sourceKey)->exists(),'Synthetic source survived rollback');
ensure((float)DB::table('parts_master')->where('id',$part)->value('stock_qty')===(float)$stockBefore,'Stock did not roll back');
echo "SYNTHETIC_DATA_ROLLED_BACK=PASS\n";

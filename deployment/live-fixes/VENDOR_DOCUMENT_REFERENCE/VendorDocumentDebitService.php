<?php
namespace App\Services;

use App\Models\WorkshopExpense;
use App\Models\WorkshopPaymentVoucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Existing AM238 vendor debit, allocated to documents without any new cash. */
final class VendorDocumentDebitService
{
    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['am_match_source'=>$message]);
    }

    public function sources(): array
    {
        return Schema::hasTable('workshop_vendor_debit_uses')
            ? app(VendorDebitSettlementService::class)->sources() : [];
    }

    public function request(Request $request): ?array
    {
        $data=$request->validate([
            'am_match_source'=>['nullable','integer','min:1'],
            'am_match_amount'=>['nullable','numeric','gt:0','max:99999999.99','regex:/^\d+(?:\.\d{1,2})?$/D'],
            'am_match_key'=>['nullable','uuid'],
        ]);
        if(empty($data['am_match_source'])){
            if(!empty($data['am_match_amount']))$this->reject('Select an existing payment reference.');
            return null;
        }
        if(empty($data['am_match_amount']) || empty($data['am_match_key']))
            $this->reject('Enter the adjustment amount and reload the form if required.');
        return ['source_id'=>(int)$data['am_match_source'],'amount'=>(float)$data['am_match_amount'],'key'=>(string)$data['am_match_key']];
    }

    private function check(array $match): array
    {
        $debit=app(VendorDebitSettlementService::class);
        $debits=$debit->parseAllocations([['voucher_id'=>$match['source_id'],'amount'=>$match['amount']]]);
        if(!\Illuminate\Support\Str::isUuid($match['key']))$this->reject('Reload form: invalid reference request identity.');
        return $debits;
    }

    private function unused(array $match): void
    {
        if(DB::table('workshop_payment_allocations')->where('request_key',$match['key'])->exists()
            || DB::table('workshop_payment_vouchers')->where('request_key',$match['key'])->exists())
            $this->reject('This reference adjustment was already saved. Check the document register before submitting again.');
    }

    public function purchase(string $batch, int $vendorId, array $match, string $actor): WorkshopPaymentVoucher
    {
        if(DB::transactionLevel()<1)$this->reject('Purchase reference requires an atomic document transaction.');
        $this->check($match);$this->unused($match);
        $rows=DB::table('workshop_purchases')->whereRaw("COALESCE(NULLIF(purchase_batch_no,''),purchase_no)=?",[$batch])
            ->where('purchase_type','PART')->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")->lockForUpdate()->get();
        if($rows->isEmpty() || $rows->contains(fn($r)=>(int)$r->vendor_id!==$vendorId))
            $this->reject('Purchase bill vendor mismatch.');
        $voucher=app(MultiPurchasePaymentService::class)->save([
            'source_type'=>'PURCHASE_INVOICE','amount'=>0,'payment_mode'=>'Cash',
            'payment_date'=>now('Asia/Kolkata')->toDateString(),'request_key'=>$match['key'],
            'allocations'=>[['ref'=>$batch,'amount'=>$match['amount']]],
            'vendor_debits'=>[['voucher_id'=>$match['source_id'],'amount'=>$match['amount']]],
            'notes'=>'Against existing vendor payment; reference adjustment only. No new cash/bank payment.',
        ],$actor);
        // Existing multi-bill service permits idempotent return. Never accept
        // a repeat request if its allocation belongs to another document.
        if(!DB::table('workshop_payment_allocations')->where('payment_voucher_id',$voucher->id)
            ->where('purchase_ref',$batch)->where('request_key',$match['key'])->exists())
            $this->reject('Duplicate adjustment request; purchase was not saved.');
        return $voucher;
    }

    public function expense(int $expenseId,array $match,string $actor): WorkshopPaymentVoucher
    {
        if(DB::transactionLevel()<1)$this->reject('Expense reference requires an atomic document transaction.');
        $debits=$this->check($match);$this->unused($match);
        $expense=WorkshopExpense::query()->where('record_status','ACTIVE')->lockForUpdate()->find($expenseId);
        if(!$expense || (int)$expense->vendor_id<=0 || (int)($expense->staff_id??0)>0)
            $this->reject('Select the same Vendor Master as the original payment; Staff expenses cannot use vendor debit.');
        $vendorId=(int)$expense->vendor_id;
        $vendor=DB::table('workshop_vendors')->where('id',$vendorId)->where('active',1)->lockForUpdate()->first();
        if(!$vendor)$this->reject('Selected vendor is inactive or missing.');
        $ref='EXPENSE_VOUCHER::'.$expenseId;
        $paid=(float)DB::table('workshop_payment_vouchers')->where('record_status','ACTIVE')
            ->where('source_type','EXPENSE_VOUCHER')->where('source_id',$expenseId)->sum('amount')
            +(float)DB::table('workshop_payment_allocations as a')
                ->join('workshop_payment_vouchers as p','p.id','=','a.payment_voucher_id')
                ->where('p.record_status','ACTIVE')->where('a.purchase_ref',$ref)->sum('a.amount');
        $cents=(int)round(((float)$expense->total_amount-$paid)*100);
        if($cents<array_sum($debits))$this->reject('Adjustment exceeds the expense outstanding.');
        $debit=app(VendorDebitSettlementService::class);
        $debit->lockAndValidate($vendorId,$debits);
        $this->unused($match);
        $voucher=WorkshopPaymentVoucher::query()->create([
            'payment_date'=>now('Asia/Kolkata')->toDateString(),
            'source_type'=>'EXPENSE_VOUCHER','source_id'=>$expenseId,'source_reference'=>'VENDOR_DEBIT_EXPENSE',
            'job_card_id'=>$expense->job_card_id,'payee_type'=>'VENDOR','vendor_id'=>$vendorId,
            'payee_name'=>mb_substr((string)$vendor->vendor_name,0,180),'amount'=>0,'payment_mode'=>'Cash',
            'notes'=>'Against existing vendor payment; reference adjustment only. No new cash/bank payment.',
            'record_status'=>'ACTIVE','created_by'=>$actor,'request_key'=>$match['key'],
        ]);
        $voucher->voucher_no='PAY-'.now('Asia/Kolkata')->format('Ymd').'-'.str_pad((string)$voucher->id,6,'0',STR_PAD_LEFT);
        $voucher->save();
        DB::table('workshop_payment_allocations')->insert([
            'payment_voucher_id'=>$voucher->id,'purchase_ref'=>$ref,'amount'=>array_sum($debits)/100,
            'request_key'=>$match['key'],'created_at'=>now(),'updated_at'=>now(),
        ]);
        $debit->recordUses($vendorId,(int)$voucher->id,$match['key'],$debits);
        app(ExpensePaymentService::class)->refreshExpensePaymentStatus($expenseId);
        return $voucher;
    }

    // Do not invalidate accounting matches by silently changing/deleting a bill.
    // The linked zero-cash adjustment can first be voided through existing audit controls.
    public function protectParts(int $purchaseId): void
    {
        $p=DB::table('workshop_purchases')->where('id',$purchaseId)->lockForUpdate()->first();
        if(!$p || $p->purchase_type!=='PART')return;
        $ref=$p->purchase_batch_no ?: $p->purchase_no;
        DB::table('workshop_purchases')->whereRaw("COALESCE(NULLIF(purchase_batch_no,''),purchase_no)=?",[$ref])
            ->where('purchase_type','PART')->orderBy('id')->lockForUpdate()->get();
        $active=DB::table('workshop_payment_allocations as a')
            ->join('workshop_payment_vouchers as v','v.id','=','a.payment_voucher_id')
            ->join('workshop_vendor_debit_uses as u','u.settlement_payment_voucher_id','=','v.id')
            ->where('a.purchase_ref',$ref)->where('v.record_status','ACTIVE')
            ->where('v.amount',0)->value('v.voucher_no');
        if($active)$this->reject('Void linked reference adjustment '.$active.' before editing/deleting this Purchase Bill. Original payment balance will be restored.');
    }
}

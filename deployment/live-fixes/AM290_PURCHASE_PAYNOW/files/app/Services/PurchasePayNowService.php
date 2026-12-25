<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\WorkshopPaymentVoucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * AM290 — optional supplier payment inside Parts and OSL Purchase Entry.
 * Caller must wrap purchase creation, matching old credits and this method in
 * ONE DB::transaction. This class never accepts client-supplied bill refs or
 * vendor IDs for posting; both are derived from the freshly saved purchase.
 */
final class PurchasePayNowService
{
    private const MODES = ['Cash','UPI','Bank Transfer','Cheque','Card'];

    public function input(Request $request): array
    {
        if (!$request->boolean('pay_now')) return ['enabled' => false];
        $v = Validator::make($request->all(),[
            'pay_now' => ['required','in:1'],
            'pay_request_key' => ['required','uuid'],
            'pay_date' => ['required','date_format:Y-m-d'],
            'pay_amount' => ['required','regex:/^\d{1,8}(?:\.\d{1,2})?$/D','numeric','gt:0','max:10000000'],
            'pay_mode' => ['required','in:Cash,UPI,Bank Transfer,Cheque,Card'],
            'pay_reference' => ['required_unless:pay_mode,Cash','nullable','string','max:150'],
            'pay_account' => ['nullable','string','max:120'],
            'pay_note' => ['nullable','string','max:500']
        ])->validate();
        return [
            'enabled' => true,
            'request_key' => (string)$v['pay_request_key'],
            'payment_date' => (string)$v['pay_date'],
            'amount_cents' => $this->cents((string)$v['pay_amount']),
            'payment_mode' => (string)$v['pay_mode'],
            'reference_no' => trim((string)($v['pay_reference'] ?? '')),
            'account_name' => trim((string)($v['pay_account'] ?? '')),
            'notes' => trim((string)($v['pay_note'] ?? '')),
        ];
    }

    private function reject(string $message, string $key='pay_amount'): never
    {
        throw ValidationException::withMessages([$key=>$message]);
    }

    private function cents(string $decimal): int
    {
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$decimal))
            $this->reject('Amount must be a valid rupee value with at most two decimal places.');
        [$whole,$fraction] = array_pad(explode('.',$decimal,2),2,'');
        return (int)$whole*100+(int)str_pad($fraction,2,'0');
    }

    /**
     * Called BEFORE creating a purchase, while holding the outer transaction.
     * Returns a previously committed result after a lost HTTP response, so
     * a repeated Save click cannot create a duplicate purchase/stock receipt.
     */
    public function alreadySaved(array $pay, string $kind, int $vendorId): ?array
    {
        if (empty($pay['enabled'])) return null;
        $existing = DB::table('am290_purchase_paynow_requests')
            ->where('request_key',$pay['request_key'])->lockForUpdate()->first();
        if (!$existing) return null;
        if ((string)$existing->purchase_type !== $kind ||
            (int)$existing->vendor_id !== $vendorId ||
            (int)$existing->amount_cents !== (int)$pay['amount_cents']) {
            $this->reject('This payment request was used with different purchase details. Reload entry.', 'pay_request_key');
        }
        $voucher = WorkshopPaymentVoucher::query()->find($existing->payment_voucher_id);
        if (!$voucher || $voucher->record_status !== 'ACTIVE')
            $this->reject('This transaction was already processed but the voucher changed. Open Purchase Register.', 'pay_request_key');
        $batch=DB::table('workshop_purchase_batches')
            ->where('batch_no',$existing->purchase_batch_no)
            ->where('purchase_type',$kind)->first();
        if (!$batch || $batch->record_status !== 'ACTIVE')
            $this->reject('Existing purchase status changed. Open Purchase Register.', 'pay_request_key');
        return [
            'batch_no'=>(string)$existing->purchase_batch_no,
            'first_id'=>(int)$existing->first_purchase_id,
            'items'=>[['id'=>(int)$existing->first_purchase_id]],
            'item_count'=>(int)$batch->item_count,
            'grand_total'=>(float)$batch->grand_total,
            'pay_voucher'=>(string)$voucher->voucher_no,
            'pay_amount'=>(float)$voucher->amount,
            'already_saved'=>true
        ];
    }

    /**
     * Must run after the new PurchaseService batch save inside the SAME outer
     * DB transaction. All voucher and allocation writes are rolled back if any
     * step fails. Parts reuse the existing payment service; OSL batch payments
     * use a single voucher with audited per-line allocations.
     */
    public function post(array $purchase, array $pay, string $kind, int $vendorId, string $actor): array
    {
        if (empty($pay['enabled'])) return $purchase;
        if (DB::transactionLevel() < 1)
            $this->reject('Purchase payment must be saved in a single database transaction.', 'pay_now');
        if (!in_array($kind,['PART','OSL'],true))
            $this->reject('Unsupported purchase type.', 'pay_now');
        $batchNo = trim((string)($purchase['batch_no']??''));
        if ($batchNo === '') $this->reject('New purchase reference missing. Payment not posted.');
        $header=DB::table('workshop_purchase_batches')
            ->where('batch_no',$batchNo)
            ->where('purchase_type',$kind)
            ->where('record_status','ACTIVE')
            ->lockForUpdate()->first();
        if (!$header || (int)$header->vendor_id!==$vendorId)
            $this->reject('Saved purchase vendor does not match. Payment not posted.');
        if ((string)$pay['payment_date'] < substr((string)$header->purchase_date,0,10))
            $this->reject('Payment date before purchase date is an Advance. Please use Payment Voucher → Advance.','pay_date');

        $total=$this->cents(number_format((float)$header->grand_total,2,'.',''));
        $amount=(int)$pay['amount_cents'];
        if ($amount<1 || $amount>$total)
            $this->reject('Payment cannot exceed the newly saved Purchase Bill total ₹'.number_format($total/100,2).'.');

        $rows=DB::table('workshop_purchases')
            ->where('purchase_batch_no',$batchNo)
            ->where('purchase_type',$kind)
            ->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")
            ->orderBy('id')->lockForUpdate()->get(['id','job_card_id','vendor_id','total_amount']);
        if ($rows->isEmpty() ||
            $rows->contains(fn($r)=>(int)$r->vendor_id!==$vendorId))
            $this->reject('Purchase lines or vendor changed. Payment not posted.');

        $already=$this->alreadySaved($pay,$kind,$vendorId);
        if ($already) return $already;

        $vendor=DB::table('workshop_vendors')
            ->where('id',$vendorId)->lockForUpdate()->first(['id','vendor_name']);
        if (!$vendor) $this->reject('Vendor no longer exists.', 'pay_now');

        if ($kind==='PART') {
            // Reuse authoritative source/paid/void rules.
            $voucher=app(ExpensePaymentService::class)->savePayment([
                'source_type'=>'PURCHASE_INVOICE',
                'source_key'=>'PURCHASE_INVOICE::'.$batchNo,
                'amount'=>$amount/100,
                'payment_date'=>$pay['payment_date'],
                'payment_mode'=>$pay['payment_mode'],
                'reference_no'=>$pay['reference_no'] ?: null,
                'account_name'=>$pay['account_name'] ?: null,
                'notes'=>$pay['notes'] ?: 'Paid with Parts Purchase '.$batchNo,
                'request_key'=>$pay['request_key'],
            ],$actor);
        } else {
            $jobs=$rows->pluck('job_card_id')->filter()->unique()->values();
            $voucher=WorkshopPaymentVoucher::query()->create([
                'payment_date'=>$pay['payment_date'],
                'source_type'=>'OSL_JOB',
                'source_id'=>null,
                'source_reference'=>$batchNo,
                'job_card_id'=>$jobs->count()===1?(int)$jobs->first():null,
                'payee_type'=>'VENDOR',
                'vendor_id'=>$vendorId,
                'payee_name'=>mb_substr((string)$vendor->vendor_name,0,180),
                'amount'=>$amount/100,
                'payment_mode'=>$pay['payment_mode'],
                'account_name'=>$pay['account_name'] ?: null,
                'reference_no'=>$pay['reference_no'] ?: null,
                'notes'=>$pay['notes'] ?: 'Paid with OSL Purchase '.$batchNo,
                'request_key'=>$pay['request_key'],
                'record_status'=>'ACTIVE',
                'created_by'=>$actor,
            ]);
            $voucher->voucher_no='PAY-'.now('Asia/Kolkata')->format('Ymd').'-'.str_pad((string)$voucher->id,6,'0',STR_PAD_LEFT);
            $voucher->save();

            $remaining=$amount;
            foreach ($rows as $i=>$row) {
                if($remaining<=0)break;
                $lineAmount=$this->cents(number_format((float)$row->total_amount,2,'.',''));
                $share=min($lineAmount,$remaining);
                if($i===$rows->count()-1 && $remaining-$share<=50) $share=$remaining; // permitted invoice rounding, max ₹0.50
                if($share<=0)continue;
                DB::table('workshop_payment_allocations')->insert([
                    'payment_voucher_id'=>$voucher->id,
                    'purchase_ref'=>'OSL_JOB::'.$row->id,
                    'amount'=>number_format($share/100,2,'.',''),
                    'request_key'=>$pay['request_key'],
                    'created_at'=>now(), 'updated_at'=>now()
                ]);
                $remaining-=$share;
            }
            if($remaining!==0) $this->reject('OSL line allocation mismatch. Purchase/payment rolled back.');
            $assigned=DB::table('workshop_payment_allocations')
                ->where('payment_voucher_id',$voucher->id)->sum('amount');
            if($this->cents(number_format((float)$assigned,2,'.',''))!==$amount)
                $this->reject('OSL payment allocation total does not reconcile.');
        }

        $firstId=(int)($purchase['first_id']??($purchase['items'][0]['id']??0));
        if($firstId<=0) $this->reject('Purchase line reference missing; no payment saved.');
        DB::table('am290_purchase_paynow_requests')->insert([
            'request_key'=>$pay['request_key'],
            'purchase_type'=>$kind,
            'purchase_batch_no'=>$batchNo,
            'first_purchase_id'=>$firstId,
            'vendor_id'=>$vendorId,
            'payment_voucher_id'=>$voucher->id,
            'amount_cents'=>$amount,
            'created_by'=>$actor,
            'created_at'=>now()
        ]);

        $purchase['pay_voucher']=(string)$voucher->voucher_no;
        $purchase['pay_amount']=$amount/100;
        return $purchase;
    }
}

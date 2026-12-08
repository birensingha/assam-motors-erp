<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * AM_PAID_MULTI_RETURN_JC_V2: one full Credit Note, one advance per original
 * wholly allocated receipt, atomic release and reapplication.
 * Split/partially allocated, reversed, previously transferred or mismatched
 * receipts remain Finance-review cases. No original cash receipt is voided.
 */
final class PaidInvoiceAdvanceService
{
    private static function fail(string $text): never
    {
        throw ValidationException::withMessages(['finance'=>$text]);
    }
    private static function money(mixed $v): int
    {
        return (int)round((float)$v*100);
    }
    private static function ledger(int $customerId,?int $invoiceId,int $jobId,?int $vehicleId,
        ?int $receiptId,string $type,string $referenceNo,?int $referenceId,int $debit,int $credit,
        string $reason,string $customerName,?string $email,string $date): int
    {
        return (int)DB::table('customer_ledger')->insertGetId([
            'customer_id'=>$customerId,'invoice_id'=>$invoiceId,
            'job_card_id'=>$jobId,'vehicle_id'=>$vehicleId,
            'payment_id'=>$receiptId,'entry_type'=>$debit>0?'DEBIT':'CREDIT',
            'amount'=>($debit?:$credit)/100,'reference_type'=>$type,
            'reference_id'=>$referenceId,'reference_no'=>$referenceNo,
            'debit'=>$debit/100,'credit'=>$credit/100,
            'note'=>$reason,'narration'=>$reason,'customer_name'=>$customerName,
            'customer_email'=>$email,'entry_date'=>$date,'created_at'=>now('Asia/Kolkata'),
        ]);
    }

    public static function transfer(int $jobId,int $invoiceId,string $reason,string $creditDate,
        int $actorId,string $actorName,bool $checkOnly=false): array
    {
        $reason=trim($reason);
        if(mb_strlen($reason)<10)self::fail('Credit Note reason minimum 10 characters.');
        return DB::transaction(function()use($jobId,$invoiceId,$reason,$creditDate,$actorId,$actorName,$checkOnly){
            $job=DB::table('job_cards')->where('id',$jobId)->lockForUpdate()->first();
            $inv=DB::table('invoices')->where('id',$invoiceId)->lockForUpdate()->first();
            if(!$job||!$inv||(int)$inv->job_card_id!==$jobId ||
                (int)$job->invoice_id!==$invoiceId ||
                strtolower(trim((string)$job->status))!=='invoiced' ||
                !in_array(strtolower(trim((string)$inv->status)),['paid','part_paid'],true) ||
                (int)$job->customer_id!==(int)$inv->customer_id)
                self::fail('Invoice and Job Card must be linked and paid or part-paid.');
            $customerId=(int)$inv->customer_id;
            if(!$customerId || !DB::table('am_customer_master')->where('id',$customerId)->lockForUpdate()->first())
                self::fail('Customer Master missing; Finance review required.');
            $gross=self::money($inv->grand_total);$paid=self::money($inv->paid_amount);
            $status=strtolower(trim((string)$inv->status));
            if($gross<=0||$paid<=0||$paid>$gross||self::money($inv->paid_total)!==$paid||
                self::money($inv->balance_due)!==$gross-$paid||self::money($inv->balance_total)!==$gross-$paid||
                ($status==='paid' && $paid!==$gross)||($status==='part_paid' && $paid>=$gross))
                self::fail('Paid totals / outstanding do not reconcile.');
            if($creditDate!==now('Asia/Kolkata')->toDateString()||substr((string)$inv->invoice_date,0,10)>$creditDate)
                self::fail('Paid/part-paid correction must use today as the Credit Note date.');
            if(DB::table('invoice_credit_notes')->where('invoice_id',$invoiceId)->exists()||
                DB::table('customer_advance_transfers')->where('original_invoice_id',$invoiceId)->exists())
                self::fail('Invoice already credited or transferred; duplicate blocked.');
            $payments=DB::table('customer_payments')->where('invoice_id',$invoiceId)->orderBy('id')->lockForUpdate()->get();
            $allocs=DB::table('customer_payment_allocations')->where('invoice_id',$invoiceId)->orderBy('id')->lockForUpdate()->get();
            if($payments->isEmpty()||$payments->count()!==$allocs->count()||$payments->count()>100)
                self::fail('Direct receipt/allocation count does not reconcile. Split, historical or non-direct receipts need Finance review.');
            $invLedgers=DB::table('customer_ledger')->where('invoice_id',$invoiceId)->lockForUpdate()->get();
            $debits=$invLedgers->filter(fn($r)=>$r->reference_type==='INVOICE')->values();
            $dr=$debits->first();
            if($debits->count()!==1||$invLedgers->count()!==1+$payments->count()||
                !$dr||(int)$dr->customer_id!==$customerId||$dr->payment_id!==null||
                strtoupper((string)$dr->entry_type)!=='DEBIT'||
                self::money($dr->debit)!==$gross||self::money($dr->credit)!==0)
                self::fail('Original invoice customer debit or ledger entry count does not reconcile.');
            $matched=[];$sum=0;
            foreach($payments as $receipt){
                $a=$allocs->where('payment_id',$receipt->id)->values();
                if($a->count()!==1)self::fail('Each receipt must have exactly one original allocation.');
                $alloc=$a->first();$amount=self::money($alloc->amount);
                if($amount<=0||(int)$receipt->customer_id!==$customerId||
                    strtolower((string)$receipt->payment_status)!=='posted'||!empty($receipt->reversed_at)||
                    (string)$receipt->reference_kind!=='invoice'||
                    self::money($receipt->total_amount)!==$amount||self::money($receipt->allocated_amount)!==$amount||
                    strtolower((string)$alloc->status)!=='posted'||!empty($alloc->reversed_at))
                    self::fail('Receipt '.$receipt->receipt_no.' is not wholly and correctly allocated.');
                $other=DB::table('customer_payment_allocations')->where('payment_id',$receipt->id)->lockForUpdate()->get();
                if($other->count()!==1||DB::table('customer_advance_transfers')->where('receipt_id',$receipt->id)->exists())
                    self::fail('Receipt '.$receipt->receipt_no.' has split/historical allocations or an earlier transfer.');
                $entries=DB::table('customer_ledger')->where('payment_id',$receipt->id)->lockForUpdate()->get();
                $cr=$entries->first();
                if($entries->count()!==1||!$cr||(int)$cr->invoice_id!==$invoiceId||
                    (int)$cr->customer_id!==$customerId||strtoupper((string)$cr->entry_type)!=='CREDIT'||
                    self::money($cr->credit)!==$amount||self::money($cr->debit)!==0)
                    self::fail('Original receipt ledger does not reconcile for '.$receipt->receipt_no.'.');
                $sum+=$amount;$matched[]=['receipt'=>$receipt,'allocation'=>$alloc,'ledger'=>$cr,'amount'=>$amount];
            }
            if($sum!==$paid)self::fail('Sum of posted receipts differs from recorded invoice payment.');
            // A second unrelated live invoice would make WIP reopening unsafe.
            if(DB::table('invoices')->where('job_card_id',$jobId)->where('id','<>',$invoiceId)
                ->whereRaw("LOWER(COALESCE(status,'')) <> 'reversed'")->exists())
                self::fail('Another active invoice exists for this Job Card.');
            // Do not combine a prior correction cycle with this fresh receipt transfer.
            if(DB::table('customer_advance_transfers')->where('job_card_id',$jobId)->where('remaining_amount','>',0)->exists())
                self::fail('Previous unconsumed correction advance requires Finance review.');
            $tax=JobCardTaxTotals::forJob($jobId);
            if(self::money($tax['grand_total'])!==$gross ||
                abs(self::money($tax['gst_total'])-self::money($inv->gst_total))>1 ||
                abs(self::money($tax['subtotal'])-self::money($inv->subtotal))>1)
                self::fail('Stored invoice differs from current JC tax lines; Finance review required.');
            if($checkOnly)return ['eligible'=>true,'advance_amount'=>$paid/100,'invoice_amount'=>$gross/100,'receipt_count'=>count($matched)];
            $now=now('Asia/Kolkata');
            $name=(string)($inv->customer_name??'');$email=$inv->customer_email??null;
            $vehicle=$inv->vehicle_id?(int)$inv->vehicle_id:null;
            $snapshot=[
              'invoice'=>(array)$inv,'job'=>(array)$job,
              'parts'=>DB::table('job_card_parts')->where('job_card_id',$jobId)->orderBy('id')->get()->toArray(),
              'labour'=>DB::table('job_card_labour')->where('job_card_id',$jobId)->orderBy('id')->get()->toArray(),
              'invoice_ledger'=>(array)$dr,
              'money_receipts'=>array_map(fn($m)=>(array)$m['receipt'],$matched),
              'original_allocations'=>array_map(fn($m)=>(array)$m['allocation'],$matched),
              'receipt_ledgers'=>array_map(fn($m)=>(array)$m['ledger'],$matched),
            ];
            // Preserve the legacy snapshot fields for a single receipt.
            if(count($matched)===1)$snapshot+=['money_receipt'=>(array)$matched[0]['receipt'],'original_allocation'=>(array)$matched[0]['allocation'],'receipt_ledger'=>(array)$matched[0]['ledger']];
            $cnId=(int)DB::table('invoice_credit_notes')->insertGetId([
                'credit_note_no'=>'TMP-PAID-RETURN-'.$invoiceId,
                'invoice_id'=>$invoiceId,'job_card_id'=>$jobId,'customer_id'=>$customerId,
                'credit_date'=>$creditDate,'taxable_amount'=>$inv->subtotal,
                'gst_amount'=>$inv->gst_total,'credit_amount'=>$inv->grand_total,
                'status'=>'posted','reason'=>$reason,
                'original_snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_UNICODE),
                'posted_by'=>$actorId,'created_at'=>$now,
            ]);
            $cnNo='CN-'.$now->format('Y').'-'.str_pad((string)$cnId,5,'0',STR_PAD_LEFT);
            DB::table('invoice_credit_notes')->where('id',$cnId)->update(['credit_note_no'=>$cnNo]);
            $cnLedger=self::ledger($customerId,$invoiceId,$jobId,$vehicle,null,'CREDIT_NOTE',$cnNo,$cnId,0,$gross,
                'Credit Note '.$cnNo.' against '.$inv->invoice_no,$name,$email,$creditDate);
            $audit=[];$receiptNos=[];$advanceIds=[];
            foreach($matched as $m){
                $receipt=$m['receipt'];$alloc=$m['allocation'];$cr=$m['ledger'];$amount=$m['amount'];
                DB::table('customer_payment_allocations')->where('id',$alloc->id)->update(['status'=>'reversed','reversed_at'=>$now]);
                DB::table('customer_payments')->where('id',$receipt->id)->update(['allocated_amount'=>0]);
                $release=self::ledger($customerId,$invoiceId,$jobId,$vehicle,(int)$receipt->id,
                    'ADVANCE_TRANSFER_OUT',$receipt->receipt_no,(int)$receipt->id,$amount,0,
                    'Release original invoice receipt allocation '.$receipt->receipt_no,$name,$email,$creditDate);
                $advanceId=(int)DB::table('customer_advance_transfers')->insertGetId([
                    'receipt_id'=>$receipt->id,'original_invoice_id'=>$invoiceId,'job_card_id'=>$jobId,
                    'customer_id'=>$customerId,'credit_note_id'=>$cnId,'original_allocation_id'=>$alloc->id,
                    'original_receipt_ledger_id'=>$cr->id,'amount'=>$amount/100,'remaining_amount'=>$amount/100,
                    'status'=>'available','reason'=>$reason,'credit_date'=>$creditDate,'posted_by'=>$actorId,
                    'created_at'=>$now,'updated_at'=>$now,
                ]);
                $ref='ADV-'.$now->format('Y').'-'.str_pad((string)$advanceId,5,'0',STR_PAD_LEFT);
                $advanceLedger=self::ledger($customerId,null,$jobId,$vehicle,(int)$receipt->id,'CUSTOMER_ADVANCE',$ref,$advanceId,0,$amount,
                    'Original receipt '.$receipt->receipt_no.' transferred to customer advance',$name,$email,$creditDate);
                $after=DB::table('customer_payments')->where('id',$receipt->id)->first();
                $expected=(array)$receipt;$expected['allocated_amount']=$after->allocated_amount;
                $actual=(array)$after;unset($expected['updated_at'],$actual['updated_at']);
                if($actual!==$expected||self::money($after->allocated_amount)!==0)
                    throw new \RuntimeException('Original receipt changed beyond allocation release.');
                $audit[]=['receipt_id'=>$receipt->id,'receipt_no'=>$receipt->receipt_no,'allocation_id'=>$alloc->id,'advance_id'=>$advanceId,'amount'=>$amount/100,'release_ledger_id'=>$release,'advance_ledger_id'=>$advanceLedger];
                $receiptNos[]=$receipt->receipt_no;$advanceIds[]=$advanceId;
            }
            DB::table('invoices')->where('id',$invoiceId)->update(['status'=>'reversed','returned_at'=>$now,'return_reason'=>$reason,'balance_due'=>0,'balance_total'=>0]);
            DB::table('job_cards')->where('id',$jobId)->update(['status'=>'closed','invoice_id'=>null,'customer_public_status'=>'Invoice credited — correction pending','updated_at'=>$now]);
            DB::table('job_card_change_audits')->insert([
                'job_card_id'=>$jobId,'entity_type'=>'INVOICE','entity_id'=>$invoiceId,
                'action'=>'FIX57_PAID_CREDIT_NOTE_ADVANCE',
                'before_json'=>json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),
                'after_json'=>json_encode(['credit_note_id'=>$cnId,'credit_note_no'=>$cnNo,'credit_note_ledger_id'=>$cnLedger,'transfers'=>$audit,'advance_amount'=>$paid/100,'job_status'=>'closed'],JSON_THROW_ON_ERROR),
                'reason'=>$reason,'actor_id'=>$actorId,'actor_name'=>$actorName,'created_at'=>$now,'updated_at'=>$now,
            ]);
            $net=DB::table('customer_ledger')->where('invoice_id',$invoiceId)->get()->sum(fn($r)=>self::money($r->debit)-self::money($r->credit));
            $advanced=self::money(DB::table('customer_advance_transfers')->where('original_invoice_id',$invoiceId)->sum('remaining_amount'));
            if($net!==0||$advanced!==$paid||DB::table('customer_advance_transfers')->where('original_invoice_id',$invoiceId)->count()!==count($matched))
                throw new \RuntimeException('Post-journal reconciliation failed.');
            return ['credit_note'=>$cnNo,'receipt'=>implode(', ',$receiptNos),'advance_id'=>$advanceIds[0],'advance_ids'=>$advanceIds,'advance_amount'=>$paid/100];
        },3);
    }

    /** Called within the new invoice transaction; each receipt remains traceable. */
    public static function applyToNewInvoice(int $jobId,int $invoiceId,int $actorId,string $actorName): float
    {
        if(DB::transactionLevel()<1)throw new \RuntimeException('Advance application requires an enclosing invoice transaction.');
        $invoice=DB::table('invoices')->where('id',$invoiceId)->lockForUpdate()->first();
        if(!$invoice||(int)$invoice->job_card_id!==$jobId)throw new \RuntimeException('Invoice/new job mismatch.');
        $available=DB::table('customer_advance_transfers')->where('job_card_id',$jobId)->where('customer_id',$invoice->customer_id)
            ->where('remaining_amount','>',0)->orderBy('id')->lockForUpdate()->get();
        if($available->isEmpty())return 0.0;
        if(!$invoice->customer_id||!DB::table('am_customer_master')->where('id',$invoice->customer_id)->lockForUpdate()->first())
            self::fail('Customer Master missing.');
        if($available->pluck('original_invoice_id')->unique()->count()!==1)
            self::fail('Advances from multiple correction cycles require Finance review.');
        $grand=self::money($invoice->grand_total);
        if($grand<=0||strtolower((string)$invoice->status)!=='issued'||self::money($invoice->paid_amount)!==0||
           self::money($invoice->paid_total)!==0||self::money($invoice->balance_due)!==$grand||
           self::money($invoice->balance_total)!==$grand)
            self::fail('New invoice is not an unpaid issued invoice.');
        // Validate the complete set before posting any allocation.
        $validated=[];
        foreach($available as $advance){
            $cn=DB::table('invoice_credit_notes')->where('id',$advance->credit_note_id)->first();
            if(!$cn||strtolower((string)$cn->status)!=='posted'||(int)$cn->invoice_id!==(int)$advance->original_invoice_id)
                self::fail('Original Credit Note missing; cannot auto-apply advance.');
            if(DB::table('customer_advance_applications')->where('advance_transfer_id',$advance->id)->exists())
                self::fail('Previously applied residual advance requires Finance selection.');
            $receipt=DB::table('customer_payments')->where('id',$advance->receipt_id)->lockForUpdate()->first();
            $remaining=self::money($advance->remaining_amount);
            if(!$receipt||!empty($receipt->reversed_at)||(int)$receipt->customer_id!==(int)$invoice->customer_id||
               strtolower((string)$receipt->payment_status)!=='posted'||self::money($receipt->allocated_amount)!==0||
               self::money($receipt->total_amount)!==self::money($advance->amount)||
               $remaining!==self::money($advance->amount)||$remaining<=0)
                self::fail('Original receipt advance amount changed; cannot apply twice.');
            if(DB::table('customer_payment_allocations')->where('payment_id',$receipt->id)->where('status','posted')->whereNull('reversed_at')->exists())
                self::fail('Original receipt already has an active allocation.');
            // A subsequent customer payout can consume the on-account credit.
            // Do not guess which credit funded it; Finance must reconcile it.
            if(DB::table('customer_ledger')->where('customer_id',$invoice->customer_id)
               ->where('reference_type','PAYMENT_VOUCHER')->where('debit','>',0)
               ->where('created_at','>=',$advance->created_at)->exists())
                self::fail('Customer payout after advance transfer requires Finance reconciliation.');
            $validated[]=['advance'=>$advance,'receipt'=>$receipt,'remaining'=>$remaining];
        }
        $now=now('Asia/Kolkata');$date=$now->toDateString();$used=0;$audit=[];
        $name=(string)($invoice->customer_name??'');$email=$invoice->customer_email??null;
        $vehicle=$invoice->vehicle_id?(int)$invoice->vehicle_id:null;
        foreach($validated as $v){
            $advance=$v['advance'];$receipt=$v['receipt'];$remaining=$v['remaining'];
            $use=min($grand-$used,$remaining);
            if($use<=0)break;
            $allocId=(int)DB::table('customer_payment_allocations')->insertGetId(['payment_id'=>$receipt->id,'invoice_id'=>$invoiceId,'amount'=>$use/100,'status'=>'posted','created_at'=>$now]);
            $ref='ADV-APP-'.$invoice->invoice_no.'-'.$advance->id;
            self::ledger((int)$invoice->customer_id,null,$jobId,$vehicle,(int)$receipt->id,'ADVANCE_APPLIED_OUT',$ref,(int)$advance->id,$use,0,'Consume customer advance for corrected invoice '.$invoice->invoice_no,$name,$email,$date);
            self::ledger((int)$invoice->customer_id,$invoiceId,$jobId,$vehicle,(int)$receipt->id,'ADVANCE_APPLIED_INVOICE',$receipt->receipt_no,$allocId,0,$use,'Original Money Receipt applied to corrected invoice '.$invoice->invoice_no,$name,$email,$date);
            DB::table('customer_payments')->where('id',$receipt->id)->update(['allocated_amount'=>$use/100]);
            DB::table('customer_advance_transfers')->where('id',$advance->id)->update(['remaining_amount'=>($remaining-$use)/100,'status'=>$remaining===$use?'applied':'partially_applied','updated_at'=>$now]);
            DB::table('customer_advance_applications')->insert(['advance_transfer_id'=>$advance->id,'invoice_id'=>$invoiceId,'allocation_id'=>$allocId,'amount'=>$use/100,'created_at'=>$now]);
            $used+=$use;$audit[]=['receipt_no'=>$receipt->receipt_no,'advance_id'=>$advance->id,'allocated'=>$use/100,'remaining_advance'=>($remaining-$use)/100,'allocation_id'=>$allocId];
        }
        DB::table('invoices')->where('id',$invoiceId)->update(['paid_amount'=>$used/100,'paid_total'=>$used/100,'balance_due'=>($grand-$used)/100,'balance_total'=>($grand-$used)/100,'status'=>$grand===$used?'paid':'part_paid']);
        $net=DB::table('customer_ledger')->where('invoice_id',$invoiceId)->get()->sum(fn($r)=>self::money($r->debit)-self::money($r->credit));
        if($net!==$grand-$used)throw new \RuntimeException('Corrected invoice ledger reconciliation failed.');
        DB::table('job_card_change_audits')->insert([
            'job_card_id'=>$jobId,'entity_type'=>'INVOICE','entity_id'=>$invoiceId,'action'=>'FIX57_APPLY_ADVANCE_NEW_INVOICE',
            'before_json'=>json_encode(['new_invoice_id'=>$invoiceId]),
            'after_json'=>json_encode(['allocated'=>$used/100,'applications'=>$audit],JSON_THROW_ON_ERROR),
            'reason'=>'Preserved Money Receipts applied to corrected JC invoice','actor_id'=>$actorId,'actor_name'=>$actorName,'created_at'=>$now,'updated_at'=>$now,
        ]);
        return $used/100;
    }
}

<?php
declare(strict_types=1);
namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use App\Services\ExpensePaymentService;
use App\Services\VendorDebitSettlementService;
use App\Services\VendorDocumentDebitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** AM297_VENDOR_BILL_ALLOCATION — Tally-style post-save allocation for vendor Parts/OSL bills. */
final class AdminVendorBillAllocationController extends Controller
{
    private function admin(Request $request): ErpAuthUser
    {
        $user=$request->user();
        abort_unless($user instanceof ErpAuthUser && $user->active && $user->isAdmin(),403,'Admin permission required.');
        return $user;
    }

    private function actorName(ErpAuthUser $user): string
    {
        return (string)($user->email ?: $user->name ?: 'ADMIN');
    }

    private function reject(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function jobNumber(int $jobId): string
    {
        if($jobId<=0 || !Schema::hasTable('workshop_job_cards'))return '';
        return (string)(DB::table('workshop_job_cards')->where('id',$jobId)->value('job_no')??'');
    }

    private function purchaseBill(int $purchaseId): array
    {
        $row=DB::table('workshop_purchases')->where('id',$purchaseId)->first();
        abort_unless($row,404);
        abort_if(strtoupper((string)($row->record_status??'ACTIVE'))==='DELETED',404);
        $type=strtoupper((string)$row->purchase_type);
        abort_unless(in_array($type,['PART','OSL'],true),404,'Only Parts and OSL purchase bills can be allocated.');
        $vendorId=(int)($row->vendor_id??0);
        abort_unless($vendorId>0,409,'Purchase Bill has no Vendor Master link.');
        $vendor=DB::table('workshop_vendors')->where('id',$vendorId)->first();
        abort_unless($vendor,409,'Vendor Master record is missing.');

        if($type==='PART'){
            $ref=(string)($row->purchase_batch_no ?: $row->purchase_no);
            $rows=DB::table('workshop_purchases')
                ->whereRaw("COALESCE(NULLIF(purchase_batch_no,''),purchase_no)=?",[$ref])
                ->where('purchase_type','PART')
                ->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")
                ->orderBy('id')->get();
            abort_if($rows->isEmpty(),404,'Parts Purchase Bill is no longer active.');
            $vendors=$rows->pluck('vendor_id')->map(fn($v)=>(int)$v)->unique();
            abort_unless($vendors->count()===1 && (int)$vendors->first()===$vendorId,409,'Parts Purchase Bill vendor data is inconsistent.');
            $batch=Schema::hasTable('workshop_purchase_batches')
                ? DB::table('workshop_purchase_batches')->where('batch_no',$ref)->where('purchase_type','PART')->where('record_status','ACTIVE')->first()
                : null;
            $total=$batch && is_numeric($batch->grand_total??null) ? (float)$batch->grand_total : (float)$rows->sum('total_amount');
            $returns=Schema::hasTable('am_purchase_returns')
                ? (float)DB::table('am_purchase_returns')->where('source_batch_no',$ref)->where('purchase_type','PART')->where('record_status','POSTED')->sum('grand_total')
                : 0.0;
            $direct=(float)DB::table('workshop_payment_vouchers')->where('source_type','PURCHASE_INVOICE')
                ->where('source_reference',$ref)->where('record_status','ACTIVE')->sum('amount');
            $jobId=(int)($rows->pluck('job_card_id')->filter()->first()??0);
            $jobNo=$this->jobNumber($jobId);
            $vehicle=(string)($rows->first()->vehicle_reg_no??'');
            $date=(string)($batch->purchase_date??$row->purchase_date??'');
            $invoice=(string)($batch->supplier_invoice??$row->supplier_invoice??'');
            $billNo=$ref;
        }else{
            $ref='OSL_JOB::'.$purchaseId;
            $total=(float)($row->total_amount??0);
            $returns=Schema::hasTable('am_purchase_return_lines') && Schema::hasTable('am_purchase_returns')
                ? (float)DB::table('am_purchase_return_lines as l')
                    ->join('am_purchase_returns as r','r.id','=','l.return_id')
                    ->where('l.purchase_id',$purchaseId)->where('r.purchase_type','OSL')->where('r.record_status','POSTED')->sum('l.total_amount')
                : 0.0;
            $direct=(float)DB::table('workshop_payment_vouchers')->where('source_type','OSL_JOB')
                ->where('source_id',$purchaseId)->where('record_status','ACTIVE')->sum('amount');
            $jobId=(int)($row->job_card_id??0);
            $jobNo=$this->jobNumber($jobId);
            $vehicle=(string)($row->vehicle_reg_no??'');
            $date=(string)($row->purchase_date??'');
            $invoice=(string)($row->supplier_invoice??'');
            $billNo=(string)($row->purchase_no??$row->purchase_batch_no??$ref);
        }
        $allocated=(float)DB::table('workshop_payment_allocations as a')
            ->join('workshop_payment_vouchers as v','v.id','=','a.payment_voucher_id')
            ->where('a.purchase_ref',$ref)->where('v.record_status','ACTIVE')->sum('a.amount');
        $outstanding=round(max(0,$total-$returns-$direct-$allocated),2);

        $allocations=DB::table('workshop_payment_allocations as a')
            ->join('workshop_payment_vouchers as v','v.id','=','a.payment_voucher_id')
            ->where('a.purchase_ref',$ref)->where('v.record_status','ACTIVE')
            ->orderBy('v.payment_date')->orderBy('v.id')
            ->get(['v.id','v.voucher_no','v.amount as voucher_amount','v.source_type','v.notes','a.amount']);
        $current=[];
        foreach($allocations as $a){
            $sourceNos=[];
            if(Schema::hasTable('workshop_vendor_debit_uses')){
                $sourceNos=DB::table('workshop_vendor_debit_uses as u')
                    ->join('workshop_payment_vouchers as s','s.id','=','u.source_payment_voucher_id')
                    ->where('u.settlement_payment_voucher_id',$a->id)->where('s.record_status','ACTIVE')
                    ->orderBy('s.id')->pluck('s.voucher_no')->filter()->unique()->values()->all();
            }
            $current[]=[
                'id'=>(int)$a->id,'voucher_no'=>(string)$a->voucher_no,
                'amount'=>(float)$a->amount,'voucher_amount'=>(float)$a->voucher_amount,
                'source_type'=>(string)$a->source_type,
                'source_payments'=>$sourceNos ? implode(', ',$sourceNos) : 'Cash / Bank payment',
                'notes'=>(string)($a->notes??''),
            ];
        }
        return [
            'id'=>$purchaseId,'ref'=>$ref,'type'=>$type,'vendor_id'=>$vendorId,
            'vendor_name'=>(string)$vendor->vendor_name,'vendor_code'=>(string)($vendor->vendor_code??''),
            'bill_no'=>$billNo,'purchase_date'=>$date,'supplier_invoice'=>$invoice,
            'total'=>round($total,2),'returns'=>round($returns,2),'direct_paid'=>round($direct,2),
            'allocated'=>round($allocated,2),'outstanding'=>$outstanding,
            'job_no'=>$jobNo,'vehicle_reg_no'=>$vehicle,'allocations'=>$current,
        ];
    }

    public function purchase(Request $request,int $purchase): View
    {
        $this->admin($request);
        $bill=$this->purchaseBill($purchase);
        $sources=app(VendorDebitSettlementService::class)->sources($bill['vendor_id']);
        return view('vendor-bill-allocation.purchase',[
            'bill'=>$bill,'currentAllocations'=>$bill['allocations'],
            'amVendorDebitSources'=>$sources,
        ]);
    }

    public function savePurchase(Request $request,int $purchase): RedirectResponse
    {
        $user=$this->admin($request);
        $reason=trim((string)$request->input('reason','Existing vendor payment allocated to Purchase Bill.'));
        if(strlen($reason)>1000)$this->reject('reason','Reason is too long.');
        $bill=$this->purchaseBill($purchase);
        if($bill['outstanding']<0.01)$this->reject('am_matches','This Purchase Bill has no outstanding balance.');
        $debitService=app(VendorDocumentDebitService::class);
        $match=$debitService->request($request);
        if(!$match)$this->reject('am_matches','Select at least one existing Vendor Payment reference.');
        $amount=round(array_sum($match['debits'])/100,2);
        if($amount>$bill['outstanding']+0.009)
            $this->reject('am_matches','Selected payment amount exceeds this bill outstanding of ₹'.number_format($bill['outstanding'],2).'.');
        $voucher=DB::transaction(function()use($debitService,$bill,$match,$user,$reason,$amount){
            $voucher=$debitService->bills([['ref'=>$bill['ref'],'amount'=>$amount]],$bill['vendor_id'],$match,$this->actorName($user));
            $this->recordAdjustmentAudit($voucher,$bill['vendor_id'],$match,[['ref'=>$bill['ref'],'amount'=>$amount]],$reason,$this->actorName($user));
            return $voucher;
        },3);
        return redirect()->route('erp.purchases.show',$purchase)
            ->with('success','Existing vendor payment(s) allocated to '.$bill['bill_no'].' via '.$voucher->voucher_no.'. No new cash/bank payment.');
    }

    private function paymentRow(int $payment): object
    {
        $row=DB::table('workshop_payment_vouchers')->where('id',$payment)->first();
        abort_unless($row,404);
        abort_unless(strtoupper((string)($row->record_status??'ACTIVE'))==='ACTIVE' && empty($row->voided_at),409,'Voided payment cannot be allocated.');
        abort_unless(strtoupper((string)($row->payee_type??''))==='VENDOR' && (int)($row->vendor_id??0)>0,409,'Only Vendor Payment Vouchers can be allocated to Purchase Bills.');
        return $row;
    }

    private function currentPaymentAllocations(object $voucher): array
    {
        $rows=DB::table('workshop_payment_allocations')->where('payment_voucher_id',$voucher->id)
            ->orderBy('id')->get(['purchase_ref','amount']);
        $out=[];
        foreach($rows as $r)$out[]=['ref'=>(string)$r->purchase_ref,'amount'=>(float)$r->amount];
        if(!$out){
            $type=strtoupper((string)$voucher->source_type);
            $reference=(string)($voucher->source_reference??'');
            if($type==='PURCHASE_INVOICE' && $reference!=='' &&
               !str_starts_with($reference,'OA-') && !str_starts_with($reference,'MULTI-PURCHASE-')){
                $out[]=['ref'=>$reference,'amount'=>(float)$voucher->amount];
            }elseif($type==='OSL_JOB' && (int)($voucher->source_id??0)>0){
                $out[]=['ref'=>'OSL_JOB::'.(int)$voucher->source_id,'amount'=>(float)$voucher->amount];
            }
        }
        return $out;
    }

    private function sourceUses(int $paymentId): array
    {
        if(!Schema::hasTable('workshop_vendor_debit_uses'))return [];
        $rows=DB::table('workshop_vendor_debit_uses as u')
            ->join('workshop_payment_vouchers as s','s.id','=','u.settlement_payment_voucher_id')
            ->where('u.source_payment_voucher_id',$paymentId)->where('s.record_status','ACTIVE')
            ->orderBy('s.id')->get(['s.id','s.voucher_no','u.amount']);
        $out=[];
        foreach($rows as $r){
            $refs=DB::table('workshop_payment_allocations')->where('payment_voucher_id',$r->id)->orderBy('id')->pluck('purchase_ref')->all();
            $out[]=['settlement_id'=>(int)$r->id,'voucher_no'=>(string)$r->voucher_no,'amount'=>(float)$r->amount,'bill_refs'=>$refs];
        }
        return $out;
    }

    private function billFromRef(string $ref): ?array
    {
        if(str_starts_with($ref,'OSL_JOB::')){
            $id=(int)substr($ref,strlen('OSL_JOB::'));
            if($id<=0)return null;
            try{return $this->purchaseBill($id);}catch(\Throwable $e){return null;}
        }
        $id=(int)DB::table('workshop_purchases')
            ->whereRaw("COALESCE(NULLIF(purchase_batch_no,''),purchase_no)=?",[$ref])
            ->where('purchase_type','PART')->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")
            ->orderBy('id')->value('id');
        if($id<=0)return null;
        try{return $this->purchaseBill($id);}catch(\Throwable $e){return null;}
    }

    private function billCandidates(int $vendorId,array $addBack=[]): array
    {
        $map=[];
        foreach(app(ExpensePaymentService::class)->payableSources() as $source){
            if((int)($source['vendor_id']??0)!==$vendorId)continue;
            $type=strtoupper((string)($source['type']??''));
            $key=(string)($source['key']??'');
            if($type==='PURCHASE_INVOICE' && str_starts_with($key,'PURCHASE_INVOICE::'))
                $ref=substr($key,strlen('PURCHASE_INVOICE::'));
            elseif($type==='OSL_JOB' && str_starts_with($key,'OSL_JOB::'))$ref=$key;
            else continue;
            if($ref==='')continue;
            $extra=(float)($addBack[$ref]??0);
            $source['ref']=$ref;
            $source['current_amount']=$extra;
            $source['outstanding']=round(max(0,(float)($source['outstanding']??0)+$extra),2);
            $source['label']=(string)($source['label']??$ref);
            $source['date']=(string)($source['date']??$source['purchase_date']??$source['bill_date']??'');
            $map[$ref]=$source;
        }
        foreach($addBack as $ref=>$amount){
            if(isset($map[$ref]))continue;
            $bill=$this->billFromRef((string)$ref);
            if(!$bill || (int)$bill['vendor_id']!==$vendorId)continue;
            $maxDue=round(max(0,(float)$bill['total']-(float)$bill['returns']-(float)$bill['direct_paid']-(float)$bill['allocated']+(float)$amount),2);
            $reallocatable=min((float)$amount,$maxDue);
            $map[$ref]=[
                'ref'=>(string)$ref,'type'=>$bill['type']==='OSL'?'OSL_JOB':'PURCHASE_INVOICE',
                'key'=>$bill['type']==='OSL'?$ref:'PURCHASE_INVOICE::'.$ref,
                'label'=>$bill['bill_no'].' · '.($bill['type']==='OSL'?'OSL':'Parts'),
                'vendor_id'=>$vendorId,'outstanding'=>round($reallocatable,2),
                'current_amount'=>round((float)$amount,2),'date'=>$bill['purchase_date'],
                'job_no'=>$bill['job_no'],'vehicle_reg_no'=>$bill['vehicle_reg_no'],
            ];
        }
        $out=array_values($map);
        usort($out,fn($a,$b)=>strcmp((string)($a['date']??''),(string)($b['date']??'')));
        return $out;
    }

    private function paymentMode(object $voucher): string
    {
        $type=strtoupper((string)$voucher->source_type);
        $reference=(string)($voucher->source_reference??'');
        $debitUsed=Schema::hasTable('workshop_vendor_debit_uses')
            ? (float)DB::table('workshop_vendor_debit_uses')->where('settlement_payment_voucher_id',$voucher->id)->sum('amount')
            : 0.0;
        if((float)$voucher->amount<=0 && $debitUsed>0.009)return 'INTERNAL_ADJUSTMENT';
        if((float)$voucher->amount>0 && $debitUsed>0.009)return 'LOCKED_MIXED';
        if(in_array($type,['ON_ACCOUNT','ADVANCE','NEW_REFERENCE'],true))return 'DEBIT_SOURCE';
        if($type==='PURCHASE_INVOICE' && str_starts_with($reference,'OA-')){
            // A partly allocated cash payment can be reallocated as one voucher
            // until any part of its On Account balance has been used by a later settlement.
            return count($this->sourceUses((int)$voucher->id))>0 ? 'DEBIT_SOURCE' : 'CASH_PAYMENT';
        }
        if((float)$voucher->amount>0 && in_array($type,['PURCHASE_INVOICE','OSL_JOB'],true))return 'CASH_PAYMENT';
        return 'UNSUPPORTED';
    }

    public function payment(Request $request,int $payment): View
    {
        $this->admin($request);
        $voucher=$this->paymentRow($payment);
        $vendorId=(int)$voucher->vendor_id;
        $mode=$this->paymentMode($voucher);
        $current=$this->currentPaymentAllocations($voucher);
        $addBack=[];
        if($mode==='CASH_PAYMENT')foreach($current as $a)$addBack[$a['ref']]=($addBack[$a['ref']]??0)+(float)$a['amount'];
        $bills=$this->billCandidates($vendorId,$addBack);
        $source=null;
        if($mode==='DEBIT_SOURCE'){
            foreach(app(VendorDebitSettlementService::class)->sources($vendorId) as $candidate)
                if((int)$candidate['voucher_id']===$payment){$source=$candidate;break;}
        }
        $available=$mode==='DEBIT_SOURCE'?(float)($source['available']??0):(float)$voucher->amount;
        $labels=[];
        foreach($bills as $bill)$labels[$bill['ref']]=$bill['label'];
        foreach($current as &$a)$a['label']=$labels[$a['ref']]??$a['ref'];
        unset($a);
        return view('vendor-bill-allocation.payment',[
            'payment'=>(array)$voucher,'mode'=>$mode,'availableAmount'=>round(max(0,$available),2),
            'bills'=>$bills,'currentAllocations'=>$current,'sourceUses'=>$this->sourceUses($payment),
            'source'=>$source,'requestKey'=>(string)Str::uuid(),
        ]);
    }

    private function parseBillAllocations(Request $request): array
    {
        $raw=$request->input('bill_allocations',[]);
        if(!is_array($raw) || count($raw)>30)$this->reject('bill_allocations','Choose up to 30 Purchase Bills.');
        $out=[];$seen=[];
        foreach($raw as $item){
            if(!is_array($item))$this->reject('bill_allocations','Invalid bill allocation row.');
            $ref=trim((string)($item['ref']??''));
            $amount=(float)($item['amount']??0);
            if($amount<=0)continue;
            if($ref==='' || strlen($ref)>180 || !is_finite($amount) || abs($amount-round($amount,2))>0.00001)
                $this->reject('bill_allocations','Enter a valid bill and amount with up to two decimal places.');
            if(isset($seen[$ref]))$this->reject('bill_allocations','The same Purchase Bill is selected twice.');
            $seen[$ref]=true;
            $out[]=['ref'=>$ref,'amount'=>round($amount,2)];
        }
        usort($out,fn($a,$b)=>strcmp($a['ref'],$b['ref']));
        return $out;
    }

    public function savePayment(Request $request,int $payment): RedirectResponse
    {
        $user=$this->admin($request);
        $voucher=$this->paymentRow($payment);
        $mode=$this->paymentMode($voucher);
        if($mode==='DEBIT_SOURCE'){
            $debitService=app(VendorDocumentDebitService::class);
            $match=$debitService->request($request);
            if(!$match)$this->reject('am_match_source','Select this existing payment reference and enter a bill allocation.');
            $ids=array_map('intval',array_keys($match['debits']));
            if(count($ids)!==1 || $ids[0]!==$payment)
                $this->reject('am_match_source','Only the payment opened on this screen can be allocated here.');
            $allocations=$this->parseBillAllocations($request);
            if(!$allocations)$this->reject('bill_allocations','Allocate the selected payment to at least one outstanding bill.');
            $billTotal=(int)round(array_sum(array_column($allocations,'amount'))*100);
            if($billTotal!==array_sum($match['debits']))
                $this->reject('bill_allocations','Bill allocation total must equal the selected available payment amount.');
            $reason=trim((string)$request->input('reason','Existing vendor payment allocated against Purchase Bills.'));
            $settlement=DB::transaction(function()use($debitService,$allocations,$voucher,$match,$user,$reason){
                $settlement=$debitService->bills($allocations,(int)$voucher->vendor_id,$match,$this->actorName($user));
                $this->recordAdjustmentAudit($settlement,(int)$voucher->vendor_id,$match,$allocations,$reason,$this->actorName($user));
                return $settlement;
            },3);
            return redirect()->route('erp.payments.show',$payment)
                ->with('success','Existing payment balance allocated across selected bills via '.$settlement->voucher_no.'. No new cash/bank payment.');
        }
        if($mode!=='CASH_PAYMENT')
            $this->reject('bill_allocations','This voucher cannot be reallocated directly. Open its linked Purchase Bill or reverse the existing adjustment first.');
        $this->saveCashPaymentAllocations($request,$payment,$this->actorName($user));
        return redirect()->route('erp.payments.show',$payment)
            ->with('success','Bill allocation updated with before/after audit. Original payment amount and cash/bank entry are unchanged.');
    }

    private function saveCashPaymentAllocations(Request $request,int $payment,string $actor): void
    {
        $input=$request->validate(['reason'=>['required','string','min:5','max:1000']]);
        $allocations=$this->parseBillAllocations($request);
        DB::transaction(function()use($payment,$actor,$input,$allocations){
            $voucher=DB::table('workshop_payment_vouchers')->where('id',$payment)->lockForUpdate()->first();
            abort_unless($voucher,404);
            abort_unless(strtoupper((string)$voucher->record_status)==='ACTIVE' && empty($voucher->voided_at),409,'Voided payment cannot be allocated.');
            abort_unless(strtoupper((string)$voucher->payee_type)==='VENDOR' && (int)$voucher->vendor_id>0,409,'Vendor Payment Voucher required.');
            if(!in_array(strtoupper((string)$voucher->source_type),['PURCHASE_INVOICE','OSL_JOB'],true) || (float)$voucher->amount<=0)
                $this->reject('bill_allocations','Only an actual Purchase / OSL vendor payment can be reallocated here.');
            if(Schema::hasTable('workshop_vendor_debit_uses') &&
                DB::table('workshop_vendor_debit_uses')->where('settlement_payment_voucher_id',$payment)->exists())
                $this->reject('bill_allocations','This payment contains earlier Vendor Debit adjustments. Reverse those adjustments first, then reallocate.');
            $oldRows=DB::table('workshop_payment_allocations')->where('payment_voucher_id',$payment)->orderBy('id')->get()->map(fn($r)=>(array)$r)->all();
            foreach($oldRows as $r){
                if(str_starts_with((string)$r['purchase_ref'],'EXPENSE_VOUCHER::'))
                    $this->reject('bill_allocations','Expense allocation vouchers cannot be changed from the Purchase Bill allocator.');
            }
            $total=round(array_sum(array_column($allocations,'amount')),2);
            $amount=round((float)$voucher->amount,2);
            if($total>$amount+0.009)$this->reject('bill_allocations','Total allocation cannot exceed the original payment amount ₹'.number_format($amount,2).'.');
            foreach($allocations as $a){
                $due=$this->billOutstanding($a['ref'],(int)$voucher->vendor_id,$payment,true);
                if($due<0.01 || $a['amount']>$due+0.009)
                    $this->reject('bill_allocations','Bill '.$a['ref'].' outstanding is only ₹'.number_format($due,2).'. Refresh and reselect.');
            }
            $beforeCurrent=$this->currentPaymentAllocations($voucher);
            $before=['voucher'=>(array)$voucher,'allocations'=>$beforeCurrent];
            $key=(string)Str::uuid();
            DB::table('workshop_payment_allocations')->where('payment_voucher_id',$payment)->delete();
            foreach($allocations as $a){
                DB::table('workshop_payment_allocations')->insert([
                    'payment_voucher_id'=>$payment,'purchase_ref'=>$a['ref'],'amount'=>$a['amount'],
                    'request_key'=>$key,'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
            $remaining=round(max(0,$amount-$total),2);
            $sourceReference=$remaining>0.009?'OA-'.$voucher->voucher_no:'MULTI-PURCHASE-'.$payment;
            DB::table('workshop_payment_vouchers')->where('id',$payment)->update([
                'source_type'=>'PURCHASE_INVOICE','source_id'=>null,'source_reference'=>$sourceReference,
            ]);
            $afterVoucher=(array)DB::table('workshop_payment_vouchers')->where('id',$payment)->first();
            $afterRows=DB::table('workshop_payment_allocations')->where('payment_voucher_id',$payment)->orderBy('id')->get()->map(fn($r)=>(array)$r)->all();
            $this->insertPaymentAudit($voucher,$amount,$amount,$before,
                ['voucher'=>$afterVoucher,'allocations'=>$afterRows,'unallocated_on_account'=>$remaining],
                'BILL ALLOCATION: '.trim((string)$input['reason']),$actor);
        },3);
    }

    private function billOutstanding(string $ref,int $vendorId,int $excludePaymentId,bool $lock): float
    {
        if(str_starts_with($ref,'OSL_JOB::')){
            $id=(int)substr($ref,strlen('OSL_JOB::'));
            if($id<=0)$this->reject('bill_allocations','Invalid OSL Purchase Bill reference.');
            $q=DB::table('workshop_purchases')->where('id',$id)->where('purchase_type','OSL')
                ->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'");
            if($lock)$q->lockForUpdate();
            $p=$q->first();
            if(!$p || (int)$p->vendor_id!==$vendorId)$this->reject('bill_allocations','OSL bill is missing or belongs to another Vendor.');
            $direct=(float)DB::table('workshop_payment_vouchers')->where('source_type','OSL_JOB')->where('source_id',$id)
                ->where('record_status','ACTIVE')->where('id','<>',$excludePaymentId)->sum('amount');
            $multi=(float)DB::table('workshop_payment_allocations as a')
                ->join('workshop_payment_vouchers as v','v.id','=','a.payment_voucher_id')
                ->where('a.purchase_ref',$ref)->where('v.record_status','ACTIVE')->where('a.payment_voucher_id','<>',$excludePaymentId)->sum('a.amount');
            $returns=Schema::hasTable('am_purchase_return_lines') && Schema::hasTable('am_purchase_returns')
                ? (float)DB::table('am_purchase_return_lines as l')->join('am_purchase_returns as r','r.id','=','l.return_id')
                    ->where('l.purchase_id',$id)->where('r.purchase_type','OSL')->where('r.record_status','POSTED')->sum('l.total_amount')
                : 0.0;
            return round(max(0,(float)$p->total_amount-$returns-$direct-$multi),2);
        }
        $q=DB::table('workshop_purchases')
            ->whereRaw("COALESCE(NULLIF(purchase_batch_no,''),purchase_no)=?",[$ref])
            ->where('purchase_type','PART')->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")
            ->orderBy('id');
        if($lock)$q->lockForUpdate();
        $rows=$q->get();
        if($rows->isEmpty())$this->reject('bill_allocations','Parts Purchase Bill '.$ref.' is missing or deleted.');
        $vendors=$rows->pluck('vendor_id')->map(fn($v)=>(int)$v)->unique();
        if($vendors->count()!==1 || (int)$vendors->first()!==$vendorId)
            $this->reject('bill_allocations','Parts Purchase Bill vendor mismatch.');
        $batchQuery=DB::table('workshop_purchase_batches')->where('batch_no',$ref)->where('purchase_type','PART')->where('record_status','ACTIVE');
        if($lock)$batchQuery->lockForUpdate();
        $batch=$batchQuery->first();
        $total=$batch && is_numeric($batch->grand_total??null) ? (float)$batch->grand_total : (float)$rows->sum('total_amount');
        $direct=(float)DB::table('workshop_payment_vouchers')->where('source_type','PURCHASE_INVOICE')->where('source_reference',$ref)
            ->where('record_status','ACTIVE')->where('id','<>',$excludePaymentId)->sum('amount');
        $multi=(float)DB::table('workshop_payment_allocations as a')
            ->join('workshop_payment_vouchers as v','v.id','=','a.payment_voucher_id')
            ->where('a.purchase_ref',$ref)->where('v.record_status','ACTIVE')->where('a.payment_voucher_id','<>',$excludePaymentId)->sum('a.amount');
        $returns=Schema::hasTable('am_purchase_returns')
            ? (float)DB::table('am_purchase_returns')->where('source_batch_no',$ref)->where('purchase_type','PART')->where('record_status','POSTED')->sum('grand_total')
            : 0.0;
        return round(max(0,$total-$returns-$direct-$multi),2);
    }

    private function insertPaymentAudit(object $voucher,float $previous,float $corrected,array $before,array $after,string $reason,string $actor): void
    {
        abort_unless(Schema::hasTable('workshop_payment_edit_audits'),503,'Payment allocation audit table unavailable.');
        DB::table('workshop_payment_edit_audits')->insert([
            'payment_voucher_id'=>(int)$voucher->id,'voucher_no'=>(string)($voucher->voucher_no??''),
            'previous_amount'=>$previous,'corrected_amount'=>$corrected,
            'before_json'=>json_encode($before,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            'after_json'=>json_encode($after,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            'reason'=>mb_substr($reason,0,1000),'actor'=>mb_substr($actor,0,180),'created_at'=>now(),
        ]);
    }

    private function recordAdjustmentAudit(object $voucher,int $vendorId,array $match,array $allocations,string $reason,string $actor): void
    {
        abort_unless(Schema::hasTable('workshop_payment_edit_audits'),503,'Payment allocation audit table unavailable.');
        $ids=array_map('intval',array_keys($match['debits']??[]));
        $sources=DB::table('workshop_payment_vouchers')->whereIn('id',$ids)->orderBy('id')->get(['id','voucher_no','amount'])
            ->map(fn($r)=>(array)$r)->all();
        $after=[
            'action'=>'EXISTING_VENDOR_PAYMENT_BILL_ALLOCATION','vendor_id'=>$vendorId,
            'source_payments'=>$sources,'bill_allocations'=>$allocations,'settlement_voucher'=>(array)$voucher,
            'new_cash_created'=>0,'new_bank_payment_created'=>0,
        ];
        $synthetic=(object)['id'=>$voucher->id,'voucher_no'=>$voucher->voucher_no];
        $this->insertPaymentAudit($synthetic,0,0,
            ['action'=>'Existing vendor balance selected; no new cash/bank entry.','source_payments'=>$sources],
            $after,'BILL ALLOCATION: '.($reason?:'Existing vendor payment allocated to Purchase Bills.'),$actor);
    }
}

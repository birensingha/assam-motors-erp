<?php
declare(strict_types=1);
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class AdminReceiptReconciliationController extends Controller
{
    private function admin(Request $request): ErpAuthUser {
        $u=$request->user();
        abort_unless($u instanceof ErpAuthUser && $u->active && $u->isAdmin() &&
            in_array(strtolower(trim((string)$u->role)),['admin','owner'],true),403);
        return $u;
    }
    private function fail(string $message): never {
        throw ValidationException::withMessages(['match'=>$message]);
    }
    private function cents(mixed $v): int {return (int)round((float)$v*100,0,PHP_ROUND_HALF_UP);}
    private function available(object $p): int {
        if(strtolower((string)$p->payment_status)!=='posted'||$p->reversed_at!==null||
            !str_starts_with((string)$p->receipt_no,'RCPT-')||$p->invoice_id!==null||
            !in_array((string)$p->reference_kind,['new_reference','on_account'],true)||
            $p->reference_type!==$p->reference_kind||!$p->created_at)
            $this->fail('Only posted New Reference / On Account receipts with unallocated credit can be matched here.');
        if(DB::table('customer_advance_transfers')->where('receipt_id',$p->id)->exists())
            $this->fail('Credit Note advances use the existing correction workflow.');
        $value=$this->cents($p->total_amount);
        if($value<=0||$value!==$this->cents($p->amount)||
            $value!==$this->cents($p->cash_amount)+$this->cents($p->online_amount))
            $this->fail('Original receipt amounts do not reconcile.');
        $entries=DB::table('customer_ledger')->where('payment_id',$p->id)->lockForUpdate()->get();
        $original=$entries->where('reference_type','PAYMENT');
        $credit=$original->first();
        if($original->count()!==1||!$credit||$credit->invoice_id!==null||
            (int)$credit->customer_id!==(int)$p->customer_id||
            strtoupper((string)$credit->entry_type)!=='CREDIT'||
            $this->cents($credit->credit)!==$value||$this->cents($credit->debit)!==0)
            $this->fail('Original unallocated Customer Ledger credit is inconsistent.');
        $alloc=DB::table('customer_payment_allocations')->where('payment_id',$p->id)->lockForUpdate()->get();
        $used=0;
        foreach($alloc as $a){
            if($a->status!=='posted'||$a->reversed_at!==null||$this->cents($a->amount)<=0)
                $this->fail('Historical allocation requires Finance review.');
            $out=$entries->where('reference_type','RECEIPT_MATCH_OUT')->where('reference_id',$a->id);
            $in=$entries->where('reference_type','RECEIPT_MATCH_IN')->where('reference_id',$a->id);
            if($out->count()!==1||$in->count()!==1||
                $out->first()->invoice_id!==null||(int)$in->first()->invoice_id!==(int)$a->invoice_id||
                (int)$out->first()->customer_id!==(int)$p->customer_id||(int)$in->first()->customer_id!==(int)$p->customer_id||
                $this->cents($out->first()->debit)!==$this->cents($a->amount)||$this->cents($out->first()->credit)!==0||
                $this->cents($in->first()->credit)!==$this->cents($a->amount)||$this->cents($in->first()->debit)!==0)
                $this->fail('Existing receipt matching journal is inconsistent.');
            $used+=$this->cents($a->amount);
        }
        if($entries->count()!==1+2*$alloc->count()||$used!==$this->cents($p->allocated_amount)||$used>$value)
            $this->fail('Receipt allocation history does not reconcile.');
        // A customer payout or unknown debit against unallocated credit may have
        // consumed this payment. Do not guess which receipt funded it.
        if(DB::table('customer_ledger')->where('customer_id',$p->customer_id)
            ->whereNull('invoice_id')->where('debit','>',0)
            ->where(function($q){$q->whereNull('reference_type')->orWhereNotIn('reference_type',['RECEIPT_MATCH_OUT','ADVANCE_APPLIED_OUT']);})
            ->where(function($q)use($p){$q->whereNull('created_at')->orWhere('created_at','>=',$p->created_at);})
            ->exists())$this->fail('Customer has a payout or other unallocated debit after this receipt. Finance review required.');
        return $value-$used;
    }
    public function show(Request $request,int $receipt): View {
        $this->admin($request);
        $p=DB::table('customer_payments as p')->leftJoin('am_customer_master as c','c.id','=','p.customer_id')
            ->select('p.*','c.name as customer_name')->where('p.id',$receipt)->first();
        abort_unless($p,404);
        $blocked=null;$available=0;
        try{$available=DB::transaction(fn()=>$this->available($p));}
        catch(ValidationException $e){$blocked=$e->errors()['match'][0];}
        $invoices=DB::table('invoices')->where('customer_id',$p->customer_id)
            ->whereIn('status',['issued','part_paid'])->where('balance_due','>',0)
            ->when($p->job_card_id,fn($q)=>$q->where('job_card_id',$p->job_card_id))
            ->orderBy('invoice_date')->orderBy('id')->get(['id','invoice_no','invoice_date','vehicle_reg_no','grand_total','paid_amount','balance_due']);
        $history=DB::table('customer_payment_allocations as a')->leftJoin('invoices as i','i.id','=','a.invoice_id')
            ->leftJoin('customer_ledger as m',function($j){$j->on('m.reference_id','=','a.id')->on('m.payment_id','=','a.payment_id')->where('m.reference_type','=','RECEIPT_MATCH_IN');})
            ->where('a.payment_id',$receipt)->orderBy('a.id')->get(['a.*','i.invoice_no','m.narration as match_audit']);
        return view('money-receipts.reconcile',compact('p','available','blocked','invoices','history'));
    }
    public function post(Request $request,int $receipt): RedirectResponse {
        $actor=$this->admin($request);
        $d=$request->validate(['invoice_id'=>['required','integer','min:1'],'amount'=>['required','numeric','decimal:0,2','min:0.01','max:99999999.99'],
            'expected_allocated'=>['required','numeric','min:0'],'expected_due'=>['required','numeric','min:0'],
            'reason'=>['required','string','min:5','max:120'],'confirm'=>['required','accepted']]);
        $value=$this->cents($d['amount']);
        DB::transaction(function()use($actor,$receipt,$d,$value){
            $lookup=DB::table('customer_payments')->where('id',$receipt)->first();abort_unless($lookup,404);
            $customer=DB::table('am_customer_master')->where('id',$lookup->customer_id)->lockForUpdate()->first();
            if(!$customer)$this->fail('Customer Master missing.');
            $p=DB::table('customer_payments')->where('id',$receipt)->lockForUpdate()->first();
            if(!$p||(int)$p->customer_id!==(int)$customer->id)$this->fail('Receipt changed. Reopen and retry.');
            $available=$this->available($p);
            if($this->cents($p->allocated_amount)!==$this->cents($d['expected_allocated']))
                $this->fail('Receipt allocation changed. Reopen and retry; duplicate submission prevented.');
            if($value<=0||$value>$available)$this->fail('Amount exceeds available receipt credit.');
            $i=DB::table('invoices')->where('id',$d['invoice_id'])->lockForUpdate()->first();
            if(!$i||(int)$i->customer_id!==(int)$p->customer_id||
                ($p->job_card_id&&(int)$p->job_card_id!==(int)$i->job_card_id)||
                !in_array((string)$i->status,['issued','part_paid'],true)||
                DB::table('invoice_credit_notes')->where('invoice_id',$i->id)->exists())
                $this->fail('Select an active outstanding invoice of the same customer and, if specified, the original Job Card.');
            if(DB::table('customer_ledger')->where('invoice_id',$i->id)->where('customer_id','<>',$p->customer_id)->exists())
                $this->fail('Invoice ledger contains a different customer. Finance review required.');
            $grand=$this->cents($i->grand_total);
            $paid=$this->cents(DB::table('customer_payment_allocations')->where('invoice_id',$i->id)->where('status','posted')->whereNull('reversed_at')->sum('amount'));
            $due=$grand-$paid;
            $net=$this->cents(DB::table('customer_ledger')->where('invoice_id',$i->id)->sum('debit'))-
                $this->cents(DB::table('customer_ledger')->where('invoice_id',$i->id)->sum('credit'));
            if($grand<=0||$due<=0||$paid!==$this->cents($i->paid_amount)||$paid!==$this->cents($i->paid_total)||
                $due!==$this->cents($i->balance_due)||$due!==$this->cents($i->balance_total)||$net!==$due)
                $this->fail('Invoice ledger / allocation balance mismatch. Finance review required.');
            if($due!==$this->cents($d['expected_due']))$this->fail('Invoice outstanding changed. Reopen and retry.');
            if($value>$due)$this->fail('Amount exceeds invoice outstanding.');
            $at=now('Asia/Kolkata');
            $id=DB::table('customer_payment_allocations')->insertGetId(['payment_id'=>$receipt,'invoice_id'=>$i->id,'amount'=>$value/100,'status'=>'posted','created_at'=>$at]);
            // Reclassify existing customer credit; never post another receipt or cash movement.
            $base=['customer_id'=>$p->customer_id,'payment_id'=>$receipt,'amount'=>$value/100,'reference_id'=>$id,
                'reference_no'=>$p->receipt_no,'customer_name'=>$customer->name,'customer_email'=>$customer->email??null,
                'note'=>'Receipt matching: '.trim($d['reason']),'narration'=>mb_substr('Matched by '.($actor->name??'Admin').' · '.$d['reason'],0,255),
                'entry_date'=>$at->toDateString(),'created_at'=>$at];
            DB::table('customer_ledger')->insert($base+['invoice_id'=>null,'job_card_id'=>$p->job_card_id,'vehicle_id'=>$p->vehicle_id,'entry_type'=>'DEBIT','reference_type'=>'RECEIPT_MATCH_OUT','debit'=>$value/100,'credit'=>0]);
            DB::table('customer_ledger')->insert($base+['invoice_id'=>$i->id,'job_card_id'=>$i->job_card_id,'vehicle_id'=>$i->vehicle_id,'entry_type'=>'CREDIT','reference_type'=>'RECEIPT_MATCH_IN','debit'=>0,'credit'=>$value/100]);
            DB::table('customer_payments')->where('id',$receipt)->update(['allocated_amount'=>($this->cents($p->allocated_amount)+$value)/100]);
            DB::table('invoices')->where('id',$i->id)->update(['paid_amount'=>($paid+$value)/100,'paid_total'=>($paid+$value)/100,
                'balance_due'=>($due-$value)/100,'balance_total'=>($due-$value)/100,'status'=>$due===$value?'paid':'part_paid']);
            $fresh=DB::table('customer_payments')->where('id',$receipt)->first();
            $before=(array)$p;$before['allocated_amount']=$fresh->allocated_amount;
            if((array)$fresh!==$before||$this->available($fresh)!==$available-$value)
                throw new \RuntimeException('Receipt reconciliation failed; rolled back.');
            $afterNet=$this->cents(DB::table('customer_ledger')->where('invoice_id',$i->id)->sum('debit'))-
                $this->cents(DB::table('customer_ledger')->where('invoice_id',$i->id)->sum('credit'));
            if($afterNet!==$due-$value)throw new \RuntimeException('Invoice reconciliation failed; rolled back.');
        },3);
        return redirect()->route('erp.money-receipts.reconcile',$receipt)->with('success','Existing receipt matched. Invoice outstanding updated; no new receipt or cash entry.');
    }
}

<?php
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use App\Services\ExpenseRecoveryLedger as L;
use App\Services\ExpenseCategoryMasterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdminCustomerExpenseRecoveryController extends Controller {
    private function actor(Request $r): ErpAuthUser {
        $u=$r->user();abort_unless($u instanceof ErpAuthUser && $u->active && $u->isAdmin() && in_array(strtolower(trim((string)$u->role)),['admin','owner'],true),403);return $u;
    }
    private function fail(string $field,string $msg): never {throw ValidationException::withMessages([$field=>$msg]);}
    public function index(Request $r) {
        $this->actor($r);
        $filters=$r->validate(['q'=>'nullable|string|max:160','expense'=>'nullable|integer|min:1']);
        $q=trim((string)($filters['q']??''));
        $selected=(int)($filters['expense']??0);
        $paid=L::directPayments()->select('source_id')->selectRaw('SUM(amount) as direct_paid')->groupBy('source_id');
        $expenses=DB::table('workshop_expenses as e')->joinSub($paid,'p','p.source_id','=','e.id')->leftJoinSub(L::netQuery(),'rec','rec.expense_id','=','e.id')
            ->where('e.record_status','ACTIVE')->where('e.gst_amount',0)->where('e.gst_percent',0)
            ->whereRaw('LEAST(e.total_amount,e.taxable_amount,e.paid_amount,p.direct_paid)>COALESCE(rec.recovery_credit,0)')
            ->select('e.id','e.expense_no','e.expense_date','e.expense_category','e.description','e.payee_name','e.paid_amount')
            ->selectRaw('LEAST(e.total_amount,e.taxable_amount,e.paid_amount,p.direct_paid)-COALESCE(rec.recovery_credit,0) as available');
        if($selected)$expenses->where('e.id',$selected);
        elseif($q!=='')$expenses->where(function($w)use($q){foreach(['e.expense_no','e.expense_category','e.description','e.payee_name','e.expense_reference'] as $col)$w->orWhere($col,'like','%'.$q.'%');});
        $expenses=$expenses->orderByDesc('e.expense_date')->orderByDesc('e.id')->limit(100)->get();
        $customers=DB::table('am_customer_master')->orderBy('name')->get(['id','name','customer_code','phone']);
        $labels=ExpenseCategoryMasterService::labels();
        $journals=DB::table('customer_expense_recovery_vouchers')->orderByDesc('id')->paginate(50)->appends($filters);
        $key=(string)Str::uuid();
        return view('customer-journals.expense-recovery',compact('expenses','customers','labels','journals','key','q','selected'));
    }
    private function customerEntry(object $j,object $c,bool $reverse=false): void {
        $note=mb_substr($reverse?'Reverse '.$j->voucher_no.' · '.$j->reversal_reason:$j->narration.' · '.$j->expense_no,0,255);
        DB::table('customer_ledger')->insert([
            'customer_id'=>$c->id,'customer_name'=>mb_substr($c->name,0,150),'customer_email'=>mb_substr((string)($c->email??''),0,150),
            'invoice_id'=>null,'payment_id'=>null,'job_card_id'=>null,'vehicle_id'=>null,'entry_type'=>$reverse?'CREDIT':'DEBIT','amount'=>$j->amount,
            'debit'=>$reverse?0:$j->amount,'credit'=>$reverse?$j->amount:0,'reference_type'=>$reverse?'EXPENSE_RECOVERY_REVERSAL':'EXPENSE_RECOVERY',
            'reference_id'=>$j->id,'reference_no'=>$reverse?$j->reversal_no:$j->voucher_no,'note'=>$note,'narration'=>$note,'entry_date'=>$reverse?$j->reversal_date:$j->entry_date,'created_at'=>now()
        ]);
    }
    private function expenseEntry(object $j,bool $reverse=false): void {
        $expenseCredit=L::cents($j->expense_credit??$j->amount);
        $margin=L::cents($j->recovery_margin??0);
        $date=$reverse?$j->reversal_date:$j->entry_date;
        $ref=$reverse?$j->reversal_no:$j->voucher_no;
        DB::table('expense_recovery_ledger')->insert([
            'journal_id'=>$j->id,'expense_id'=>$j->expense_id,'expense_category'=>$j->expense_category,'expense_against'=>$j->expense_against,
            'entry_type'=>$reverse?'DEBIT':'CREDIT','entry_date'=>$date,'reference_no'=>$ref,
            'debit'=>$reverse?L::money($expenseCredit):'0.00','credit'=>$reverse?'0.00':L::money($expenseCredit),'created_at'=>now()
        ]);
        if($margin>0)DB::table('expense_recovery_ledger')->insert([
            'journal_id'=>$j->id,'expense_id'=>$j->expense_id,'expense_category'=>'RECOVERY_MARGIN','expense_against'=>'OTHER_INCOME',
            'entry_type'=>$reverse?'MARGIN_DEBIT':'MARGIN_CREDIT','entry_date'=>$date,'reference_no'=>$ref,
            'debit'=>$reverse?L::money($margin):'0.00','credit'=>$reverse?'0.00':L::money($margin),'created_at'=>now()
        ]);
    }
    public function store(Request $r) {
        $u=$this->actor($r);
        $d=$r->validate(['customer_id'=>'required|integer|min:1','expense_id'=>'required|integer|min:1','entry_date'=>'required|date_format:Y-m-d','amount'=>'required|numeric|decimal:0,2|min:0.01|max:999999999.99','narration'=>'required|string|min:8|max:1000','tax_review_note'=>'required|string|min:8|max:1000','request_key'=>'required|uuid','confirm_review'=>'accepted']);
        if($d['entry_date']>now('Asia/Kolkata')->toDateString())$this->fail('entry_date','Future date not allowed.');
        $id=DB::transaction(function()use($d,$u){
            $e=DB::table('workshop_expenses')->where('id',$d['expense_id'])->lockForUpdate()->first();
            if(!$e)$this->fail('expense_id','Expense Voucher not found.');
            $c=DB::table('am_customer_master')->where('id',$d['customer_id'])->lockForUpdate()->first();
            if(!$c)$this->fail('customer_id','Select a valid Customer Account.');
            $v=L::cents($d['amount']);
            $existing=DB::table('customer_expense_recovery_vouchers')->where('request_key',$d['request_key'])->first();
            if($existing){
                if((int)$existing->expense_id!==(int)$e->id||(int)$existing->customer_id!==(int)$c->id||L::cents($existing->amount)!==$v||$existing->entry_date!==$d['entry_date']||$existing->narration!==$d['narration']||$existing->tax_review_note!==$d['tax_review_note'])$this->fail('request_key','Request already used. Reload for another journal.');
                return $existing->id;
            }
            if($e->record_status!=='ACTIVE'||L::cents($e->gst_amount)!==0||L::cents($e->gst_percent)!==0||!$e->expense_no)$this->fail('expense_id','Select an active, paid Expense Voucher with no recorded GST. Tax-bearing expenses need separate review.');
            if($d['entry_date']<$e->expense_date)$this->fail('entry_date','Journal date cannot precede the original expense.');
            if((int)$e->job_card_id>0){
                if(!Schema::hasColumn('job_cards','customer_id'))$this->fail('customer_id','Job Card customer link cannot be verified.');
                $jobCustomer=DB::table('job_cards')->where('id',$e->job_card_id)->value('customer_id');
                if((int)$jobCustomer!==(int)$c->id)$this->fail('customer_id','Recovery customer must match the original linked Job Card.');
            }
            $direct=L::cents(L::directPayments()->where('source_id',$e->id)->whereDate('payment_date','<=',$d['entry_date'])->sum('amount'));
            $prior=L::activeCents($e->id);
            if(L::netForExpense($e->id)!==$prior)$this->fail('expense_id','Expense recovery ledger mismatch. Reconcile first.');
            $available=min(L::cents($e->taxable_amount),L::cents($e->total_amount),L::cents($e->paid_amount),$direct)-$prior;
            if($v<=0)$this->fail('amount','Recovery amount must be greater than zero.');
            $expenseCredit=min($v,max(0,$available));
            $recoveryMargin=$v-$expenseCredit;
            $labels=ExpenseCategoryMasterService::labels();
            $id=DB::table('customer_expense_recovery_vouchers')->insertGetId([
                'voucher_no'=>'JVE-'.strtoupper(bin2hex(random_bytes(8))),'request_key'=>$d['request_key'],'entry_date'=>$d['entry_date'],
                'expense_id'=>$e->id,'expense_no'=>$e->expense_no,'expense_category'=>$e->expense_category,'expense_label'=>$labels[$e->expense_category]??str_replace('_',' ',$e->expense_category),
                'expense_against'=>$e->expense_against??'REFERENCE','customer_id'=>$c->id,'customer_name'=>$c->name,'amount'=>L::money($v),'expense_credit'=>L::money($expenseCredit),'recovery_margin'=>L::money($recoveryMargin),'narration'=>$d['narration'],
                'tax_review_note'=>$d['tax_review_note'],'status'=>'POSTED','created_by'=>(string)($u->name??$u->id),'created_at'=>now(),'updated_at'=>now()
            ]);
            $j=DB::table('customer_expense_recovery_vouchers')->where('id',$id)->first();
            $this->customerEntry($j,$c);$this->expenseEntry($j);
            if(L::netForExpense($e->id)!==L::activeCents($e->id))throw new \RuntimeException('Recovery not balanced');
            return $id;
        },3);
        return redirect()->route('erp.customer-journals.expense-recovery.index')->with('success','Customer debit posted. Original expense credit and any excess Recovery Margin / Other Income credit were posted separately. No sales invoice or cash movement.');
    }
    public function reverse(Request $r,int $journal) {
        $u=$this->actor($r);$d=$r->validate(['reason'=>'required|string|min:8|max:1000']);
        DB::transaction(function()use($journal,$u,$d){
            $p=DB::table('customer_expense_recovery_vouchers')->where('id',$journal)->first();abort_unless($p,404);
            $e=DB::table('workshop_expenses')->where('id',$p->expense_id)->lockForUpdate()->first();
            $j=DB::table('customer_expense_recovery_vouchers')->where('id',$journal)->lockForUpdate()->first();
            if(!$e||!$j||$j->status!=='POSTED')$this->fail('reason','Original journal is missing or already reversed.');
            $c=DB::table('am_customer_master')->where('id',$j->customer_id)->lockForUpdate()->first();
            if(!$c)$this->fail('reason','Customer master missing.');
            $dr=DB::table('customer_ledger')->where('reference_type','EXPENSE_RECOVERY')->where('reference_id',$journal)->lockForUpdate()->get();
            $cr=DB::table('expense_recovery_ledger')->where('journal_id',$journal)->whereIn('entry_type',['CREDIT','MARGIN_CREDIT'])->lockForUpdate()->get();
            $expenseCredit=L::cents($j->expense_credit??$j->amount);
            $margin=L::cents($j->recovery_margin??0);
            $expenseLine=$cr->firstWhere('entry_type','CREDIT');
            $marginLine=$cr->firstWhere('entry_type','MARGIN_CREDIT');
            if($dr->count()!==1||!$expenseLine||(int)$dr[0]->customer_id!==(int)$c->id||$dr[0]->invoice_id!==null||$dr[0]->payment_id!==null||
                $dr[0]->entry_type!=='DEBIT'||$dr[0]->reference_no!==$j->voucher_no||L::cents($dr[0]->debit)!==L::cents($j->amount)||L::cents($dr[0]->credit)!==0||
                (int)$expenseLine->expense_id!==(int)$e->id||$expenseLine->expense_category!==$j->expense_category||
                L::cents($expenseLine->credit)!==$expenseCredit||L::cents($expenseLine->debit)!==0||
                ($margin>0&&(!$marginLine||L::cents($marginLine->credit)!==$margin))||($margin===0&&$marginLine)||
                L::netForExpense($e->id)!==L::activeCents($e->id))$this->fail('reason','Ledger mismatch; reversal blocked.');
            $j->reversal_no='JVER-'.strtoupper(bin2hex(random_bytes(8)));$j->reversal_date=now('Asia/Kolkata')->toDateString();$j->reversal_reason=$d['reason'];
            $this->customerEntry($j,$c,true);$this->expenseEntry($j,true);
            DB::table('customer_expense_recovery_vouchers')->where('id',$journal)->update(['status'=>'REVERSED','reversal_no'=>$j->reversal_no,'reversal_date'=>$j->reversal_date,'reversal_reason'=>$d['reason'],'reversed_by'=>(string)($u->name??$u->id),'updated_at'=>now()]);
            if(L::netForExpense($e->id)!==L::activeCents($e->id))throw new \RuntimeException('Recovery reversal not balanced');
        },3);
        return redirect()->route('erp.customer-journals.expense-recovery.index')->with('success','Reversed both customer and expense entries. No cash refunded.');
    }
    public function print(Request $r,int $journal) {
        $this->actor($r);$j=DB::table('customer_expense_recovery_vouchers')->where('id',$journal)->first();abort_unless($j,404);
        return view('customer-journals.expense-recovery-print',compact('j'));
    }
}

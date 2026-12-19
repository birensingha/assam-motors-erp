<?php
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdminCustomerJournalVoucherController extends Controller
{
    private function actor(Request $r): ErpAuthUser {
        $u=$r->user();
        abort_unless($u instanceof ErpAuthUser && $u->active && $u->isAdmin() && in_array(strtolower(trim((string)$u->role)),['admin','owner'],true),403);
        return $u;
    }
    private function fail(string $field,string $msg): never {throw ValidationException::withMessages([$field=>$msg]);}
    public function index(Request $r) {
        $this->actor($r);
        $customers=DB::table('am_customer_master')->orderBy('name')->get(['id','name','customer_code','phone']);
        $journals=DB::table('customer_journal_vouchers')->orderByDesc('id')->paginate(50);
        $key=(string)Str::uuid();
        return view('customer-journals.index',compact('customers','journals','key'));
    }
    private function cents($value): int {return (int)round((float)$value*100);}
    private function entry(object $j,object $c,bool $debit,bool $reverse=false): array {
        $amount=$j->amount;
        $ref=$reverse?$j->reversal_no:$j->voucher_no;
        $note=mb_substr(($reverse?'Reversal of '.$j->voucher_no.' · '.$j->reversal_reason:$j->narration),0,255);
        return ['customer_id'=>$c->id,'customer_name'=>$c->name,'customer_email'=>$c->email,
         'invoice_id'=>null,'payment_id'=>null,'job_card_id'=>null,'vehicle_id'=>null,
         'entry_type'=>$debit?'DEBIT':'CREDIT','amount'=>$amount,'debit'=>$debit?$amount:0,'credit'=>$debit?0:$amount,
         'reference_type'=>$reverse?'CUSTOMER_JOURNAL_REVERSAL':'CUSTOMER_JOURNAL','reference_id'=>$j->id,
         'reference_no'=>$ref,'note'=>$note,'narration'=>$note,'entry_date'=>$reverse?$j->reversal_date:$j->entry_date,'created_at'=>now()];
    }
    public function store(Request $r) {
        $u=$this->actor($r);
        $d=$r->validate(['debit_customer_id'=>'required|integer|min:1','credit_customer_id'=>'required|integer|min:1|different:debit_customer_id','entry_date'=>'required|date_format:Y-m-d','amount'=>'required|numeric|min:0.01|max:999999999.99|decimal:0,2','narration'=>'required|string|min:8|max:1000','request_key'=>'required|uuid','confirm_on_account'=>'accepted']);
        if($d['entry_date']>now('Asia/Kolkata')->toDateString())$this->fail('entry_date','Future date not allowed.');
        DB::transaction(function()use($d,$u){
            $customers=DB::table('am_customer_master')->whereIn('id',[$d['debit_customer_id'],$d['credit_customer_id']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $dr=$customers->get($d['debit_customer_id']);$cr=$customers->get($d['credit_customer_id']);
            if(!$dr||!$cr)$this->fail('debit_customer_id','Select two existing customer master accounts.');
            $existing=DB::table('customer_journal_vouchers')->where('request_key',$d['request_key'])->first();
            if($existing){
                if((int)$existing->debit_customer_id!==(int)$dr->id||(int)$existing->credit_customer_id!==(int)$cr->id||$this->cents($existing->amount)!==$this->cents($d['amount'])||$existing->entry_date!==$d['entry_date']||$existing->narration!==$d['narration'])$this->fail('request_key','Request already used; reload for another voucher.');
                return;
            }
            $id=DB::table('customer_journal_vouchers')->insertGetId([
                'voucher_no'=>'JV-'.strtoupper(bin2hex(random_bytes(8))),'request_key'=>$d['request_key'],'entry_date'=>$d['entry_date'],
                'debit_customer_id'=>$dr->id,'credit_customer_id'=>$cr->id,'debit_name'=>$dr->name,'credit_name'=>$cr->name,
                'amount'=>number_format($this->cents($d['amount'])/100,2,'.',''),'narration'=>$d['narration'],'status'=>'POSTED',
                'created_by'=>(string)($u->name??$u->id),'created_at'=>now(),'updated_at'=>now()]);
            $j=DB::table('customer_journal_vouchers')->where('id',$id)->first();
            DB::table('customer_ledger')->insert([$this->entry($j,$dr,true),$this->entry($j,$cr,false)]);
        },3);
        return redirect()->route('erp.customer-journals.index')->with('success','Balanced customer journal posted ON ACCOUNT. No invoice allocation or cash movement.');
    }
    public function reverse(Request $r,int $journal) {
        $u=$this->actor($r);$d=$r->validate(['reason'=>'required|string|min:8|max:1000']);
        DB::transaction(function()use($journal,$u,$d){
            $j=DB::table('customer_journal_vouchers')->where('id',$journal)->lockForUpdate()->first();abort_unless($j,404);
            if($j->status!=='POSTED')$this->fail('reason','Journal already reversed.');
            $rows=DB::table('customer_ledger')->where('reference_type','CUSTOMER_JOURNAL')->where('reference_id',$journal)->lockForUpdate()->get();
            if($rows->count()!==2||$rows->contains(fn($x)=>$x->invoice_id!==null||$x->payment_id!==null))$this->fail('reason','Journal ledger changed; reconcile before reversal.');
            $dr=$rows->first(fn($x)=>(int)$x->customer_id===(int)$j->debit_customer_id&&$x->entry_type==='DEBIT');
            $cr=$rows->first(fn($x)=>(int)$x->customer_id===(int)$j->credit_customer_id&&$x->entry_type==='CREDIT');
            if(!$dr||!$cr||$this->cents($dr->debit)!==$this->cents($j->amount)||$this->cents($cr->credit)!==$this->cents($j->amount)||$this->cents($dr->credit)!==0||$this->cents($cr->debit)!==0)$this->fail('reason','Journal ledger mismatch.');
            $customers=DB::table('am_customer_master')->whereIn('id',[$j->debit_customer_id,$j->credit_customer_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if($customers->count()!==2)$this->fail('reason','Customer master missing.');
            $j->reversal_no='JVR-'.strtoupper(bin2hex(random_bytes(8)));$j->reversal_date=now('Asia/Kolkata')->toDateString();$j->reversal_reason=$d['reason'];
            DB::table('customer_ledger')->insert([$this->entry($j,$customers->get($j->debit_customer_id),false,true),$this->entry($j,$customers->get($j->credit_customer_id),true,true)]);
            DB::table('customer_journal_vouchers')->where('id',$journal)->update(['status'=>'REVERSED','reversal_no'=>$j->reversal_no,'reversal_date'=>$j->reversal_date,'reversal_reason'=>$d['reason'],'reversed_by'=>(string)($u->name??$u->id),'updated_at'=>now()]);
        },3);
        return redirect()->route('erp.customer-journals.index')->with('success','Journal reversed with matching debit and credit. Original retained.');
    }
    public function print(Request $r,int $journal) {
        $this->actor($r);$j=DB::table('customer_journal_vouchers')->where('id',$journal)->first();abort_unless($j,404);
        return view('customer-journals.print',compact('j'));
    }
}

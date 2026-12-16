<?php
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdminCustomerJournalMatchController extends Controller {
 private function actor(Request $r): ErpAuthUser {
  $u=$r->user();abort_unless($u instanceof ErpAuthUser&&$u->active&&$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true),403);return $u;
 }
 private function fail(string $s): never {throw ValidationException::withMessages(['amount'=>$s]);}
 private function cents($x): int {return (int)round((float)$x*100);}
 private function active(int $j): int {return $this->cents(DB::table('customer_journal_allocations')->where('journal_id',$j)->where('status','POSTED')->sum('amount'));}
 private function invoiceState(object $i): array {
  if(!in_array($i->status,['issued','part_paid','paid'],true)||DB::table('invoice_credit_notes')->where('invoice_id',$i->id)->exists())$this->fail('Select an active invoice.');
  $rows=DB::table('customer_ledger')->where('invoice_id',$i->id);
  if((clone $rows)->where('customer_id','<>',$i->customer_id)->exists())$this->fail('Invoice customer mismatch.');
  $paid=$this->cents(DB::table('customer_payment_allocations')->where('invoice_id',$i->id)->where('status','posted')->whereNull('reversed_at')->sum('amount'))+
        $this->cents(DB::table('customer_journal_allocations')->where('invoice_id',$i->id)->where('status','POSTED')->sum('amount'));
  $grand=$this->cents($i->grand_total);$due=$grand-$paid;
  $net=$this->cents((clone $rows)->sum('debit'))-$this->cents((clone $rows)->sum('credit'));
  if($grand<=0||$paid<0||$due<0||$net!==$due||$paid!==$this->cents($i->paid_amount)||$paid!==$this->cents($i->paid_total)||$due!==$this->cents($i->balance_due)||$due!==$this->cents($i->balance_total))$this->fail('Invoice / allocation / ledger mismatch; no adjustment saved.');
  return [$grand,$paid,$due];
 }
 private function setInvoice(object $i,int $grand,int $paid): void {
  $due=$grand-$paid;
  DB::table('invoices')->where('id',$i->id)->update(['paid_amount'=>$paid/100,'paid_total'=>$paid/100,'balance_due'=>$due/100,'balance_total'=>$due/100,'status'=>$due===0?'paid':($paid===0?'issued':'part_paid')]);
 }
 private function journal(int $id,bool $lock=false): object {
  $q=DB::table('customer_journal_vouchers')->where('id',$id);if($lock)$q->lockForUpdate();
  $j=$q->first();abort_unless($j,404);
  if($j->status!=='POSTED')$this->fail('Journal is not active.');
  $rows=DB::table('customer_ledger')->where('reference_type','CUSTOMER_JOURNAL')->where('reference_id',$id)->get();
  $cr=$rows->first(fn($l)=>(int)$l->customer_id===(int)$j->credit_customer_id&&$l->entry_type==='CREDIT');
  $dr=$rows->first(fn($l)=>(int)$l->customer_id===(int)$j->debit_customer_id&&$l->entry_type==='DEBIT');
  if($rows->count()!==2||!$cr||!$dr||$cr->invoice_id!==null||$dr->invoice_id!==null||$cr->payment_id!==null||$dr->payment_id!==null||$this->cents($cr->credit)!==$this->cents($j->amount)||$this->cents($dr->debit)!==$this->cents($j->amount)||$this->cents($cr->debit)!==0||$this->cents($dr->credit)!==0)$this->fail('Original journal ledger mismatch.');
  return $j;
 }
 public function show(Request $r,int $journal) {
  $this->actor($r);$j=$this->journal($journal);
  $available=($this->cents($j->amount)-$this->active($journal))/100;
  $invoices=DB::table('invoices')->where('customer_id',$j->credit_customer_id)->whereIn('status',['issued','part_paid'])->where('balance_due','>',0)->orderBy('invoice_date')->get();
  $allocations=DB::table('customer_journal_allocations as a')->join('invoices as i','i.id','=','a.invoice_id')->where('a.journal_id',$journal)->orderByDesc('a.id')->get(['a.*','i.invoice_no','i.balance_due']);
  return view('customer-journals.match',compact('j','available','invoices','allocations'));
 }
 private function pair(object $j,object $i,int $allocation,int $value,string $reason,bool $reverse=false): void {
  $customer=DB::table('am_customer_master')->where('id',$j->credit_customer_id)->first();if(!$customer)$this->fail('Customer master missing.');
  $at=now('Asia/Kolkata');$amt=$value/100;
  $base=['customer_id'=>$customer->id,'customer_name'=>$customer->name,'customer_email'=>$customer->email,'payment_id'=>null,'amount'=>$amt,'reference_no'=>$j->voucher_no,'reference_id'=>$allocation,'note'=>mb_substr($reason,0,255),'narration'=>mb_substr(($reverse?'Journal unmatch: ':'Journal match: ').$reason,0,255),'entry_date'=>$at->toDateString(),'created_at'=>$at];
  DB::table('customer_ledger')->insert([
   $base+['invoice_id'=>null,'job_card_id'=>null,'vehicle_id'=>null,'entry_type'=>$reverse?'CREDIT':'DEBIT','reference_type'=>$reverse?'JOURNAL_UNMATCH_OUT':'JOURNAL_MATCH_OUT','debit'=>$reverse?0:$amt,'credit'=>$reverse?$amt:0],
   $base+['invoice_id'=>$i->id,'job_card_id'=>$i->job_card_id,'vehicle_id'=>$i->vehicle_id,'entry_type'=>$reverse?'DEBIT':'CREDIT','reference_type'=>$reverse?'JOURNAL_UNMATCH_IN':'JOURNAL_MATCH_IN','debit'=>$reverse?$amt:0,'credit'=>$reverse?0:$amt]
  ]);
 }
 public function store(Request $r,int $journal) {
  $u=$this->actor($r);$d=$r->validate(['invoice_id'=>'required|integer|min:1','amount'=>'required|numeric|decimal:0,2|min:0.01|max:999999999.99','expected_available'=>'required|numeric|min:0','expected_due'=>'required|numeric|min:0','reason'=>'required|string|min:8|max:1000']);
  DB::transaction(function()use($journal,$d,$u){
   $j=$this->journal($journal,true);
   $available=$this->cents($j->amount)-$this->active($journal);
   $i=DB::table('invoices')->where('id',$d['invoice_id'])->lockForUpdate()->first();
   if(!$i||(int)$i->customer_id!==(int)$j->credit_customer_id)$this->fail('Invoice must belong to credited customer.');
   [$grand,$paid,$due]=$this->invoiceState($i);
   $value=$this->cents($d['amount']);
   if($available!==$this->cents($d['expected_available'])||$due!==$this->cents($d['expected_due'])||$value<=0||$value>$available||$value>$due)$this->fail('Outstanding or available journal credit changed. Reopen and select a valid amount.');
   $id=DB::table('customer_journal_allocations')->insertGetId(['journal_id'=>$j->id,'invoice_id'=>$i->id,'amount'=>$value/100,'status'=>'POSTED','reason'=>$d['reason'],'created_by'=>(string)($u->name??$u->id),'created_at'=>now(),'updated_at'=>now()]);
   $this->pair($j,$i,$id,$value,$d['reason']);$this->setInvoice($i,$grand,$paid+$value);
   $this->invoiceState(DB::table('invoices')->where('id',$i->id)->first());
  },3);
  return redirect()->route('erp.customer-journals.match',$journal)->with('success','Journal credit matched against invoice. No additional receipt or cash posted.');
 }
 public function unmatch(Request $r,int $journal,int $allocation) {
  $u=$this->actor($r);$d=$r->validate(['reason'=>'required|string|min:8|max:1000']);
  DB::transaction(function()use($journal,$allocation,$u,$d){
   $j=$this->journal($journal,true);
   $a=DB::table('customer_journal_allocations')->where('id',$allocation)->where('journal_id',$journal)->lockForUpdate()->first();abort_unless($a,404);
   if($a->status!=='POSTED')$this->fail('Already unmatched.');
   $i=DB::table('invoices')->where('id',$a->invoice_id)->lockForUpdate()->first();
   if(!$i||(int)$i->customer_id!==(int)$j->credit_customer_id)$this->fail('Invoice customer mismatch.');
   [$grand,$paid,$due]=$this->invoiceState($i);$value=$this->cents($a->amount);
   if($value<=0||$value>$paid)$this->fail('Invalid allocation.');
   $this->pair($j,$i,$a->id,$value,$d['reason'],true);
   DB::table('customer_journal_allocations')->where('id',$a->id)->update(['status'=>'REVERSED','reversed_at'=>now(),'reversed_by'=>(string)($u->name??$u->id),'reversal_reason'=>$d['reason'],'updated_at'=>now()]);
   $this->setInvoice($i,$grand,$paid-$value);$this->invoiceState(DB::table('invoices')->where('id',$i->id)->first());
  },3);
  return redirect()->route('erp.customer-journals.match',$journal)->with('success','Allocation reversed; journal credit is available again.');
 }
}

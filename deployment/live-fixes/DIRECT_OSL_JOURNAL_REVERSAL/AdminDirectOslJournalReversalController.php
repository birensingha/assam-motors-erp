<?php
declare(strict_types=1);
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class AdminDirectOslJournalReversalController extends Controller
{
    private const AUDIT='direct_osl_recovery_adjustments';
    private function actor(Request $r): ErpAuthUser {
        $u=$r->user();
        abort_unless($u instanceof ErpAuthUser && $u->active && $u->isAdmin() && in_array(strtolower(trim((string)$u->role)),['admin','owner'],true),403);
        return $u;
    }
    private function ensure(bool $ok,string $message):void{
        if(!$ok)throw ValidationException::withMessages(['invoice'=>$message]);
    }
    private function cents($x):int{return (int)round((float)$x*100);}
    private function ready():void{
        foreach(['invoices','customer_ledger','direct_invoice_requests','direct_osl_invoice_details','direct_osl_invoice_lines','invoice_credit_notes','customer_payments','customer_payment_allocations','customer_journal_allocations','workshop_purchases',self::AUDIT] as $t){
            $engine=DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);
            $this->ensure($engine!==null && strtoupper((string)$engine->engine)==='INNODB','Accounting storage unavailable: '.$t);
        }
        foreach(['invoices','customer_ledger',self::AUDIT] as $t)
            $this->ensure(DB::select('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?',[$t])===[],'Unreviewed accounting trigger.');
    }
    public function index(Request $r){
        $this->actor($r);
        $q=trim((string)$r->query('q',''));
        $invoices=DB::table('invoices as i')->whereNull('i.job_card_id')->whereNull('i.original_job_card_id')->whereNull('i.vehicle_id')
            ->whereExists(fn($s)=>$s->selectRaw('1')->from('direct_invoice_requests as d')->whereColumn('d.invoice_id','i.id')->where('d.source_kind','DIRECT_OSL'));
        if($q!=='')$invoices->where(fn($s)=>$s->where('i.invoice_no','like','%'.$q.'%')->orWhere('i.customer_name','like','%'.$q.'%')->orWhere('i.vehicle_reg_no','like','%'.$q.'%'));
        $rows=$invoices->orderByDesc('i.id')->paginate(30,['i.id','i.invoice_no','i.customer_name','i.vehicle_reg_no','i.invoice_date','i.status','i.grand_total','i.paid_amount','i.balance_due'])->withQueryString();
        return view('customer-journals.direct-osl-index',compact('rows','q'));
    }
    private function source(int $id):object{
        $s=DB::table('direct_invoice_requests')->where('invoice_id',$id)->get();
        $this->ensure($s->count()===1 && $s->first()->source_kind==='DIRECT_OSL','Not an unambiguous Direct OSL invoice.');
        return $s->first();
    }
    public function show(Request $r,int $invoice){
        $this->actor($r);$this->source($invoice);
        $i=DB::table('invoices')->where('id',$invoice)->whereNull('job_card_id')->whereNull('original_job_card_id')->whereNull('vehicle_id')->first();abort_unless($i,404);
        $missingVehicle=!DB::table('direct_osl_invoice_details')->where('invoice_id',$invoice)->exists();
        $missingLines=!DB::table('direct_osl_invoice_lines')->where('invoice_id',$invoice)->exists();
        $a=DB::table(self::AUDIT)->where('invoice_id',$invoice)->first();
        $ledger=DB::table('customer_ledger')->where('invoice_id',$invoice)->orderBy('id')->get();
        $canPost=!$a && $missingVehicle && $missingLines && $i->status==='issued' && $this->cents($i->paid_amount)===0 && $this->cents($i->balance_due)===$this->cents($i->grand_total);
        return view('customer-journals.direct-osl-show',compact('i','a','ledger','missingVehicle','missingLines','canPost'));
    }
    public function store(Request $r,int $invoice){
        $actor=$this->actor($r);
        $d=$r->validate(['invoice_no'=>'required|string|max:60','expected_due'=>'required|numeric|decimal:0,2|min:0.01','reason'=>'required|string|min:20|max:140','confirm_erroneous_sale'=>'accepted','confirm_tax_review'=>'accepted']);
        $this->ready();
        DB::transaction(function()use($invoice,$actor,$d){
            $i=DB::table('invoices')->where('id',$invoice)->lockForUpdate()->first();
            $this->ensure($i!==null && $i->invoice_no===$d['invoice_no'],'Invoice identity changed.');
            $this->ensure($i->job_card_id===null && $i->original_job_card_id===null && $i->vehicle_id===null,'Only Direct OSL without Job Card is eligible.');
            $source=$this->source($invoice);
            $this->ensure(!DB::table(self::AUDIT)->where('invoice_id',$invoice)->exists(),'Already internally reversed. Open the existing reversal record.');
            $total=$this->cents($i->grand_total);$taxable=$this->cents($i->subtotal);$gst=$this->cents($i->gst_total);$round=$this->cents($i->round_off);
            $this->ensure($total>0 && $total===$this->cents($d['expected_due']) && $taxable>0 && $gst>=0 && $taxable===$this->cents($i->labour_total) && $this->cents($i->parts_total)===0 && $gst===$this->cents($i->tax_total) && $taxable+$gst===$this->cents($i->pre_round_total) && $taxable+$gst+$round===$total,'Invoice totals changed or do not reconcile.');
            $this->ensure($i->status==='issued' && $this->cents($i->paid_amount)===0 && $this->cents($i->paid_total)===0 && $this->cents($i->balance_due)===$total && $this->cents($i->balance_total)===$total,'Only wholly unpaid, unadjusted invoices qualify.');
            foreach(['direct_osl_invoice_details','direct_osl_invoice_lines','invoice_credit_notes','customer_payments','customer_payment_allocations','customer_journal_allocations'] as $t){
                $this->ensure(Schema::hasColumn($t,'invoice_id') && !DB::table($t)->where('invoice_id',$invoice)->exists(),'Linked data exists in '.$t.'. Use the normal Credit Note or Finance correction.');
            }
            $this->ensure(Schema::hasColumn('workshop_purchases','direct_osl_invoice_id') && !DB::table('workshop_purchases')->where('direct_osl_invoice_id',$invoice)->exists(),'Linked purchase requires Finance review.');
            $cols=DB::select("SELECT TABLE_NAME AS t,COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('invoice_id','direct_osl_invoice_id','original_invoice_id','source_invoice_id','against_invoice_id','sales_invoice_id','allocated_invoice_id')");
            $allowed=['invoices','customer_ledger','direct_invoice_requests','direct_osl_invoice_details','direct_osl_invoice_lines','invoice_credit_notes','customer_payments','customer_payment_allocations','customer_journal_allocations','workshop_purchases',self::AUDIT];
            foreach($cols as $col)if(!in_array($col->t,$allowed,true))$this->ensure(!DB::table($col->t)->where($col->c,$invoice)->exists(),'Unreviewed reference in '.$col->t);
            $rows=DB::table('customer_ledger')->where('invoice_id',$invoice)->lockForUpdate()->get();
            $e=$rows->first();
            $this->ensure($rows->count()===1 && $e!==null && $e->reference_type==='INVOICE' && (int)$e->reference_id===$invoice && $e->reference_no===$i->invoice_no && (int)$e->customer_id===(int)$i->customer_id && strtoupper($e->entry_type)==='DEBIT' && $e->payment_id===null && $e->job_card_id===null && $e->vehicle_id===null && $this->cents($e->amount)===$total && $this->cents($e->debit)===$total && $this->cents($e->credit)===0,'Original ledger debit mismatch.');
            $now=now('Asia/Kolkata');$ref='OSLJV-'.$now->format('Y').'-'.str_pad((string)$invoice,8,'0',STR_PAD_LEFT);
            $this->ensure(!DB::table('customer_ledger')->where('reference_no',$ref)->exists(),'Journal reference exists.');
            $reason=trim($d['reason']);
            $snapshot=json_encode(['invoice'=>(array)$i,'original_debit'=>(array)$e,'source'=>(array)$source,'missing'=>['vehicle_snapshot','service_lines'],'tax_note'=>'No GST credit note; tax review pending','journal_preview'=>['debit_control'=>'Direct OSL Recovery Clearing (internal control only)','credit_customer_id'=>$i->customer_id,'amount'=>$i->grand_total],'posted_by_user_id'=>$actor->id],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
            $dir=storage_path('app/direct-osl-recovery-private');$old=umask(0077);
            try{
                if(!is_dir($dir))$this->ensure(mkdir($dir,0700,true),'Backup directory failed.');
                $this->ensure(!is_link($dir) && (fileperms($dir)&0077)===0,'Backup directory not private.');
                $file=$dir.'/journal-'.$invoice.'-'.bin2hex(random_bytes(8)).'.json';
                $h=fopen($file,'xb');$this->ensure($h!==false,'Backup open failed.');
                try{$this->ensure(fwrite($h,$snapshot)===strlen($snapshot) && fflush($h),'Backup write failed.');}finally{fclose($h);}
                $this->ensure(hash_file('sha256',$file)===hash('sha256',$snapshot),'Backup checksum mismatch.');
            }finally{umask($old);}
            $rid=DB::table(self::AUDIT)->insertGetId(['invoice_id'=>$invoice,'reference_no'=>$ref,'customer_id'=>$i->customer_id,'amount'=>$i->grand_total,'original_taxable'=>$i->subtotal,'original_gst'=>$i->gst_total,'original_round_off'=>$i->round_off,'tax_review_status'=>'PENDING','reason'=>$reason,'operation_origin'=>'Journal Voucher internal subledger adjustment; user ID '.$actor->id,'original_snapshot'=>$snapshot,'backup_sha256'=>hash('sha256',$snapshot),'entry_date'=>$now->toDateString(),'created_at'=>$now]);
            DB::table('customer_ledger')->insert(['customer_id'=>$i->customer_id,'customer_name'=>$i->customer_name,'customer_email'=>$i->customer_email,'invoice_id'=>$invoice,'payment_id'=>null,'job_card_id'=>null,'vehicle_id'=>null,'entry_type'=>'CREDIT','amount'=>$i->grand_total,'debit'=>0,'credit'=>$i->grand_total,'reference_type'=>'OSL_RECOVERY','reference_id'=>$rid,'reference_no'=>$ref,'note'=>$reason,'narration'=>'Internal journal reversal against '.$i->invoice_no.'; GST review pending','entry_date'=>$now->toDateString(),'created_at'=>$now]);
            $this->ensure(DB::table('invoices')->where('id',$invoice)->where('status','issued')->update(['status'=>'reversed','returned_at'=>$now,'return_reason'=>$reason,'balance_due'=>0,'balance_total'=>0])===1,'Invoice update failed.');
            $this->ensure(DB::table('customer_ledger')->where('invoice_id',$invoice)->count()===2 && $this->cents(DB::table('customer_ledger')->where('invoice_id',$invoice)->sum('debit'))===$total && $this->cents(DB::table('customer_ledger')->where('invoice_id',$invoice)->sum('credit'))===$total,'Ledger postcondition failed.');
        },3);
        return redirect()->route('erp.customer-journals.direct-osl.show',$invoice)->with('success','Internal reversal posted. Customer outstanding zero; GST and general-ledger review pending.');
    }
}

<?php
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

final class AdminCustomerChargeTransferController extends Controller
{
    private function admin(Request $r): ErpAuthUser {
        $u=$r->user();
        abort_unless($u instanceof ErpAuthUser && $u->active && $u->isAdmin() && in_array(strtolower(trim((string)$u->role)),['admin','owner'],true),403);
        return $u;
    }
    private function fail(string $field,string $message): never {
        throw ValidationException::withMessages([$field=>$message]);
    }
    private function original(object $j): ?object {
        // Numeric IDs from the older customer table must not be trusted.
        $m=DB::table('am_customer_master')->where('id',(int)$j->customer_id)->first();
        if(!$m||mb_strtolower(trim($m->name))!==mb_strtolower(trim((string)$j->customer_name)))return null;
        $norm=fn($s)=>substr(preg_replace('/\D+/','',(string)$s),-10);
        $p=$norm($j->customer_phone??'');$q=$norm($m->phone??'');
        $e=mb_strtolower(trim((string)($j->customer_email??'')));$f=mb_strtolower(trim((string)($m->email??'')));
        if($p!==''&&$q!==''&&$p!==$q)return null;
        if($e!==''&&$f!==''&&$e!==$f)return null;
        return ((strlen($p)===10&&$p===$q)||($e!==''&&$e===$f))?$m:null;
    }
    private function quote(object $l): array {
        $taxable=round((float)$l->total,2);
        $gst=round($taxable*(float)$l->gst_percent/100,2);
        return ['taxable'=>$taxable,'gst'=>$gst,'gross'=>round($taxable+$gst,2)];
    }
    public function show(Request $r,int $job): View {
        $this->admin($r);
        $card=DB::table('job_cards')->where('id',$job)->first();abort_unless($card,404);
        $original=$this->original($card);
        $labour=DB::table('job_card_labour')->where('job_card_id',$job)->where('billing_included',1)->where('total','>',0)->orderBy('id')->get();
        $quotes=$labour->mapWithKeys(fn($l)=>[$l->id=>$this->quote($l)]);
        $customers=DB::table('am_customer_master')->orderBy('name')->get(['id','customer_code','name','phone']);
        $drafts=DB::table('customer_charge_transfer_drafts')->where('job_card_id',$job)->orderByDesc('id')->get();
        return view('job-cards.customer-charge-transfer',compact('card','original','labour','quotes','customers','drafts'));
    }
    public function store(Request $r,int $job): RedirectResponse {
        $actor=$this->admin($r);
        $d=$r->validate(['labour_id'=>['required','integer','min:1'],'to_customer_id'=>['required','integer','min:1'],'reason'=>['required','string','min:8','max:1000']]);
        DB::transaction(function()use($actor,$d,$job){
            $card=DB::table('job_cards')->where('id',$job)->lockForUpdate()->first();abort_unless($card,404);
            if(in_array(strtolower((string)$card->status),['cancelled','canceled'],true))$this->fail('labour_id','Cancelled job cannot be transferred.');
            $from=$this->original($card);
            $to=DB::table('am_customer_master')->where('id',$d['to_customer_id'])->first();
            if(!$from||!$to||(int)$from->id===(int)$to->id)$this->fail('to_customer_id','Select a different verified customer; original customer identity must match.');
            $line=DB::table('job_card_labour')->where('id',$d['labour_id'])->where('job_card_id',$job)->lockForUpdate()->first();
            if(!$line||!(int)$line->billing_included||(float)$line->total<=0)$this->fail('labour_id','Choose an eligible billable labour line.');
            if(DB::table('customer_charge_transfer_drafts')->where('labour_id',$line->id)->where('status','DRAFT')->exists())$this->fail('labour_id','A draft for this labour already exists. Cancel it before creating another.');
            $q=$this->quote($line);
            $id=DB::table('customer_charge_transfer_drafts')->insertGetId([
                'voucher_no'=>'CTD-'.strtoupper(bin2hex(random_bytes(8))),'job_card_id'=>$job,'labour_id'=>$line->id,
                'from_customer_id'=>$from->id,'to_customer_id'=>$to->id,'from_name'=>$from->name,'to_name'=>$to->name,
                'job_no'=>$card->job_no,'vehicle_reg_no'=>$card->vehicle_reg_no,'description'=>$line->description,
                'rot_code'=>$line->rot_code,'taxable'=>$q['taxable'],'gst'=>$q['gst'],'amount'=>$q['gross'],
                'reason'=>$d['reason'],'status'=>'DRAFT','created_by'=>(string)($actor->name??$actor->id),'created_at'=>now(),'updated_at'=>now()
            ]);
        });
        return redirect()->route('erp.job-cards.charge-transfer.show',$job)->with('success','Draft saved. No customer ledger, GST, invoice or outstanding changed.');
    }
    public function cancel(Request $r,int $job,int $draft): RedirectResponse {
        $actor=$this->admin($r);$d=$r->validate(['cancel_reason'=>['required','string','min:8','max:1000']]);
        DB::transaction(function()use($job,$draft,$actor,$d){
            $row=DB::table('customer_charge_transfer_drafts')->where('id',$draft)->where('job_card_id',$job)->lockForUpdate()->first();
            abort_unless($row,404);
            if($row->status!=='DRAFT')$this->fail('cancel_reason','Only a draft may be cancelled.');
            DB::table('customer_charge_transfer_drafts')->where('id',$draft)->update(['status'=>'CANCELLED','cancel_reason'=>$d['cancel_reason'],'cancelled_by'=>(string)($actor->name??$actor->id),'cancelled_at'=>now(),'updated_at'=>now()]);
        });
        return redirect()->route('erp.job-cards.charge-transfer.show',$job)->with('success','Draft cancelled. No financial entries posted.');
    }
}

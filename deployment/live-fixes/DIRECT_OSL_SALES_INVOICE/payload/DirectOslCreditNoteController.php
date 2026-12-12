<?php
declare(strict_types=1);
namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Full unpaid Direct OSL reversal. Never create, close or reopen a Job Card. */
final class DirectOslCreditNoteController extends Controller
{
    private function reject(string $reason): never
    {
        throw ValidationException::withMessages(['invoice'=>$reason]);
    }

    public function post(Request $request,int $invoice): RedirectResponse
    {
        $actor=$request->user();
        abort_unless($actor instanceof ErpAuthUser && $actor->active && $actor->isAdmin(),403);
        abort_unless(config('direct_osl.posting_enabled')===true,503,'Direct OSL posting is not activated.');
        $data=$request->validate([
            'reason'=>['required','string','min:12','max:500'],
            'credit_date'=>['required','date_format:Y-m-d','before_or_equal:'.now('Asia/Kolkata')->toDateString()],
            'confirmed_finance'=>['required','accepted'],
        ]);
        if(mb_strlen(trim($data['reason']))<12)$this->reject('Enter a meaningful correction reason.');
        $cnId=DB::transaction(function()use($invoice,$actor,$data){
            $inv=DB::table('invoices')->where('id',$invoice)->lockForUpdate()->first();
            if(!$inv || $inv->job_card_id!==null || $inv->original_job_card_id!==null || $inv->vehicle_id!==null ||
                strtolower((string)$inv->status)!=='issued')$this->reject('Only an issued Direct OSL invoice without Job Card is eligible.');
            $source=DB::table('direct_invoice_requests')->where('invoice_id',$invoice)->where('source_kind','DIRECT_OSL')->first();
            if(!$source)$this->reject('Not a Direct OSL invoice.');
            if($data['credit_date']<substr((string)$inv->invoice_date,0,10))$this->reject('Credit date cannot precede the invoice date.');
            if(DB::table('invoice_credit_notes')->where('invoice_id',$invoice)->exists())$this->reject('Credit Note already exists.');
            $cents=static fn($n)=>(int)round((float)$n*100);
            $total=$cents($inv->grand_total);
            if($total<=0 || $cents($inv->paid_amount)!==0 || $cents($inv->paid_total)!==0 ||
               $cents($inv->balance_due)!==$total || $cents($inv->balance_total)!==$total)
                $this->reject('Paid or adjusted invoice: resolve in Finance first.');
            foreach(['customer_payments','customer_payment_allocations'] as $table){
                if(!Schema::hasTable($table) || !Schema::hasColumn($table,'invoice_id'))
                    $this->reject('Payment reference schema unavailable; Finance review required.');
                if(DB::table($table)->where('invoice_id',$invoice)->exists())
                    $this->reject('Receipt or allocation history exists; Finance review required.');
            }
            $ledger=DB::table('customer_ledger')->where('invoice_id',$invoice)->lockForUpdate()->get();
            if($ledger->count()!==1)$this->reject('Invoice ledger differs from original debit.');
            $entry=$ledger->first();
            if(strtoupper((string)$entry->entry_type)!=='DEBIT' || $entry->reference_type!=='INVOICE' ||
                (int)$entry->reference_id!==$invoice || (int)$entry->customer_id!==(int)$inv->customer_id ||
                $entry->job_card_id!==null || $entry->vehicle_id!==null || $entry->payment_id!==null ||
                $cents($entry->debit)!==$total || $cents($entry->amount)!==$total || $cents($entry->credit)!==0)
                $this->reject('Original ledger debit mismatch.');
            $vehicle=DB::table('direct_osl_invoice_details')->where('invoice_id',$invoice)->first();
            $lines=DB::table('direct_osl_invoice_lines')->where('invoice_id',$invoice)->orderBy('id')->get();
            if(!$vehicle || $lines->isEmpty())$this->reject('Original invoice snapshot missing.');
            $taxable=0;$gst=0;$gross=0;
            foreach($lines as $line){
                $n=$cents($line->taxable_amount);$g=$cents($line->gst_amount);
                if($n<=0 || $g<0 || $cents($line->total_amount)!==$n+$g)$this->reject('Original invoice line mismatch.');
                $taxable+=$n;$gst+=$g;$gross+=$n+$g;
            }
            if($taxable!==$cents($inv->subtotal) || $taxable!==$cents($inv->labour_total) ||
                $cents($inv->parts_total)!==0 || $gst!==$cents($inv->gst_total) || $gst!==$cents($inv->tax_total) ||
                $gross!==$cents($inv->pre_round_total) || $gross+$cents($inv->round_off)!==$total)
                $this->reject('Original invoice totals do not reconcile.');
            $now=now('Asia/Kolkata');
            $snapshot=['source_kind'=>'DIRECT_OSL','invoice'=>(array)$inv,'vehicle'=>(array)$vehicle,
                'osl_lines'=>$lines->map(fn($row)=>(array)$row)->all(),'original_debit'=>(array)$entry];
            $cnId=(int)DB::table('invoice_credit_notes')->insertGetId([
                'credit_note_no'=>'TMP-CN-'.$invoice,'invoice_id'=>$invoice,'job_card_id'=>null,
                'customer_id'=>$inv->customer_id,'credit_date'=>$data['credit_date'],
                'taxable_amount'=>$inv->subtotal,'gst_amount'=>$inv->gst_total,'credit_amount'=>$inv->grand_total,
                'reason'=>trim($data['reason']),'status'=>'posted',
                'original_snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),
                'posted_by'=>$actor->id,'created_at'=>$now,
            ]);
            $number='CN-'.$now->format('Y').'-'.str_pad((string)$cnId,5,'0',STR_PAD_LEFT);
            DB::table('invoice_credit_notes')->where('id',$cnId)->update(['credit_note_no'=>$number]);
            DB::table('customer_ledger')->insert([
                'customer_id'=>$inv->customer_id,'invoice_id'=>$invoice,'job_card_id'=>null,'vehicle_id'=>null,'payment_id'=>null,
                'entry_type'=>'CREDIT','amount'=>$inv->grand_total,'reference_no'=>$number,
                'reference_type'=>'CREDIT_NOTE','reference_id'=>$cnId,'debit'=>0,'credit'=>$inv->grand_total,
                'note'=>'Full Direct OSL invoice credit','narration'=>'Credit Note '.$number.' against '.$inv->invoice_no,
                'created_at'=>$now,'entry_date'=>$data['credit_date'],'customer_name'=>$inv->customer_name,
                'customer_email'=>$inv->customer_email,
            ]);
            DB::table('invoices')->where('id',$invoice)->update([
                'status'=>'reversed','returned_at'=>$now,'return_reason'=>trim($data['reason']),
                'balance_due'=>0,'balance_total'=>0,
            ]);
            return $cnId;
        },3);
        return redirect()->route('erp.invoice-credit-note.print',$cnId);
    }
}

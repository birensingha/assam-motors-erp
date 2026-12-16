<?php
declare(strict_types=1);
namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Candidate module. Do not register POST until staging ledger, receipt,
 * credit-note, register and tax-print integration acceptance is complete.
 */
final class DirectOslInvoiceController extends Controller
{
    private function admin(Request $request): ErpAuthUser
    {
        $u=$request->user();
        abort_unless($u instanceof ErpAuthUser && $u->active && $u->isAdmin(),403);
        return $u;
    }

    public function create(Request $request): View
    {
        $this->admin($request);
        $customers=DB::table('am_customer_master')->orderBy('name')->get(['id','name','phone','customer_code']);
        $services=DB::table('workshop_osl_master')->where('active',1)->orderBy('osl_name')
            ->get(['id','osl_code','osl_name','sac_code','gst_percent']);
        return view('direct-osl-sales.create',[
            'customers'=>$customers,'services'=>$services,'requestKey'=>(string)Str::uuid(),
            'postingEnabled'=>config('direct_osl.posting_enabled')===true,
            'states'=>config('direct_osl.states',[]),
        ]);
    }

    private function money(float $amount): float
    {
        return round($amount,2,PHP_ROUND_HALF_UP);
    }

    public function store(Request $request): RedirectResponse
    {
        $actor=$this->admin($request);
        // Fail closed until the explicit integration release; route not registered by this package.
        abort_unless(config('direct_osl.posting_enabled') === true,503,'Direct OSL posting is not activated.');
        foreach(['direct_osl_invoice_details','direct_osl_invoice_lines','direct_invoice_requests','invoices','customer_ledger'] as $table)
            abort_unless(Schema::hasTable($table),503);
        $data=$request->validate([
            'request_key'=>['required','uuid'],
            'customer_id'=>['required','integer','min:1'],
            'invoice_date'=>['required','date_format:Y-m-d','before_or_equal:'.now('Asia/Kolkata')->toDateString()],
            'place_of_supply'=>['required','string',\Illuminate\Validation\Rule::in(array_keys(config('direct_osl.states',[])))],
            'confirmed_tax'=>['required','accepted'],
            'vehicle_reg_no'=>['required','string','max:40','regex:/^[A-Za-z0-9 -]+$/'],
            'vehicle_make'=>['nullable','string','max:100'],
            'vehicle_model'=>['nullable','string','max:100'],
            'vehicle_variant'=>['nullable','string','max:100'],
            'odometer_km'=>['nullable','integer','min:0','max:9999999'],
            'narration'=>['nullable','string','max:500'],
            'items'=>['required','array','min:1','max:40'],
            'items.*.osl_master_id'=>['required','integer','min:1'],
            'items.*.qty'=>['required','numeric','min:0.001','max:10000'],
            'items.*.rate'=>['required','numeric','min:0.01','max:10000000'],
            'items.*.discount_percent'=>['required','numeric','min:0','max:100'],
        ]);
        $invoiceId=DB::transaction(function()use($data,$actor){
            $now=now('Asia/Kolkata')->format('Y-m-d H:i:s');
            $key=$data['request_key'];
            DB::table('direct_invoice_requests')->insertOrIgnore([
                'request_key'=>$key,'created_by_user_id'=>$actor->id,'source_kind'=>'DIRECT_OSL',
                'narration'=>trim((string)($data['narration']??'')),'created_at'=>$now,
            ]);
            $lock=DB::table('direct_invoice_requests')->where('request_key',$key)->lockForUpdate()->first();
            abort_unless($lock && (int)$lock->created_by_user_id===(int)$actor->id && $lock->source_kind==='DIRECT_OSL',409);
            if($lock->invoice_id)return (int)$lock->invoice_id;
            $customer=DB::table('am_customer_master')->where('id',$data['customer_id'])->first();
            if(!$customer)throw ValidationException::withMessages(['customer_id'=>'Select a valid customer.']);
            $states=config('direct_osl.states',[]);
            $place=(string)$data['place_of_supply'];
            $gstin=strtoupper(trim((string)($customer->gstin??'')));
            if($gstin!=='' && (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',$gstin) || !array_key_exists(substr($gstin,0,2),$states)))
                throw ValidationException::withMessages(['customer_id'=>'Correct the Customer Master GSTIN before posting.']);
            if($gstin!=='' && trim((string)($customer->address??''))==='')
                throw ValidationException::withMessages(['customer_id'=>'Registered customer address is required.']);
            $rows=[];$taxable=0.0;$gstTotal=0.0;
            foreach($data['items'] as $item){
                $master=DB::table('workshop_osl_master')->where('id',$item['osl_master_id'])->where('active',1)->lockForUpdate()->first();
                if(!$master || !preg_match('/^[0-9]{6}$/',(string)$master->sac_code))
                    throw ValidationException::withMessages(['items'=>'Select an active OSL master with a valid six-digit SAC.']);
                $qty=round((float)$item['qty'],3);$rate=$this->money((float)$item['rate']);
                $disc=$this->money((float)$item['discount_percent']);
                $gst=$this->money((float)$master->gst_percent);
                if($gst<0 || $gst>100)throw ValidationException::withMessages(['items'=>'Check OSL Master GST.']);
                $gross=$this->money($qty*$rate);$discount=$this->money($gross*$disc/100);
                $net=$this->money($gross-$discount);$tax=$this->money($net*$gst/100);
                $total=$this->money($net+$tax);
                if($net<=0 || $total>9999999999.99)throw ValidationException::withMessages(['items'=>'Invalid invoice line amount.']);
                $rows[]=['osl_master_id'=>$master->id,'osl_code'=>$master->osl_code,'osl_name'=>$master->osl_name,
                    'sac_code'=>$master->sac_code,'qty'=>$qty,'rate'=>$rate,'discount_percent'=>$disc,
                    'gross_amount'=>$gross,'discount_amount'=>$discount,'taxable_amount'=>$net,
                    'gst_percent'=>$gst,'gst_amount'=>$tax,'total_amount'=>$total,'created_at'=>$now];
                $taxable=$this->money($taxable+$net);$gstTotal=$this->money($gstTotal+$tax);
            }
            $pre=$this->money($taxable+$gstTotal);$grand=round($pre,0,PHP_ROUND_HALF_UP);
            if($grand<=0 || $grand>9999999999.99)throw ValidationException::withMessages(['items'=>'Invalid invoice total.']);
            $vehicle=strtoupper(preg_replace('/\s+/','',trim($data['vehicle_reg_no'])));
            $id=(int)DB::table('invoices')->insertGetId([
                'invoice_no'=>'PENDING-'.strtoupper(bin2hex(random_bytes(7))),
                'job_card_id'=>null,'original_job_card_id'=>null,'vehicle_id'=>null,
                'customer_id'=>$customer->id,'invoice_date'=>$data['invoice_date'].' '.substr($now,11),
                'parts_total'=>0,'labour_total'=>$taxable,'subtotal'=>$taxable,'tax_total'=>$gstTotal,
                'gst_total'=>$gstTotal,'pre_round_total'=>$pre,'round_off'=>$this->money($grand-$pre),
                'grand_total'=>$grand,'paid_total'=>0,'paid_amount'=>0,'balance_total'=>$grand,
                'balance_due'=>$grand,'status'=>'issued','customer_name'=>$customer->name,
                'customer_phone'=>$customer->phone??null,'customer_email'=>$customer->email??null,
                'vehicle_reg_no'=>$vehicle,'created_at'=>$now,
            ]);
            $number='INV-'.substr($data['invoice_date'],0,4).'-'.str_pad((string)$id,5,'0',STR_PAD_LEFT);
            DB::table('invoices')->where('id',$id)->update(['invoice_no'=>$number]);
            DB::table('direct_osl_invoice_details')->insert([
                'invoice_id'=>$id,'vehicle_reg_no'=>$vehicle,'vehicle_make'=>$data['vehicle_make']??null,
                'vehicle_model'=>$data['vehicle_model']??null,'vehicle_variant'=>$data['vehicle_variant']??null,
                'odometer_km'=>$data['odometer_km']??null,'created_at'=>$now,
                'customer_gstin'=>$gstin?:null,'customer_address'=>$customer->address??null,
                'place_of_supply_code'=>$place,'place_of_supply_name'=>$states[$place],
            ]);
            foreach($rows as $row)DB::table('direct_osl_invoice_lines')->insert(['invoice_id'=>$id]+$row);
            DB::table('customer_ledger')->insert([
                'customer_id'=>$customer->id,'invoice_id'=>$id,'entry_type'=>'DEBIT','amount'=>$grand,
                'reference_no'=>$number,'note'=>'Direct OSL Sales Invoice','created_at'=>$now,
                'customer_email'=>$customer->email??null,'customer_name'=>$customer->name,
                'payment_id'=>null,'job_card_id'=>null,'vehicle_id'=>null,'reference_type'=>'INVOICE',
                'reference_id'=>$id,'debit'=>$grand,'credit'=>0,'narration'=>'Direct OSL Sale '.$number,
                'entry_date'=>$data['invoice_date'],
            ]);
            DB::table('direct_invoice_requests')->where('id',$lock->id)->update(['invoice_id'=>$id]);
            return $id;
        },3);
        return redirect()->route('erp.invoices.show',$invoiceId);
    }

    // Read only; invoice display uses the immutable sale-time service and vehicle data.
    private function invoiceData(int $invoice, bool $allowIncomplete = false): array
    {
        abort_unless(Schema::hasTable('direct_osl_invoice_details') && Schema::hasTable('direct_osl_invoice_lines'),503);
        $source=DB::table('direct_invoice_requests')->where('invoice_id',$invoice)->where('source_kind','DIRECT_OSL')->first();
        abort_unless($source,404);
        $inv=DB::table('invoices')->where('id',$invoice)->whereNull('job_card_id')->first();
        $vehicle=DB::table('direct_osl_invoice_details')->where('invoice_id',$invoice)->first();
        $lines=DB::table('direct_osl_invoice_lines')->where('invoice_id',$invoice)->orderBy('id')->get();
        abort_unless($inv,404);
        $snapshotIssues=[];
        if(!$vehicle)$snapshotIssues[]='Original vehicle/billing snapshot missing.';
        if($lines->isEmpty())$snapshotIssues[]='Original OSL service lines missing.';
        // Admin may inspect existing accounting records, never print or post on incomplete snapshots.
        abort_unless($allowIncomplete || !$snapshotIssues,409,'Original OSL invoice snapshot is incomplete.');
        $ledger=DB::table('customer_ledger')->where('invoice_id',$invoice)->orderBy('id')->get();
        $creditNote=DB::table('invoice_credit_notes')->where('invoice_id',$invoice)->where('status','posted')->first();
        return compact('inv','vehicle','lines','ledger','source','creditNote','snapshotIssues');
    }

    public function show(Request $request,int $invoice): View
    {
        $this->admin($request);
        return view('direct-osl-sales.show',$this->invoiceData($invoice,true));
    }

    public function print(Request $request,int $invoice): View
    {
        $this->admin($request);
        return view('direct-osl-sales.print',$this->invoiceData($invoice));
    }

}

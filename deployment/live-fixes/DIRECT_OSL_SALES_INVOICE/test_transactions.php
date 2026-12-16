<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Wrong root');
function checkDosl($condition,$message){if(!$condition)throw new RuntimeException($message);}
checkDosl(config('direct_osl.posting_enabled')===false,'External posting must be off');
foreach(['erp.direct-osl-sales.store','erp.direct-osl-sales.credit-note.post'] as $n)checkDosl(Route::has($n),'Missing route');
$tables=['invoices','direct_invoice_requests','direct_osl_invoice_details','direct_osl_invoice_lines','customer_ledger','invoice_credit_notes','customer_payments','customer_payment_allocations'];
foreach($tables as $t){
    $engine=DB::selectOne('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);
    checkDosl($engine && strtoupper($engine->ENGINE)==='INNODB','Nontransactional table');
    $triggers=DB::select('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?',[$t]);
    checkDosl(count($triggers)===0,'Unexpected trigger');
}
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin());
$customer=DB::table('am_customer_master')->where(function($q){$q->whereNull('gstin')->orWhere('gstin','');})->orderBy('id')->first();
$master=DB::table('workshop_osl_master')->where('active',1)->whereRaw("sac_code REGEXP '^[0-9]{6}$'")->where('gst_percent',18)->first();
checkDosl($admin && $customer && $master,'Missing test fixtures with valid SAC and 18% GST');
$session=$app->make('session')->driver();$session->start();Auth::setUser($admin);
$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
function doslRequest($method,$url,$data=[]){
    global $app,$admin,$session;
    $r=Request::create($url,$method,$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);
    $app->instance('request',$r);return $r;
}
$invoice=$app->make(\App\Http\Controllers\Web\DirectOslInvoiceController::class);
$credit=$app->make(\App\Http\Controllers\Web\DirectOslCreditNoteController::class);
$receipt=$app->make(\App\Http\Controllers\Web\AdminMoneyReceiptController::class);
$report=$app->make(\App\Http\Controllers\Web\AdminServiceSalesRegisterController::class);
$life=$app->make(\App\Http\Controllers\Web\AdminJobCardLifecyclePageController::class);
$cnPrint=$app->make(\App\Http\Controllers\Web\AdminInvoiceCreditNoteController::class);
$date=now('Asia/Kolkata')->toDateString();
$key1=(string)Str::uuid();$key2=(string)Str::uuid();$payKey=(string)Str::uuid();$payKey2=(string)Str::uuid();
$token='TESTOSL'.strtoupper(bin2hex(random_bytes(5)));
$payload=['customer_id'=>$customer->id,'invoice_date'=>$date,'vehicle_reg_no'=>$token,'vehicle_make'=>'TEST MAKE','vehicle_model'=>'TEST MODEL','vehicle_variant'=>'TEST VARIANT','odometer_km'=>12345,
'place_of_supply'=>'18','confirmed_tax'=>'1','narration'=>'Rollback-only integration test','items'=>[['osl_master_id'=>$master->id,'qty'=>1,'rate'=>338.98,'discount_percent'=>0]]];
$deny=function($callback){try{$callback();}catch(ValidationException $e){return;}throw new RuntimeException('Expected validation rejection');};
$cents=static fn($x)=>(int)round((float)$x*100);
try{$invoice->store(doslRequest('POST','/erp/direct-osl-sales',$payload+['request_key'=>$key1]));throw new RuntimeException('Gate failed');}
catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){checkDosl($e->getStatusCode()===503,'Wrong gate response');}
echo 'DIRECT_OSL_POST_GATE_PASS'.PHP_EOL;
DB::beginTransaction();
try{
    // Config override exists only in this PHP CLI process.
    config(['direct_osl.posting_enabled'=>true]);
    $post=function($key,$place='18')use($invoice,$payload){
        $invoice->store(doslRequest('POST','/erp/direct-osl-sales',array_replace($payload,['request_key'=>$key,'place_of_supply'=>$place])));
        return (int)DB::table('direct_invoice_requests')->where('request_key',$key)->value('invoice_id');
    };
    $id1=$post($key1);checkDosl($id1>0 && $post($key1)===$id1,'Idempotency failed');
    $row=DB::table('invoices')->where('id',$id1)->first();
    checkDosl($row->job_card_id===null && $row->vehicle_id===null && $cents($row->grand_total)===40000 && $cents($row->gst_total)===6102,'Invoice amounts or job linkage incorrect');
    checkDosl(DB::table('direct_osl_invoice_lines')->where('invoice_id',$id1)->count()===1,'Snapshot count');
    checkDosl(DB::table('customer_ledger')->where('invoice_id',$id1)->count()===1 && $cents(DB::table('customer_ledger')->where('invoice_id',$id1)->sum('debit'))===40000,'Ledger debit');
    $request=doslRequest('GET','/erp/invoices/'.$id1);
    $html=$life->showInvoice($request,$id1)->render();
    $print=$life->printInvoice($request,$id1)->render();
    foreach([$html,$print] as $str)foreach([$token,'TEST MODEL','400.00'] as $n)checkDosl(str_contains($str,$n),'Invoice rendering missing value');
    checkDosl(str_contains($print,'CGST') && str_contains($print,'SGST') && str_contains($print,'30.51') && str_contains($print,'Assam') && str_contains($print,'18CAHPS7155P1ZQ'),'Local tax print');
    $view=$report->osl(doslRequest('GET','/erp/sales-register/osl',['q'=>$token]));
    $data=$view->getData();checkDosl((int)$data['summary']->invoice_count===1 && (int)$data['summary']->item_count===1 && $cents($data['summary']->net_sales)===33898,'OSL register totals');
    echo 'DIRECT_OSL_INVOICE_LEDGER_REGISTER_RENDER_IDEMPOTENCY_PASS'.PHP_EOL;
    // Exercise incomplete snapshots on the temporary test invoice only; restore via savepoint.
    foreach(['direct_osl_invoice_details','direct_osl_invoice_lines'] as $missingTable){
        DB::beginTransaction();
        try{
            DB::table($missingTable)->where('invoice_id',$id1)->delete();
            $recovery=$life->showInvoice(doslRequest('GET','/erp/invoices/'.$id1),$id1)->render();
            checkDosl(str_contains($recovery,'Original invoice snapshot incomplete.'),'Recovery display missing');
            checkDosl(!str_contains($recovery,'Post Credit Note') && !str_contains($recovery,'+ Money Receipt'),'Unsafe recovery actions exposed');
            try{
                $life->printInvoice(doslRequest('GET','/erp/invoices/'.$id1),$id1);
                throw new RuntimeException('Incomplete snapshot print was allowed');
            }catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){
                checkDosl($e->getStatusCode()===409,'Unexpected print rejection status');
            }
            $deny(fn()=>$credit->post(doslRequest('POST','/erp/direct-osl-sales/'.$id1.'/credit-note',['reason'=>'Rollback-only missing snapshot test','credit_date'=>$date,'confirmed_finance'=>'1']),$id1));
            checkDosl(DB::table('invoice_credit_notes')->where('invoice_id',$id1)->count()===0,'Unexpected credit note');
            checkDosl(DB::table('customer_ledger')->where('invoice_id',$id1)->count()===1,'Ledger changed');
        }finally{DB::rollBack();}
    }
    checkDosl(DB::table('direct_osl_invoice_details')->where('invoice_id',$id1)->count()===1 && DB::table('direct_osl_invoice_lines')->where('invoice_id',$id1)->count()===1,'Snapshot savepoint restoration failed');
    echo 'DIRECT_OSL_INCOMPLETE_SNAPSHOT_READ_ONLY_PASS'.PHP_EOL;
    $receipt->store(doslRequest('POST','/erp/money-receipts',['request_key'=>$payKey,'receipt_date'=>$date,'customer_id'=>$customer->id,'reference_type'=>'against_reference','invoice_id'=>$id1,'payment_mode'=>'Cash','cash_amount'=>100,'online_amount'=>0,'notes'=>'Rollback-only direct OSL test']));
    $row=DB::table('invoices')->where('id',$id1)->first();
    checkDosl($row->status==='part_paid' && $cents($row->paid_total)===10000 && $cents($row->balance_due)===30000,'Receipt balance');
    checkDosl($cents(DB::table('customer_ledger')->where('invoice_id',$id1)->sum('credit'))===10000,'Receipt ledger');
    $rev=['reason'=>'Rollback-only direct OSL credit note test','credit_date'=>$date,'confirmed_finance'=>'1'];
    $deny(fn()=>$credit->post(doslRequest('POST','/erp/direct-osl-sales/'.$id1.'/credit-note',$rev),$id1));
    echo 'DIRECT_OSL_PARTIAL_RECEIPT_AND_PAID_REVERSAL_BLOCK_PASS'.PHP_EOL;
    $receipt->store(doslRequest('POST','/erp/money-receipts',['request_key'=>$payKey2,'receipt_date'=>$date,'customer_id'=>$customer->id,'reference_type'=>'against_reference','invoice_id'=>$id1,'payment_mode'=>'Cash','cash_amount'=>300,'online_amount'=>0,'notes'=>'Rollback-only final payment']));
    $row=DB::table('invoices')->where('id',$id1)->first();
    checkDosl($row->status==='paid' && $cents($row->paid_total)===40000 && $cents($row->balance_due)===0,'Full payment');
    echo 'DIRECT_OSL_FULL_RECEIPT_PASS'.PHP_EOL;
    $id2=$post($key2,'17');checkDosl($id2!==$id1,'Second invoice identity');
    $print=$life->printInvoice(doslRequest('GET','/erp/invoices/'.$id2),$id2)->render();
    checkDosl(str_contains($print,'IGST') && !str_contains($print,'CGST') && str_contains($print,'Meghalaya'),'Interstate tax print');
    $credit->post(doslRequest('POST','/erp/direct-osl-sales/'.$id2.'/credit-note',$rev),$id2);
    $cn=DB::table('invoice_credit_notes')->where('invoice_id',$id2)->first();
    $row=DB::table('invoices')->where('id',$id2)->first();
    checkDosl($cn && $cn->job_card_id===null && $cents($cn->credit_amount)===40000 && $row->status==='reversed' && $cents($row->balance_due)===0,'Credit note amounts');
    checkDosl($cents(DB::table('customer_ledger')->where('invoice_id',$id2)->sum('debit'))===40000 && $cents(DB::table('customer_ledger')->where('invoice_id',$id2)->sum('credit'))===40000,'Reversal ledger');
    $deny(fn()=>$credit->post(doslRequest('POST','/erp/direct-osl-sales/'.$id2.'/credit-note',$rev),$id2));
    $html=$cnPrint->print(doslRequest('GET','/erp/credit-notes/'.$cn->id.'/print'),$cn->id)->render();
    checkDosl(str_contains($html,$token) && str_contains($html,'400.00') && str_contains($html,'IGST') && str_contains($html,'Meghalaya'),'Credit note render');
    $view=$report->osl(doslRequest('GET','/erp/sales-register/osl',['q'=>$token]));
    checkDosl((int)$view->getData()['summary']->invoice_count===1,'Reversed register exclusion');
    echo 'DIRECT_OSL_UNPAID_REVERSAL_DUPLICATE_BLOCK_PRINT_PASS'.PHP_EOL;
    checkDosl(DB::transactionLevel()===1,'Outer transaction unexpectedly committed');
}finally{
    config(['direct_osl.posting_enabled'=>false]);
    while(DB::transactionLevel()>0)DB::rollBack();
}
checkDosl(!DB::table('direct_invoice_requests')->whereIn('request_key',[$key1,$key2])->exists(),'Test invoice remained');
checkDosl(!DB::table('customer_payments')->whereIn('request_key',[$payKey,$payKey2])->exists(),'Test receipt remained');
checkDosl(!DB::table('invoices')->where('vehicle_reg_no',$token)->exists(),'Test invoice persisted');
echo 'DIRECT_OSL_ROLLBACK_TRANSACTION_PASS; NO_TEST_FINANCIAL_ROWS_RETAINED; POSTING_DISABLED'.PHP_EOL;

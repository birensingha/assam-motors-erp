<?php
declare(strict_types=1);
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
function checkJournal(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Wrong root');
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
checkJournal($admin!==null,'Missing admin');
$session=$app->make('session')->driver();$session->start();Auth::setUser($admin);
$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
function reqJournal($method,$url,$data=[]){
    global $app,$session,$admin;
    $r=Request::create($url,$method,$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);return $r;
}
foreach(['index','show','store'] as $method)checkJournal(Route::has('erp.customer-journals.direct-osl.'.$method),'Route missing '.$method);
$c=$app->make(\App\Http\Controllers\Web\AdminDirectOslJournalReversalController::class);
$path='/erp/payments/journals/direct-osl';
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
    $html=$c->index(reqJournal('GET',$path,['q'=>'INV-2026-00054']))->render();
    checkJournal(str_contains($html,'INV-2026-00054'),'Target absent in register');
    $html=$c->show(reqJournal('GET',$path.'/54'),54)->render();
    checkJournal(str_contains($html,'OSLR-2026-00054')&&str_contains($html,'Existing Internal Reversal')&&!str_contains($html,'Post Internal Reversal Journal'),'Existing reversal not protected');
    echo "OSL_JOURNAL_REGISTER_AND_EXISTING_REVERSAL_RENDER_PASS\n";
}finally{DB::rollBack();}
$unauth=Request::create($path,'GET');$unauth->setUserResolver(fn()=>null);
try{$c->index($unauth);throw new RuntimeException('Unauthenticated access allowed');}
catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){checkJournal($e->getStatusCode()===403,'Wrong unauthorized status');}
$customer=DB::table('am_customer_master')->where(fn($q)=>$q->whereNull('gstin')->orWhere('gstin',''))->orderBy('id')->first();
$master=DB::table('workshop_osl_master')->where('active',1)->whereRaw("sac_code REGEXP '^[0-9]{6}$'")->where('gst_percent',18)->first();
checkJournal($customer!==null && $master!==null,'Missing test fixtures');
foreach(['invoices','customer_ledger','direct_invoice_requests','direct_osl_invoice_details','direct_osl_invoice_lines','direct_osl_recovery_adjustments'] as $t){
    $engine=DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);
    checkJournal($engine!==null&&strtoupper((string)$engine->engine)==='INNODB','Nontransactional fixture table');
    checkJournal(DB::select('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?',[$t])===[],'Unexpected trigger');
}
$key=(string)Str::uuid();$token='TESTJV'.strtoupper(bin2hex(random_bytes(4)));$id=null;
$oldGate=config('direct_osl.posting_enabled');
DB::beginTransaction();
try{
    config(['direct_osl.posting_enabled'=>true]);
    $invoice=$app->make(\App\Http\Controllers\Web\DirectOslInvoiceController::class);
    $invoice->store(reqJournal('POST','/erp/direct-osl-sales',['customer_id'=>$customer->id,'invoice_date'=>now('Asia/Kolkata')->toDateString(),'vehicle_reg_no'=>$token,'vehicle_make'=>'TEST','vehicle_model'=>'TEST','vehicle_variant'=>'TEST','odometer_km'=>0,'place_of_supply'=>'18','confirmed_tax'=>'1','narration'=>'Rollback journal test','request_key'=>$key,'items'=>[['osl_master_id'=>$master->id,'qty'=>1,'rate'=>310,'discount_percent'=>0]]]));
    $id=(int)DB::table('direct_invoice_requests')->where('request_key',$key)->value('invoice_id');
    $i=DB::table('invoices')->where('id',$id)->first();checkJournal($id>0&&$i!==null,'Test invoice missing');
    $payload=['invoice_no'=>$i->invoice_no,'expected_due'=>$i->balance_due,'reason'=>'Rollback-only erroneous invoice journal test','confirm_erroneous_sale'=>'1','confirm_tax_review'=>'1'];
    $post=fn()=> $c->store(reqJournal('POST',$path.'/'.$id,$payload),$id);
    $deny=function($f){try{$f();}catch(ValidationException $e){return;}throw new RuntimeException('Expected financial guard rejection');};
    $deny($post);
    checkJournal(!DB::table('direct_osl_recovery_adjustments')->where('invoice_id',$id)->exists(),'Complete invoice wrongly adjusted');
    DB::table('direct_osl_invoice_details')->where('invoice_id',$id)->delete();
    DB::table('direct_osl_invoice_lines')->where('invoice_id',$id)->delete();
    $html=$c->show(reqJournal('GET',$path.'/'.$id),$id)->render();
    checkJournal(str_contains($html,'Post Internal Reversal Journal'),'Missing journal posting form');
    $post();
    $after=DB::table('invoices')->where('id',$id)->first();
    checkJournal($after->status==='reversed'&&(float)$after->balance_due===0.0&&(float)$after->paid_amount===0.0,'Invoice state incorrect');
    $ledger=DB::table('customer_ledger')->where('invoice_id',$id);
    checkJournal((clone $ledger)->count()===2 && (float)(clone $ledger)->sum('debit')===(float)(clone $ledger)->sum('credit'),'Ledger mismatch');
    $deny($post);
    checkJournal(DB::table('direct_osl_recovery_adjustments')->where('invoice_id',$id)->count()===1,'Duplicate audit row');
    checkJournal(!DB::table('invoice_credit_notes')->where('invoice_id',$id)->exists(),'Unexpected GST credit note');
    checkJournal(DB::transactionLevel()===1,'Unexpected commit');
    echo "OSL_JOURNAL_FULL_REVERSAL_DUPLICATE_GUARD_ROLLBACK_TEST_PASS\n";
}finally{
    config(['direct_osl.posting_enabled'=>$oldGate]);
    while(DB::transactionLevel()>0)DB::rollBack();
}
checkJournal(!DB::table('direct_invoice_requests')->where('request_key',$key)->exists(),'Test request retained');
if($id!==null){
    checkJournal(!DB::table('invoices')->where('id',$id)->exists()&&!DB::table('customer_ledger')->where('invoice_id',$id)->exists()&&!DB::table('direct_osl_recovery_adjustments')->where('invoice_id',$id)->exists(),'Test financial rows retained');
}
echo "OSL_JOURNAL_TEST_FINANCIAL_ROWS_ROLLED_BACK\n";

<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Wrong staging root');
function assertDoslPurchase($ok,$tag){if(!$ok)throw new RuntimeException('STOP '.$tag);}
$mode=$argv[1];$backup=$argv[2];
if($mode==='schema'){
    $cols=['direct_osl_invoice_id','direct_osl_invoice_line_id'];
    $present=array_filter($cols,fn($c)=>Schema::hasColumn('workshop_purchases',$c));
    assertDoslPurchase(count($present)===0||count($present)===2,'partial purchase schema');
    assertDoslPurchase(Schema::hasColumn('workshop_purchases','direct_vehicle_reg_no'),'vehicle schema unavailable');
    $hash=hash_init('sha256');$count=0;
    $f=fopen($backup.'/workshop_purchases.jsonl','xb');
    assertDoslPurchase($f!==false,'backup open');
    DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
    try{
        file_put_contents($backup.'/workshop_purchases.schema.json',json_encode((array)DB::selectOne('SHOW CREATE TABLE workshop_purchases'),JSON_THROW_ON_ERROR));
        foreach(DB::table('workshop_purchases')->orderBy('id')->cursor() as $row){
            $v=json_encode($row,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;
            assertDoslPurchase(fwrite($f,$v)===strlen($v),'backup write');hash_update($hash,$v);$count++;
        }
        assertDoslPurchase($count===DB::table('workshop_purchases')->count(),'backup count');
    }finally{DB::rollBack();fclose($f);}
    chmod($backup.'/workshop_purchases.jsonl',0600);
    file_put_contents($backup.'/manifest.json',json_encode(['row_count'=>$count,'sha256'=>hash_final($hash)]));
    if(!$present){
        Schema::table('workshop_purchases',function(Blueprint $t){
            $t->unsignedBigInteger('direct_osl_invoice_id')->nullable()->index('wp_direct_osl_inv_idx');
            $t->unsignedBigInteger('direct_osl_invoice_line_id')->nullable()->unique('wp_direct_osl_line_uq');
        });
    }
    foreach($cols as $c)assertDoslPurchase(Schema::hasColumn('workshop_purchases',$c),'missing schema column');
    assertDoslPurchase(DB::table('workshop_purchases')->whereNotNull('direct_osl_invoice_line_id')->count()===0,'unexpected linked rows');
    echo 'DIRECT_OSL_PURCHASE_SCHEMA_PASS; BACKUP_SAVED; EXISTING_ROWS_NOT_REWRITTEN'.PHP_EOL;exit;
}
assertDoslPurchase($mode==='test','invalid mode');
$tables=['workshop_purchases','workshop_purchase_batches','invoices','direct_osl_invoice_lines','customer_ledger','job_cards','job_card_labour'];
foreach($tables as $t){
    $e=DB::selectOne('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);
    assertDoslPurchase($e && strtoupper($e->ENGINE)==='INNODB','nontransactional table '.$t);
}
$triggers=DB::select("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('workshop_purchases','workshop_purchase_batches')");
assertDoslPurchase(count($triggers)===0,'unexpected purchase trigger');
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin());
$vendor=DB::table('workshop_vendors')->where('active',1)->orderBy('id')->first();
$line=DB::table('direct_osl_invoice_lines as l')->join('invoices as i','i.id','=','l.invoice_id')->join('direct_invoice_requests as d','d.invoice_id','=','i.id')->where('d.source_kind','DIRECT_OSL')->where('i.vehicle_reg_no','AS01EN6471')->whereIn('i.status',['issued','part_paid','paid'])->whereNotExists(fn($q)=>$q->selectRaw('1')->from('workshop_purchases as p')->whereColumn('p.direct_osl_invoice_line_id','l.id'))->orderByDesc('i.id')->first(['l.*','i.invoice_no','i.vehicle_reg_no']);
assertDoslPurchase($admin&&$vendor&&$line,'target invoice fixture missing');
$session=$app->make('session')->driver();$session->start();Auth::setUser($admin);
$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
function reqDoslPurchase($method,$data=[]){
    global $app,$admin,$session;
    $r=Request::create('/erp/purchases/osl/create',$method,$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);return $r;
}
$controller=$app->make(\App\Http\Controllers\Web\AdminPurchasePageController::class);
$service=$app->make(\App\Services\PurchaseService::class);
$view=$controller->createOsl(reqDoslPurchase('GET'),$service);
$d=$view->getData();
assertDoslPurchase(collect($d['jobs'])->contains(fn($j)=>(int)$j['id']===-(int)$line->invoice_id&&$j['vehicle_reg_no']==='AS01EN6471'),'vehicle choice missing');
assertDoslPurchase(collect($d['oslBillingOptions'])->contains(fn($l)=>(int)$l->id===(int)$line->id&&(int)$l->job_card_id===-(int)$line->invoice_id),'OSL service choice missing');
$html=$view->render();
assertDoslPurchase(str_contains($html,'AS01EN6471')&&str_contains($html,$line->invoice_no)&&str_contains($html,'Search JC / Vehicle / Direct OSL Invoice'),'form missing target');
echo 'DIRECT_OSL_PURCHASE_FORM_TARGET_RENDER_PASS'.PHP_EOL;
$beforeInvoice=(array)DB::table('invoices')->where('id',$line->invoice_id)->first();
$beforeLedger=DB::table('customer_ledger')->where('invoice_id',$line->invoice_id)->orderBy('id')->get()->toJson();
$beforeJC=DB::table('job_cards')->count();$beforeLabour=DB::table('job_card_labour')->count();
$ref='TEST-DOSL-'.bin2hex(random_bytes(6));$purchaseId=null;
$payload=['vendor_id'=>$vendor->id,'purchase_date'=>now('Asia/Kolkata')->toDateString(),'supplier_invoice'=>$ref,'notes'=>'Rollback-only direct OSL purchase QA','lines'=>[['job_card_id'=>-(int)$line->invoice_id,'labour_line_id'=>(int)$line->id,'osl_master_id'=>(int)$line->osl_master_id,'description'=>$line->osl_name,'qty'=>(float)$line->qty,'unit_cost'=>200,'discount_percent'=>0,'gst_percent'=>18,'gst_mode'=>'EXTRA','customer_rate'=>(float)$line->rate,'customer_gst_percent'=>(float)$line->gst_percent]]];
DB::beginTransaction();
try{
    $controller->storeOsl(reqDoslPurchase('POST',$payload),$service);
    $p=DB::table('workshop_purchases')->where('supplier_invoice',$ref)->first();
    assertDoslPurchase($p&&$p->job_card_id===null&&$p->labour_line_id===null&&$p->direct_vehicle_reg_no==='AS01EN6471'&&(int)$p->direct_osl_invoice_id===(int)$line->invoice_id&&(int)$p->direct_osl_invoice_line_id===(int)$line->id,'purchase reference incorrect');
    assertDoslPurchase((int)$p->billing_line_created===0&&$p->customer_billing_status==='DIRECT_OSL_LINKED','billing changed');
    $purchaseId=$p->id;
    $batch=DB::table('workshop_purchase_batches')->where('batch_no',$p->purchase_batch_no)->first();
    assertDoslPurchase($batch&&(int)$batch->item_count===1&&(int)$batch->vendor_id===(int)$vendor->id,'vendor bill batch missing');
    assertDoslPurchase(abs((float)$p->total_amount-round((float)$line->qty*236,2))<0.02,'supplier amount mismatch');
    try{$controller->storeOsl(reqDoslPurchase('POST',$payload),$service);throw new RuntimeException('STOP duplicate purchase allowed');}catch(ValidationException $e){}
    assertDoslPurchase(DB::table('workshop_purchases')->where('direct_osl_invoice_line_id',$line->id)->count()===1,'duplicate purchase count');
    assertDoslPurchase($beforeInvoice===(array)DB::table('invoices')->where('id',$line->invoice_id)->first(),'sale invoice changed');
    assertDoslPurchase($beforeLedger===DB::table('customer_ledger')->where('invoice_id',$line->invoice_id)->orderBy('id')->get()->toJson(),'customer ledger changed');
    assertDoslPurchase($beforeJC===DB::table('job_cards')->count()&&$beforeLabour===DB::table('job_card_labour')->count(),'JC created');
    assertDoslPurchase(DB::transactionLevel()===1,'outer transaction lost');
    echo 'DIRECT_OSL_PURCHASE_POST_BATCH_DUPLICATE_NO_REBILL_PASS'.PHP_EOL;
}finally{while(DB::transactionLevel()>0)DB::rollBack();}
assertDoslPurchase(!DB::table('workshop_purchases')->where('supplier_invoice',$ref)->exists(),'test row retained');
assertDoslPurchase(!DB::table('workshop_purchase_batches')->where('supplier_invoice',$ref)->exists(),'test batch retained');
echo 'DIRECT_OSL_PURCHASE_TEST_PASS; NO_TEST_PURCHASE_RETAINED'.PHP_EOL;

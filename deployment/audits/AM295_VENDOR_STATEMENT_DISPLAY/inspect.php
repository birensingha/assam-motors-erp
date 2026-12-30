<?php
declare(strict_types=1);
/** AM295 read-only vendor statement source and sample-row audit. */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){fwrite(STDERR,"AM295_STOP_NOT_STAGING_ERP\n");exit(2);}
chdir($root);require $root.'/vendor/autoload.php';$app=require $root.'/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;use Illuminate\Support\Facades\Schema;
function out(string $k,mixed $v):void{echo $k.' '.(is_string($v)?$v:json_encode($v,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PARTIAL_OUTPUT_ON_ERROR)).PHP_EOL;}
function cols(string $t,array $wanted):array{return Schema::hasTable($t)?array_values(array_intersect($wanted,Schema::getColumnListing($t))):[];}
function row(string $t,array $where,array $wanted):array{if(!Schema::hasTable($t))return ['missing_table'=>true];$q=DB::table($t);foreach($where as $c=>$v){if(!Schema::hasColumn($t,$c))return ['missing_column'=>$c];$q->where($c,$v);}return $q->get(cols($t,$wanted))->map(fn($x)=>(array)$x)->all();}
function scan(string $dir,array $needles,int $limit=45):void{
 global $root;
 $abs=base_path($dir);if(!is_dir($abs))return;
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($abs,FilesystemIterator::SKIP_DOTS)) as $f){
  if(!$f->isFile()||$f->getSize()>1800000||!preg_match('/\.(php|js)$/i',$f->getFilename()))continue;
  $lines=@file($f->getPathname(),FILE_IGNORE_NEW_LINES);if(!$lines)continue;$hits=[];
  foreach($lines as $i=>$line)foreach($needles as $n)if(stripos($line,$n)!==false){$hits[]=[$i,$line];break;}
  if(!$hits)continue;out('AM295_SOURCE_FILE',substr($f->getPathname(),strlen($root)+1));
  foreach(array_slice($hits,0,$limit) as [$i,$line]){if(preg_match('/password|secret|api[_-]?key|private[_-]?key|APP_KEY|DB_PASSWORD|env\(/i',$line))$line='[REDACTED]';out('AM295_SOURCE_LINE_'.($i+1),substr($line,0,450));}
 }
}
out('AM295_AUDIT_BEGIN','READ_ONLY');
$roots=['resources/views','app/Http/Controllers','app/Services','routes'];
$terms=['Vendor Ledger','Vendor Statement','vendor statement','vendor ledger','vendor-ledger','vendor_statement','supplier ledger','supplier statement','Purchase Invoice · MULTI-PURCHASE','MULTI-PURCHASE','workshop_vendor_debit_uses','vendor_debit_uses','purchase allocation'];
foreach($roots as $dir)scan($dir,$terms,55);
$tables=['workshop_purchase_batches','workshop_purchases','workshop_payment_vouchers','workshop_payment_allocations','workshop_vendor_debit_uses','workshop_vendors'];
foreach($tables as $t)out('AM295_TABLE_'.$t,cols($t,Schema::hasTable($t)?Schema::getColumnListing($t):[]));
$batch='PB-261230183423-398';$purchase=[];
foreach(['workshop_purchase_batches','workshop_purchases'] as $t){if(Schema::hasTable($t)){$col=Schema::hasColumn($t,'batch_no')?'batch_no':(Schema::hasColumn($t,'purchase_batch_no')?'purchase_batch_no':null);if($col)$purchase[$t]=row($t,[$col=>$batch],['id','batch_no','purchase_batch_no','purchase_no','vendor_id','grand_total','total_amount','round_off','record_status','created_at','job_card_id']);}}
out('AM295_SAMPLE_PURCHASE',$purchase);
$vouchers=[];if(Schema::hasTable('workshop_payment_vouchers')){$q=DB::table('workshop_payment_vouchers')->where('voucher_no','PAY-20261230-000169');$vouchers=$q->get(cols('workshop_payment_vouchers',['id','voucher_no','vendor_id','payee_type','payee_name','source_type','source_reference','amount','payment_date','record_status','reversed_at','created_at']))->map(fn($x)=>(array)$x)->all();}
out('AM295_SAMPLE_PAYMENT',$vouchers);
$ids=[];foreach($purchase as $rows)foreach($rows as $r)if((int)($r['vendor_id']??0)>0)$ids[]=(int)$r['vendor_id'];foreach($vouchers as $v)if((int)($v['vendor_id']??0)>0)$ids[]=(int)$v['vendor_id'];$ids=array_values(array_unique($ids));out('AM295_SAMPLE_VENDOR_IDS',$ids);
if($ids && Schema::hasTable('workshop_vendors'))out('AM295_VENDOR_MASTER',row('workshop_vendors',['id'=>$ids[0]],['id','vendor_code','vendor_name','name']));
if($vouchers && Schema::hasTable('workshop_vendor_debit_uses'))out('AM295_SAMPLE_PAYMENT_DEBIT_USES',row('workshop_vendor_debit_uses',['source_payment_voucher_id'=>(int)$vouchers[0]['id']],['id','source_payment_voucher_id','settlement_payment_voucher_id','amount','created_at']));
if($vouchers && Schema::hasTable('workshop_payment_allocations'))out('AM295_SAMPLE_PAYMENT_ALLOCATIONS',row('workshop_payment_allocations',['payment_voucher_id'=>(int)$vouchers[0]['id']],['id','payment_voucher_id','purchase_id','purchase_batch_id','amount','created_at']));

function dumpFile(string $relative,int $max=700):void{
 $path=base_path($relative);if(!is_file($path)){out('AM295_DUMP_MISSING',$relative);return;}
 $lines=file($path,FILE_IGNORE_NEW_LINES);out('AM295_DUMP_FILE',$relative.' '.count($lines).' lines');
 foreach(array_slice($lines,0,$max) as $i=>$line){if(preg_match('/password|secret|api[_-]?key|private[_-]?key|APP_KEY|DB_PASSWORD|env\(/i',$line))$line='[REDACTED]';out('AM295_DUMP_LINE_'.($i+1),substr($line,0,520));}
}
dumpFile('resources/views/vendors/ledger.blade.php',500);

dumpFile('app/Http/Controllers/Web/AdminVendorPageController.php',260);
dumpFile('app/Services/VendorService.php',500);

scan('routes',['erp.vendors.ledger','vendors.ledger','AdminVendorPageController','AdminVendorLedgerController'],70);
scan('app/Http/Controllers/Web',['function ledger','function showLedger','vendors.ledger','VendorLedger','workshop_vendor_debit_uses','debit_uses'],90);
if(Schema::hasTable('workshop_payment_vouchers'))out('AM295_SETTLEMENT_VOUCHER_171',row('workshop_payment_vouchers',['id'=>171],['id','voucher_no','payment_date','source_type','source_id','source_reference','job_card_id','payee_type','vendor_id','payee_name','amount','payment_mode','account_name','reference_no','notes','record_status','created_at']));
if(Schema::hasTable('workshop_vendor_debit_uses'))out('AM295_DEBIT_USE_ROW_7',row('workshop_vendor_debit_uses',['id'=>7],['id','source_payment_voucher_id','settlement_payment_voucher_id','vendor_id','amount','request_key','created_at']));


$viewPath=base_path('resources/views/vendors/ledger.blade.php');
if(is_file($viewPath)){$viewLines=file($viewPath,FILE_IGNORE_NEW_LINES);out('AM295_VIEW_TABLE_HEADER_AND_ROW',$viewLines[6]??'');}
$servicePath=base_path('app/Services/VendorService.php');
if(is_file($servicePath)){$serviceLines=file($servicePath,FILE_IGNORE_NEW_LINES);for($i=126;$i<min(count($serviceLines),226);$i++)out('AM295_VENDOR_SERVICE_LINE_'.($i+1),$serviceLines[$i]);}
$ledgerData=app(\App\Services\VendorService::class)->ledger(12,'2026-12-30','2026-12-30');
foreach($ledgerData['entries']??[] as $entry)if(in_array((string)($entry['entry_no']??''),['PAY-20261230-000169','PAY-20261230-000171'],true))out('AM295_LEDGER_OUTPUT_ENTRY_'.$entry['entry_no'],$entry);


dumpFile('resources/views/finance/vendor-document-reference.blade.php',260);
dumpFile('app/Services/VendorDebitSettlementService.php',300);
dumpFile('app/Services/VendorDocumentDebitService.php',300);
dumpFile('app/Services/MultiPurchasePaymentService.php',300);
dumpFile('app/Http/Controllers/Web/AdminPurchasePageController.php',500);
dumpFile('app/Services/PurchaseService.php',1100);
dumpFile('resources/views/purchases/create.blade.php',600);
dumpFile('resources/views/purchases/osl-create.blade.php',450);
if(Schema::hasTable('workshop_payment_vouchers') && Schema::hasColumn('workshop_payment_vouchers','vendor_id')){
 $old=DB::table('workshop_payment_vouchers')->where('vendor_id',12)->orderBy('payment_date')->orderBy('id')->limit(80)->get(cols('workshop_payment_vouchers',['id','voucher_no','payment_date','vendor_id','payee_type','amount','source_type','source_reference','record_status','reversed_at','notes']))->map(fn($x)=>(array)$x)->all();
 out('AM295_VENDOR12_ALL_PAYMENT_REFERENCES',$old);
}
if(Schema::hasTable('workshop_vendor_debit_uses'))out('AM295_VENDOR12_DEBIT_USE_HISTORY',DB::table('workshop_vendor_debit_uses')->where('vendor_id',12)->orderBy('id')->get()->map(fn($x)=>(array)$x)->all());


function printRange(string $relative,int $from,int $to):void{
 $path=base_path($relative);if(!is_file($path)){out('AM295_RANGE_MISSING',$relative);return;}
 $lines=file($path,FILE_IGNORE_NEW_LINES);out('AM295_RANGE_FILE',$relative.' '.count($lines).' '.$from.'-'.$to);
 for($i=max(0,$from-1);$i<min(count($lines),$to);$i++){ $line=$lines[$i];if(preg_match('/password|secret|api[_-]?key|private[_-]?key|APP_KEY|DB_PASSWORD|env\(/i',$line))$line='[REDACTED]';out('AM295_RANGE_LINE_'.($i+1),substr($line,0,520));}
}
printRange('app/Services/VendorDocumentDebitService.php',45,140);
printRange('app/Services/VendorDebitSettlementService.php',90,145);
printRange('app/Services/MultiPurchasePaymentService.php',1,184);
printRange('app/Services/PurchaseService.php',250,490);
printRange('app/Http/Controllers/Web/AdminPurchasePageController.php',1,190);
printRange('resources/views/finance/vendor-document-reference.blade.php',1,100);
if(Schema::hasTable('workshop_payment_vouchers')){
 foreach([169,171] as $id){$all=DB::table('workshop_payment_vouchers')->where('id',$id)->first();out('AM295_FULL_VOUCHER_'.$id,$all?(array)$all:null);}
}
if(Schema::hasTable('workshop_purchase_batches'))out('AM295_FULL_PURCHASE_BATCH_110',DB::table('workshop_purchase_batches')->where('id',110)->first()?(array)DB::table('workshop_purchase_batches')->where('id',110)->first():null);
if(Schema::hasTable('workshop_payment_allocations'))out('AM295_ALL_ALLOCATIONS_169',DB::table('workshop_payment_allocations')->where('payment_voucher_id',169)->get()->map(fn($x)=>(array)$x)->all());


printRange('app/Services/PurchaseService.php',195,380);
printRange('app/Http/Controllers/Web/AdminPurchasePageController.php',300,370);
printRange('app/Services/VendorDocumentDebitService.php',1,135);
printRange('app/Services/MultiPurchasePaymentService.php',1,184);
printRange('app/Services/VendorService.php',100,235);
printRange('resources/views/purchases/create.blade.php',85,190);


scan('resources/views',['vendor-document-reference','amVendorDebitSources','VendorDocumentDebitService'],90);
scan('app/Http/Controllers/Web',['VendorDocumentDebitService','am_match_source','am_match_amount','->purchase('],90);
printRange('app/Http/Controllers/Web/AdminPurchasePageController.php',320,365);
printRange('app/Http/Controllers/Web/AdminExpensePaymentPageController.php',1,200);


/* AM297: read-only payment and purchase edit/allocation source map. */
foreach([
 'resources/views/payments/create.blade.php',
 'resources/views/payments/index.blade.php',
 'app/Http/Controllers/Web/AdminExpensePaymentPageController.php',
 'app/Http/Controllers/Web/AdminPaymentVoucherEditController.php',
 'app/Services/ExpensePaymentService.php',
 'resources/views/purchases/show.blade.php',
 'resources/views/purchases/edit.blade.php',
 'app/Http/Controllers/Web/AdminPurchasePageController.php',
 'routes/web.php',
 'routes/admin.php',
 'app/Services/VendorDebitSettlementService.php',
 'app/Services/MultiPurchasePaymentService.php',
] as $relative)dumpFile($relative,2600);
$vendorTables=DB::select("SHOW TABLES");
$vendorTableNames=[];
foreach($vendorTables as $row){
 $name=(string)array_values((array)$row)[0];
 if(preg_match('/vendor|supplier|osl/i',$name))$vendorTableNames[]=$name;
}
out('AM297_VENDOR_OSL_TABLE_NAMES',$vendorTableNames);
if(Schema::hasTable('workshop_vendors')){
 $v=DB::table('workshop_vendors')->where('vendor_code','VEND-000054')->first();
 out('AM297_VENDOR_000054_MASTER',$v?(array)$v:null);
}
foreach($vendorTableNames as $t){
 if(!Schema::hasTable($t))continue;
 $cols=Schema::getColumnListing($t);
 if(in_array('vendor_code',$cols,true)){
  $q=DB::table($t)->where('vendor_code','VEND-000054')->limit(5)->get();
  out('AM297_VENDOR_000054_IN_'.$t,$q->map(fn($x)=>(array)$x)->all());
 }
}
scan('resources/views',['OBL Vendor','OBL_VENDOR','OBL VENDOR','vendor_id','payee_category','Payment To','payment-vendor'],120);
scan('app/Http/Controllers/Web',['OBL Vendor','OBL_VENDOR','OBL VENDOR','payee_category','vendors()','function create','function storePayment','payableSources'],120);
scan('app/Services',['OBL Vendor','OBL_VENDOR','OBL VENDOR','function vendors','function payableSources','workshop_osl_vendors','workshop_vendor_masters'],120);


/* AM297 detail surfaces for the bill-allocation action. */
dumpFile('resources/views/payments/show.blade.php',800);
dumpFile('resources/views/workshop-controls/payment-voucher-edit.blade.php',900);
dumpFile('resources/views/workshop-controls/payment-voucher-register.blade.php',600);
dumpFile('resources/views/purchases/show.blade.php',180);
dumpFile('resources/views/vendors/ledger.blade.php',420);
dumpFile('app/Http/Controllers/Web/AdminPaymentVoucherEditController.php',300);

out('AM295_READ_ONLY_AUDIT_COMPLETE_NO_FINANCIAL_WRITES','YES');

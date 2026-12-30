<?php
declare(strict_types=1);
/**
 * Vendor-specific Purchase Bill-wise Adjustment audit.
 * READ ONLY: no inserts, updates, deletes, or financial posting.
 * Usage: php inspect.php /absolute/path/to/assam-erp-staging
 */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')){
    fwrite(STDERR,"AM294_STOP_NOT_STAGING_ERP\n"); exit(2);
}
chdir($root);
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function out(string $key,mixed $value): void {
    echo $key.' '.(is_string($value)?$value:json_encode($value,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PARTIAL_OUTPUT_ON_ERROR)).PHP_EOL;
}
function safeCols(string $table,array $wanted): array {
    if(!Schema::hasTable($table))return [];
    $cols=Schema::getColumnListing($table);
    return array_values(array_intersect($wanted,$cols));
}
function rowFor(string $table,array $where,array $wanted): array {
    if(!Schema::hasTable($table))return ['table_missing'=>true];
    $q=DB::table($table);
    foreach($where as $column=>$value){
        if(!Schema::hasColumn($table,$column))return ['missing_column'=>$column];
        $q->where($column,$value);
    }
    $cols=safeCols($table,$wanted);
    return $q->get($cols)->map(fn($r)=>(array)$r)->all();
}
function snippets(string $relative,array $terms,int $before=3,int $after=6,int $max=90): void {
    $path=base_path($relative);
    out('AM294_FILE_'.$relative.'_EXISTS',is_file($path));
    if(!is_file($path))return;
    $lines=file($path,FILE_IGNORE_NEW_LINES);
    $hits=[];
    foreach($lines as $i=>$line){
        foreach($terms as $term){
            if(stripos($line,$term)!==false){$hits[]=[$i,$term];break;}
        }
    }
    out('AM294_FILE_'.$relative.'_LINES',count($lines));
    $ranges=[];
    foreach($hits as [$i,$term]){
        $a=max(0,$i-$before);$b=min(count($lines)-1,$i+$after);
        if($ranges && $a<=$ranges[count($ranges)-1][1]+1)$ranges[count($ranges)-1][1]=max($ranges[count($ranges)-1][1],$b);
        else $ranges[]=[$a,$b];
    }
    $printed=0;
    foreach($ranges as [$a,$b]){
        out('AM294_SNIPPET_'.$relative.'_'.($a+1).'-'.($b+1),'');
        for($i=$a;$i<=$b && $printed<$max;$i++){
            $line=$lines[$i];
            if(preg_match('/password|secret|api[_-]?key|private[_-]?key|APP_KEY|DB_PASSWORD|env\(/i',$line))$line='[REDACTED]';
            out('SRC '.($i+1),substr($line,0,420));$printed++;
        }
        if($printed>=$max)break;
    }
    out('AM294_FILE_'.$relative.'_MATCHES',count($hits));
}

out('AM294_READ_ONLY_AUDIT_BEGIN','NO_FINANCIAL_WRITES');
$targets=[
 'resources/views/purchases/create.blade.php'=>['Bill-wise','Bill Wise','Adjustment','Existing Payment','Reference Type','OA-','source_reference','source_type','vendor_id','purchase-vendor','payment'],
 'app/Http/Controllers/Web/AdminPurchasePageController.php'=>['function create','function store','vendor_id','source_reference','Bill-wise','OA-','PurchaseService','createPart','storePart'],
 'app/Services/PurchaseService.php'=>['function savePartBatch','function saveOsl','function save','vendor_id','source_reference','payment','purchase_batch_no'],
 'app/Services/VendorDebitSettlementService.php'=>['function sources','function lockAndValidate','source_type','vendor_id','available'],
 'app/Services/ExpensePaymentService.php'=>['request_key','source_type','source_reference','vendor_id','payee_type'],
 'app/Services/MultiPurchasePaymentService.php'=>['function create','vendor_id','workshop_payment_allocations','purchase_ref','lockAndValidate'],
 'app/Http/Controllers/Web/AdminExpensePaymentPageController.php'=>['function create','function storePayment','source_type','vendor_id','sources'],
];
foreach($targets as $file=>$terms)snippets($file,$terms,3,7,($file==='resources/views/purchases/create.blade.php'?180:110));

$schemaTables=['workshop_purchase_batches','workshop_purchases','workshop_payment_vouchers','workshop_payment_allocations','workshop_vendor_debit_uses','workshop_vendors'];
foreach($schemaTables as $table){
    if(!Schema::hasTable($table)){out('AM294_TABLE_'.$table,'MISSING');continue;}
    out('AM294_COLUMNS_'.$table,Schema::getColumnListing($table));
}
$purchaseRef='PB-261230173955-796';
$voucherNo='PAY-20261230-000170';
$oaRef='OA-PAY-20261230-000170';
$batch=[];
if(Schema::hasTable('workshop_purchase_batches') && Schema::hasColumn('workshop_purchase_batches','batch_no')){
    $batch=DB::table('workshop_purchase_batches')->where('batch_no',$purchaseRef)
        ->get(safeCols('workshop_purchase_batches',['id','batch_no','purchase_type','vendor_id','record_status','grand_total','round_off','created_at']))
        ->map(fn($r)=>(array)$r)->all();
}
out('AM294_TARGET_PURCHASE_BATCH',$batch);
$lines=[];
if(Schema::hasTable('workshop_purchases')){
    $q=DB::table('workshop_purchases')->where(function($w)use($purchaseRef){
        foreach(['purchase_batch_no','purchase_no'] as $col)if(Schema::hasColumn('workshop_purchases',$col))$w->orWhere($col,$purchaseRef);
    });
    $lines=$q->get(safeCols('workshop_purchases',['id','purchase_no','purchase_batch_no','purchase_type','vendor_id','supplier_name','supplier_invoice','total_amount','record_status','purchase_date','job_card_id']))
        ->map(fn($r)=>(array)$r)->all();
}
out('AM294_TARGET_PURCHASE_LINES',$lines);
$purchaseVendorIds=[];
foreach($lines as $line)if((int)($line['vendor_id']??0)>0)$purchaseVendorIds[]=(int)$line['vendor_id'];
foreach($batch as $b)if((int)($b['vendor_id']??0)>0)$purchaseVendorIds[]=(int)$b['vendor_id'];
$purchaseVendorIds=array_values(array_unique($purchaseVendorIds));
out('AM294_PURCHASE_VENDOR_IDS',$purchaseVendorIds);
$payment=[];
if(Schema::hasTable('workshop_payment_vouchers')){
    $payment=DB::table('workshop_payment_vouchers')
        ->where(function($w)use($voucherNo,$oaRef){
            if(Schema::hasColumn('workshop_payment_vouchers','voucher_no'))$w->orWhere('voucher_no',$voucherNo);
            if(Schema::hasColumn('workshop_payment_vouchers','source_reference'))$w->orWhere('source_reference',$oaRef);
        })
        ->get(safeCols('workshop_payment_vouchers',['id','voucher_no','vendor_id','payee_type','payee_name','source_type','source_reference','amount','payment_date','record_status','reversed_at','source_id','created_at']))
        ->map(fn($r)=>(array)$r)->all();
}
out('AM294_TARGET_PAYMENT_VOUCHER',$payment);
$paymentVendorIds=[];
foreach($payment as $p)if((int)($p['vendor_id']??0)>0)$paymentVendorIds[]=(int)$p['vendor_id'];
$paymentVendorIds=array_values(array_unique($paymentVendorIds));
out('AM294_PAYMENT_VENDOR_IDS',$paymentVendorIds);
out('AM294_VENDOR_ID_MATCH',count($purchaseVendorIds)===1 && count($paymentVendorIds)===1 && $purchaseVendorIds[0]===$paymentVendorIds[0]);

if(count($purchaseVendorIds)===1 && Schema::hasTable('workshop_vendors')){
    $vendorId=$purchaseVendorIds[0];
    $vendor=DB::table('workshop_vendors')->where('id',$vendorId)
      ->get(safeCols('workshop_vendors',['id','vendor_code','vendor_name','name','record_status','is_active']))
      ->map(fn($r)=>(array)$r)->all();
    out('AM294_PURCHASE_VENDOR_MASTER',$vendor);
    if(Schema::hasTable('workshop_payment_vouchers')){
        $q=DB::table('workshop_payment_vouchers as p')->where('p.vendor_id',$vendorId)
            ->where('p.record_status','ACTIVE')->where('p.payee_type','VENDOR');
        $q->where(function($w){$w->whereIn('p.source_type',['ON_ACCOUNT','ADVANCE','NEW_REFERENCE'])
            ->orWhere(function($x){$x->where('p.source_type','PURCHASE_INVOICE')->where('p.source_reference','like','OA-%');});});
        $available=$q->orderBy('p.payment_date')->orderBy('p.id')->get([
            'p.id','p.voucher_no','p.source_type','p.source_reference','p.amount','p.payment_date','p.vendor_id','p.payee_name'
        ]);
        $list=[];
        foreach($available as $p){
            $allocated=Schema::hasTable('workshop_payment_allocations')
                ? (float)DB::table('workshop_payment_allocations')->where('payment_voucher_id',$p->id)->sum('amount'):0.0;
            $used=Schema::hasTable('workshop_vendor_debit_uses')
                ? (float)DB::table('workshop_vendor_debit_uses as u')
                    ->join('workshop_payment_vouchers as s','s.id','=','u.settlement_payment_voucher_id')
                    ->where('u.source_payment_voucher_id',$p->id)->where('s.record_status','ACTIVE')->sum('u.amount'):0.0;
            $left=round((float)$p->amount-$allocated-$used,2);
            if($left>0.009)$list[]=[
                'voucher_id'=>(int)$p->id,'voucher_no'=>$p->voucher_no,'source_type'=>$p->source_type,
                'source_reference'=>$p->source_reference,'date'=>$p->payment_date,
                'vendor_id'=>(int)$p->vendor_id,'amount'=>(float)$p->amount,
                'allocated'=>round($allocated,2),'debit_used'=>round($used,2),'available'=>$left
            ];
        }
        out('AM294_VENDOR_ONLY_AVAILABLE_DEBIT_REFERENCES',$list);
    }
}
// Locate the exact UI/JS implementation without dumping the whole application.
foreach(['resources/views/purchases','resources/views/payments','resources/views/expenses'] as $dir){
    $abs=base_path($dir);
    if(!is_dir($abs)){out('AM294_VIEW_DIR_MISSING',$dir);continue;}
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($abs,FilesystemIterator::SKIP_DOTS)) as $f){
        if(!$f->isFile() || !preg_match('/\.(php|js)$/i',$f->getFilename()))continue;
        out('AM294_VIEW_FILE',substr($f->getPathname(),strlen($root)+1));
    }
}
$searchRoots=['resources/views','public/js','app/Services','app/Http/Controllers/Web'];
$needles=['bill-wise','billwise','vendor debit','vendor_debit','VendorDocumentDebitService','AM_VENDOR_DOCUMENT_REFERENCE_V1','Existing Payment','Reference Type','OA-PAY','debit adjustment'];
foreach($searchRoots as $dir){
    $abs=base_path($dir);if(!is_dir($abs))continue;
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($abs,FilesystemIterator::SKIP_DOTS)) as $f){
        if(!$f->isFile() || $f->getSize()>2000000 || !preg_match('/\.(php|js)$/i',$f->getFilename()))continue;
        $lines=@file($f->getPathname(),FILE_IGNORE_NEW_LINES);
        if(!$lines)continue;
        $matches=[];
        foreach($lines as $i=>$line){
            foreach($needles as $needle)if(stripos($line,$needle)!==false){$matches[]=[$i,$line];break;}
        }
        if(!$matches)continue;
        out('AM294_SEARCH_FILE',substr($f->getPathname(),strlen($root)+1));
        foreach(array_slice($matches,0,35) as [$i,$line]){
            if(preg_match('/password|secret|api[_-]?key|private[_-]?key|APP_KEY|DB_PASSWORD|env\(/i',$line))$line='[REDACTED]';
            out('AM294_SEARCH_LINE_'.($i+1),substr($line,0,420));
        }
    }
}
// Print purchase form's complete Blade source around the form and submit scripts.
$purchaseView=base_path('resources/views/purchases/create.blade.php');
if(is_file($purchaseView)){
    $lines=file($purchaseView,FILE_IGNORE_NEW_LINES);
    for($i=347;$i<count($lines);$i++){
        $line=$lines[$i];
        if(preg_match('/password|secret|api[_-]?key|private[_-]?key|APP_KEY|DB_PASSWORD|env\(/i',$line))$line='[REDACTED]';
        out('AM294_PURCHASE_VIEW_LINE_'.($i+1),substr($line,0,500));
    }
}
function printRange(string $relative,int $from,int $to):void{
    $path=base_path($relative);if(!is_file($path)){out('AM294_RANGE_MISSING',$relative);return;}
    $lines=file($path,FILE_IGNORE_NEW_LINES);
    out('AM294_RANGE_FILE',$relative.' '.count($lines).' lines '.$from.'-'.$to);
    for($i=max(0,$from-1);$i<min(count($lines),$to);$i++){
        $line=$lines[$i];
        if(preg_match('/password|secret|api[_-]?key|private[_-]?key|APP_KEY|DB_PASSWORD|env\(/i',$line))$line='[REDACTED]';
        out('AM294_RANGE_LINE_'.($i+1),substr($line,0,520));
    }
}
printRange('resources/views/finance/vendor-document-reference.blade.php',1,180);
printRange('app/Services/VendorDocumentDebitService.php',1,240);
printRange('app/Http/Controllers/Web/AdminPurchasePageController.php',118,132);
printRange('app/Http/Controllers/Web/AdminPurchasePageController.php',190,270);
printRange('app/Http/Controllers/Web/AdminPurchasePageController.php',330,365);
printRange('resources/views/purchases/osl-create.blade.php',1,220);
$ps=base_path('app/Services/PurchaseService.php');
if(is_file($ps)){
    $lines=file($ps,FILE_IGNORE_NEW_LINES);
    foreach($lines as $i=>$line)if(preg_match('/function\s+(savePartBatch|saveOslBatch|saveOsl|savePart|saveBatch|savePurchase)/i',$line)){
        printRange('app/Services/PurchaseService.php',max(1,$i+1),min(count($lines),$i+100));
    }
}
printRange('app/Services/MultiPurchasePaymentService.php',1,230);
printRange('app/Services/VendorDebitSettlementService.php',1,160);
printRange('app/Http/Controllers/Web/AdminPurchasePageController.php',132,194);
printRange('resources/views/purchases/osl-create.blade.php',85,260);
printRange('app/Services/PurchaseService.php',810,930);
echo "AM294_READ_ONLY_AUDIT_COMPLETE_NO_FINANCIAL_ROWS_CHANGED\n";
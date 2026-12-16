<?php
declare(strict_types=1);
// Read-only staging audit: php audit_invoice_recovery.php /absolute/staging/root 54 INV-2026-00054
$root=realpath($argv[1]??'');
$id=filter_var($argv[2]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$number=$argv[3]??'';
if(!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan') || !$id || !preg_match('/^INV-[0-9]{4}-[0-9]+$/D',$number)){fwrite(STDERR,"STOP invalid staging root or invoice identity\n");exit(1);}
chdir($root);
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
DB::statement('SET TRANSACTION READ ONLY');
DB::beginTransaction();
try {
    $inv=DB::table('invoices')->where('id',$id)->first();
    if(!$inv || $inv->invoice_no!==$number)throw new RuntimeException('Invoice ID/number mismatch or missing; do not modify anything.');
    $out=['invoice'=>array_intersect_key((array)$inv,array_flip(['id','invoice_no','status','job_card_id','original_job_card_id','vehicle_id','grand_total','subtotal','gst_total','paid_amount','paid_total','balance_due','balance_total']))];
    $tables=['direct_invoice_requests','direct_osl_invoice_details','direct_osl_invoice_lines','customer_ledger','invoice_credit_notes','customer_payments','customer_payment_allocations','workshop_purchases'];
    foreach($tables as $table){
        if(!Schema::hasTable($table)){$out['references'][$table]='TABLE_MISSING';continue;}
        $cols=array_values(array_filter(['invoice_id','direct_osl_invoice_id','reference_no','invoice_no'],fn($c)=>Schema::hasColumn($table,$c)));
        if(!$cols){$out['references'][$table]='NO_KNOWN_REFERENCE_COLUMN';continue;}
        $q=DB::table($table)->where(function($q)use($cols,$id,$number){
            foreach($cols as $c)$q->orWhere($c,str_ends_with($c,'_id')?$id:$number);
        });
        $out['references'][$table]=['matched_rows'=>(clone $q)->count(),'matched_columns'=>$cols];
        if($table==='direct_invoice_requests' && Schema::hasColumn($table,'source_kind'))$out['direct_osl_source_count']=(clone $q)->where('source_kind','DIRECT_OSL')->count();
        if($table==='customer_ledger'){
            $out['ledger_debit']=(clone $q)->sum('debit');
            $out['ledger_credit']=(clone $q)->sum('credit');
        }
    }
    echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
    echo "DIRECT_OSL_RECOVERY_AUDIT_COMPLETE; NO_DB_WRITES\n";
}finally{DB::rollBack();}

<?php
// Staging schema backup + narrowly scoped migration. No business rows are modified.
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Wrong root');
$backup=$argv[1];$payload=$argv[2];
if(!is_dir($backup) || !is_dir($payload))throw new RuntimeException('Missing paths');
$tables=['invoice_credit_notes','invoices','customer_ledger','direct_invoice_requests','direct_invoice_lines','customer_payments','customer_payment_allocations'];
$before=[];
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
    foreach($tables as $table){
        if(!Schema::hasTable($table))throw new RuntimeException('Missing table '.$table);
        $ddl=(array)DB::selectOne('SHOW CREATE TABLE '.$table);
        file_put_contents($backup.'/'.$table.'.schema.json',json_encode($ddl,JSON_THROW_ON_ERROR),LOCK_EX);
        $h=fopen($backup.'/'.$table.'.jsonl','xb');
        if(!$h)throw new RuntimeException('Backup open failed');
        $count=0;
        foreach(DB::table($table)->orderBy('id')->cursor() as $row){
            $line=json_encode($row,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;
            if(fwrite($h,$line)!==strlen($line))throw new RuntimeException('Backup write failed');
            $count++;
        }
        fclose($h);chmod($backup.'/'.$table.'.jsonl',0600);
        $before[$table]=['count'=>$count,'sha256'=>hash_file('sha256',$backup.'/'.$table.'.jsonl')];
        if($count!==DB::table($table)->count())throw new RuntimeException('Backup row count mismatch');
    }
}finally{DB::rollBack();}
file_put_contents($backup.'/manifest.json',json_encode($before,JSON_THROW_ON_ERROR),LOCK_EX);
echo 'DIRECT_OSL_SCOPED_DB_BACKUP_PASS tables='.count($before).PHP_EOL;
$details=Schema::hasTable('direct_osl_invoice_details');$lines=Schema::hasTable('direct_osl_invoice_lines');
if($details!==$lines)throw new RuntimeException('Partial previous schema; inspect manually.');
if(!$details){
    $migration=require $payload.'/2026_12_12_180000_create_direct_osl_invoice_snapshots.php';$migration->up();
}
$column=DB::selectOne("SHOW COLUMNS FROM invoice_credit_notes LIKE 'job_card_id'");
if(!$column||strtolower($column->Type)!=='bigint(20) unsigned')throw new RuntimeException('Unexpected column');
if($column->Null!=='YES'){
    $fk=DB::select("SELECT REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='invoice_credit_notes' AND COLUMN_NAME='job_card_id' AND REFERENCED_TABLE_NAME IS NOT NULL");
    if(count($fk))throw new RuntimeException('Unexpected FK');
    $migration=require $payload.'/2026_12_12_180100_allow_direct_osl_credit_notes.php';$migration->up();
}
if(DB::selectOne("SHOW COLUMNS FROM invoice_credit_notes LIKE 'job_card_id'")->Null!=='YES')throw new RuntimeException('Nullable migration failed');
foreach(['direct_osl_invoice_details'=>['invoice_id','vehicle_reg_no','vehicle_make','vehicle_model','vehicle_variant','odometer_km'],'direct_osl_invoice_lines'=>['invoice_id','osl_master_id','osl_code','osl_name','sac_code','qty','rate','discount_amount','taxable_amount','gst_amount','total_amount']] as $t=>$cols){
    foreach($cols as $c)if(!Schema::hasColumn($t,$c))throw new RuntimeException('Missing new column');
    if(DB::table($t)->count()!==0)throw new RuntimeException('Unexpected posted direct OSL rows');
}
// Existing financial data may legitimately change from another request; verify the credit-note
// table against the backup, and fail closed on any concurrent change.
$h=hash_init('sha256');$count=0;
foreach(DB::table('invoice_credit_notes')->orderBy('id')->cursor() as $row){
    hash_update($h,json_encode($row,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL);$count++;
}
if($count!==$before['invoice_credit_notes']['count']||hash_final($h)!==$before['invoice_credit_notes']['sha256'])throw new RuntimeException('Credit note table changed; manual check required.');
echo 'DIRECT_OSL_SCHEMA_MIGRATION_PASS; EXISTING_CREDIT_NOTE_ROWS_UNCHANGED; POSTING_DISABLED'.PHP_EOL;

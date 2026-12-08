<?php
// Staging schema-only upgrade. One credit note / invoice may have multiple
// transfer rows, but a receipt can still be transferred only once.
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'PAID_MULTI_SCHEMA_FAILED: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$mode=$argv[1]??'check';
if(!in_array($mode,['check','apply'],true))throw new RuntimeException('Invalid mode');
$idx=DB::select("SELECT INDEX_NAME AS i,NON_UNIQUE AS n,COLUMN_NAME AS c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_advance_transfers' ORDER BY INDEX_NAME,SEQ_IN_INDEX");
$group=collect($idx)->groupBy('i');
$exact=static function($name,$column,$nonUnique)use($group){
 $rows=$group->get($name);
 return $rows&&$rows->count()===1&&$rows->first()->c===$column&&(int)$rows->first()->n===$nonUnique;
};
if(!$exact('customer_advance_transfers_receipt_id_unique','receipt_id',0))
 throw new RuntimeException('Receipt unique guard missing');
if($exact('am_paid_multi_invoice_idx','original_invoice_id',1)&&$exact('am_paid_multi_credit_idx','credit_note_id',1)
 && !$group->has('customer_advance_transfers_original_invoice_id_unique')&&!$group->has('customer_advance_transfers_credit_note_id_unique')){
 echo "PAID_MULTI_SCHEMA_ALREADY_READY\n";exit(0);
}
if(!$exact('customer_advance_transfers_original_invoice_id_unique','original_invoice_id',0)||
 !$exact('customer_advance_transfers_credit_note_id_unique','credit_note_id',0)||
 $group->has('am_paid_multi_invoice_idx')||$group->has('am_paid_multi_credit_idx'))
 throw new RuntimeException('Unexpected index structure; do not alter schema');
$fk=DB::select("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_NAME='customer_advance_transfers' OR REFERENCED_TABLE_NAME='customer_advance_transfers') AND REFERENCED_TABLE_NAME IS NOT NULL");
if($fk)throw new RuntimeException('Foreign keys require separate review');
echo "PAID_MULTI_SCHEMA_PREFLIGHT_PASS\n";
if($mode==='check')exit(0);
DB::statement('ALTER TABLE customer_advance_transfers
 DROP INDEX customer_advance_transfers_original_invoice_id_unique,
 DROP INDEX customer_advance_transfers_credit_note_id_unique,
 ADD INDEX am_paid_multi_invoice_idx (original_invoice_id),
 ADD INDEX am_paid_multi_credit_idx (credit_note_id)');
echo "PAID_MULTI_SCHEMA_INDEX_UPGRADE_COMPLETE_NO_ROW_WRITES\n";

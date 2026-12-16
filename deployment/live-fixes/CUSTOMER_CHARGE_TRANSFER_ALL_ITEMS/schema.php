<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$t='customer_charge_transfer_drafts';
if(!Schema::hasTable($t))throw new RuntimeException('Draft module missing');
foreach(['source_kind','part_id','part_code'] as $c){
 if(Schema::hasColumn($t,$c))continue;
 Schema::table($t,function(Blueprint $b)use($c){
  if($c==='part_id')$b->unsignedBigInteger($c)->nullable()->index();
  else $b->string($c,$c==='source_kind'?20:40)->nullable();
 });
}
$column=DB::selectOne("SELECT COLUMN_TYPE AS typ, IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='labour_id'",[$t]);
if(!$column||!preg_match('/^bigint(?:\(\d+\))? unsigned$/i',$column->typ))throw new RuntimeException('Unexpected labour id schema');
if($column->n==='NO')DB::statement('ALTER TABLE customer_charge_transfer_drafts MODIFY labour_id BIGINT UNSIGNED NULL');
echo "CUSTOMER_TRANSFER_ALL_ITEMS_SCHEMA_PASS; EXISTING_DRAFT_VALUES_UNCHANGED\n";

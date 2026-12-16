<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$backup=$argv[1]??'';
if(!is_dir($backup)||!str_starts_with(realpath($backup),realpath(storage_path('app')).'/'))throw new RuntimeException('Missing private backup');
if(!Schema::hasTable('am260_grn_lines'))throw new RuntimeException('Missing GRN line table');
$schema=DB::select('SHOW CREATE TABLE am260_grn_lines');
file_put_contents($backup.'/grn-lines-schema.json',json_encode($schema,JSON_PRETTY_PRINT));chmod($backup.'/grn-lines-schema.json',0600);
if(!Schema::hasColumn('am260_grn_lines','item_description')){
 Schema::table('am260_grn_lines',function(\Illuminate\Database\Schema\Blueprint $t){$t->string('item_description',500)->nullable();});
}
$col=DB::selectOne("SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='am260_grn_lines' AND COLUMN_NAME='item_description'");
if(!$col||strtolower($col->DATA_TYPE)!=='varchar'||(int)$col->CHARACTER_MAXIMUM_LENGTH!==500||$col->IS_NULLABLE!=='YES')throw new RuntimeException('Incompatible item description column');
echo "GRN_ITEM_DESCRIPTION_SCHEMA_PASS; ADDITIVE_ONLY; NO_EXISTING_VALUES_CHANGED\n";

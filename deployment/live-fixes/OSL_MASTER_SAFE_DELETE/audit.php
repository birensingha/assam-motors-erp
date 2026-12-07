<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$columns=DB::select("SELECT TABLE_NAME AS t,COLUMN_NAME AS c,DATA_TYPE AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION");
$tables=[];
foreach($columns as $col)$tables[$col->t][]=$col->c.':'.$col->d;
foreach($tables as $table=>$cols){
 if(preg_match('/osl|estimate|invoice|labour|purchase|audit|credit_note|rot_session|master|return/i',$table)||preg_match('/osl_master_id|osl_code/',implode(',',$cols)))
  echo 'TABLE '.$table.' '.implode(',',$cols).PHP_EOL;
}
foreach(DB::select("SELECT TABLE_NAME AS t,COLUMN_NAME AS c,REFERENCED_COLUMN_NAME AS r FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='workshop_osl_master'") as $r)echo 'FK '.json_encode($r).PHP_EOL;
echo 'OSL_MASTER_ROWS='.DB::table('workshop_osl_master')->count().PHP_EOL;
echo 'OSL_DELETE_SCHEMA_AUDIT_PASS_NO_WRITES'.PHP_EOL;

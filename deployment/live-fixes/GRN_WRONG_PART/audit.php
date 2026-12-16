<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$g=DB::table('am260_grns')->where('grn_no','like','GRN-261216130842-%')->first();
if($g){echo 'TARGET_GRN '.json_encode(array_intersect_key((array)$g,array_flip(['id','grn_no','status','po_id','vendor_id','job_card_id','receipt_date']))).PHP_EOL;
foreach(DB::table('am260_grn_lines as l')->join('parts_master as p','p.id','=','l.part_master_id')->where('l.grn_id',$g->id)->get(['l.*','p.part_name','p.part_code','p.vehicle_make','p.vehicle_model']) as $l)echo 'TARGET_LINE '.json_encode($l).PHP_EOL;}
foreach(DB::table('parts_master')->whereRaw("LOWER(part_name) LIKE ?",['%air filter%'])->limit(100)->get(['id','part_name','part_code','vehicle_make','vehicle_model']) as $p)echo 'CANDIDATE '.json_encode($p).PHP_EOL;
foreach(['app/Http/Controllers/Web/AdminProcurementGrnController.php','resources/views/procurement/grn-edit.blade.php'] as $p){
 if(!is_file($p))continue;$s=file_get_contents($p);echo 'SOURCE '.$p.PHP_EOL;
 if(str_contains($p,'Controller')){foreach(['editReceipt','updateReceipt'] as $m){$a=strpos($s,'function '.$m.'(');if($a!==false){$b=preg_match('/\n    (?:public|private|protected) function /',substr($s,$a),$mm,PREG_OFFSET_CAPTURE)?$a+$mm[0][1]:strlen($s);echo substr($s,$a,$b-$a).PHP_EOL;}}}else echo $s.PHP_EOL;
}
foreach(['am260_grn_lines','inventory_movements'] as $t)echo 'SCHEMA '.$t.' '.json_encode(DB::select('SELECT COLUMN_NAME AS c,COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t])).PHP_EOL;
echo 'GRN_CORRECTION_AUDIT_PASS_NO_WRITES'.PHP_EOL;

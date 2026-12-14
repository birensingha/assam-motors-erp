<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(['routes/web.php','app/Http/Controllers/Web/ManagerInspectionWorkController.php','resources/views/inspections/manager-work.blade.php','resources/views/job-cards/inspection-report.blade.php','app/Services/InspectionQcGuard.php','app/Support/VehicleInspectionChecklist.php'] as $p){
 $s=file_get_contents(base_path($p));echo 'SOURCE '.$p.PHP_EOL;
 if($p==='routes/web.php'){foreach(explode("\n",$s) as $i=>$l)if(str_contains($l,'inspection-report')||str_contains($l,'inspection-manager'))echo ($i+1).' '.$l.PHP_EOL;}
 else echo $s.PHP_EOL;
}
foreach(['job_card_change_audits','job_cards','workshop_qc_checks'] as $t)echo 'SCHEMA '.$t.' '.json_encode(DB::select('SELECT COLUMN_NAME AS c,COLUMN_TYPE AS t,IS_NULLABLE AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t])).PHP_EOL;
echo 'WIP_REPORT_COUNTS '.json_encode(DB::table('job_cards as j')->leftJoin('job_card_inspection as i','i.job_card_id','=','j.id')->where('j.status','in-progress')->select('j.id','j.inspection_status',DB::raw('count(i.id) as items'))->groupBy('j.id','j.inspection_status')->get()).PHP_EOL;
echo 'AUDIT_DETAIL_PASS_NO_WRITES'.PHP_EOL;

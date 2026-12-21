<?php
/**
 * AM285 staging read-only audit: inspection report, job card, website PDI bookings.
 * Only schema metadata, route handlers, source code excerpts. NO names/phone/values.
 */
declare(strict_types=1);
if(!is_file(getcwd().'/artisan')){echo "AM285_STOP_NOT_LARAVEL\n";exit(2);}
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
$tables=DB::select("SHOW TABLES");$n=[];
foreach($tables as $x) {
 $v=(string)array_values((array)$x)[0];
 if(preg_match('/inspection|pdi|booking|job.card|vehicle|customer|health|valuation|report/i',$v))$n[]=$v;
}
foreach($n as $name) {
 if(preg_match('/^failed_jobs$|^cache/',$name))continue;
 echo 'TABLE '.$name.' COLS '.implode(',',Schema::getColumnListing($name))."\n";
}
foreach(app('router')->getRoutes() as $route) {
 $name=$route->getName()??'';
 if (preg_match('/inspection|pdi|booking|health|valuation/i',$name.' '.$route->uri().' '.$route->getActionName())) {
  echo 'ROUTE '.implode(',',array_diff($route->methods(),['HEAD'])).' '.$route->uri().' NAME '.$name.' HANDLER '.$route->getActionName()."\n";
 }
}
$files=[
 'resources/views/inspections/show.blade.php',
 'resources/views/inspection/show.blade.php',
 'resources/views/vehicle-inspections/show.blade.php',
 'resources/views/inspection-reports/show.blade.php',
 'app/Http/Controllers/Web/VehicleInspectionController.php',
 'app/Http/Controllers/Web/AdminVehicleInspectionController.php',
 'app/Support/VehicleInspectionChecklist.php',
 'routes/web.php',
];
foreach($files as $p) {
 if(!is_file($p))continue;
 echo 'SOURCE '.$p."\n";
 $lines=file($p);
 foreach($lines as $i=>$line) {
  if(preg_match('/inspection.report|inspection.reports|inspection|@extends|@section|job_card_id|checklist|status|remarks|findings|photo|show\(|inspection_items|submitted_by|technician|print|assessment|valuation|pdi/i',$line) && !preg_match('/password|secret|smtp|private.key|api_token/i',$line)) {
   echo 'L'.($i+1).' '.substr(trim($line),0,260)."\n";
  }
 }
}
echo "AM285_INSPECTION_SOURCE_AUDIT_COMPLETE_NO_WRITES\n";

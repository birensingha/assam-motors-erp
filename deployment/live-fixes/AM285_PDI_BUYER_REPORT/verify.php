<?php
/** AM285 post-install STAGING read-only QA. No report approval, financial writes or edits. */
declare(strict_types=1);
if(!is_file(getcwd().'/artisan')) {echo "AM285_QA_STOP_NOT_LARAVEL\n";exit(2);}
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if(!Schema::hasTable('am285_buyer_reports')){echo "AM285_QA_TABLE_MISSING\n";exit(4);}
$cols=Schema::getColumnListing('am285_buyer_reports');
foreach(['job_card_id','revision','status','inspection_snapshot','inspection_hash',
         'approved_at','market_low','market_high','repair_estimate',
         'approved_low','approved_high','buyer_verdict','valuation_reason'] as $col) {
 if(!in_array($col,$cols,true)){echo "AM285_QA_COLUMN_MISSING_$col\n";exit(4);}
}
$expected=[
 'erp.buyer-pdi.show'=>'GET','erp.buyer-pdi.save'=>'POST',
 'erp.buyer-pdi.approve'=>'POST','erp.buyer-pdi.revise'=>'POST',
 'erp.buyer-pdi.print'=>'GET'
];
foreach($expected as $name=>$verb){
 $route=Route::getRoutes()->getByName($name);
 if(!$route||!in_array($verb,$route->methods(),true)) {
  echo "AM285_QA_ROUTE_MISSING_$name\n";exit(4);
 }
 $guard=implode(' ',array_map(fn($x)=>is_string($x)?$x:'', $route->gatherMiddleware()));
 if(!str_contains($guard,'auth:web')||!str_contains($guard,'EnsureErpAdmin')){
  echo "AM285_QA_ADMIN_GUARD_MISSING_$name\n";exit(4);
 }
}
foreach(['app/Http/Controllers/Web/AdminBuyerPdiReportController.php',
         'resources/views/buyer-pdi/report.blade.php',
         'resources/views/job-cards/inspection-report.blade.php'] as $file) {
 if(!is_file($file)){echo "AM285_QA_FILE_MISSING_$file\n";exit(4);}
}
$original=file_get_contents('resources/views/job-cards/inspection-report.blade.php');
$buyer=file_get_contents('resources/views/buyer-pdi/report.blade.php');
if(substr_count($original,'Buyer PDI &amp; Valuation')!==1 ||
   !str_contains($buyer,'AM285_BUYER_PDI_REPORT') ||
   !str_contains($buyer,'Admin-Approved Buyer Valuation Range') ||
   !str_contains($buyer,'No photographs are included')) {
 echo "AM285_QA_BRAND_OR_REPORT_LINK_MISSING\n";exit(4);
}
// Counts only. No customer names, vehicle numbers, notes, or valuation amounts.
$ready=DB::table('job_cards')->whereRaw('LOWER(inspection_status)=?',['completed'])
  ->whereExists(function($q){$q->selectRaw('1')->from('job_card_inspection')
      ->whereColumn('job_card_inspection.job_card_id','job_cards.id');})->count();
echo "AM285_COMPLETED_INSPECTION_JOBCARDS_COUNT $ready\n";
if(!$ready){echo "AM285_QA_NO_COMPLETE_STAGING_INSPECTION_TO_VIEW\n";exit(4);}
echo "AM285_QA_PROTECTED_ADMIN_ROUTES_PASS\n";
echo "AM285_QA_EXISTING_INSPECTION_BUTTON_PASS\n";
echo "AM285_QA_NEW_BUYER_HEALTH_REPORT_VIEW_PASS\n";
echo "AM285_QA_APPEND_ONLY_APPROVAL_SCHEMA_PASS\n";
echo "AM285_QA_READ_ONLY_COMPLETE\n";

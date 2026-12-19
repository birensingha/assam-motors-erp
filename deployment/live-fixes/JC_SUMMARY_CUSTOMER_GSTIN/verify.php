<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Services\JobCardSummaryCustomerGstin as G;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
 $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin());
 if(!$admin)throw new RuntimeException('Admin fixture unavailable');
 $job=DB::table('job_cards')->orderByDesc('id')->first();
 if(!$job)throw new RuntimeException('Job fixture unavailable');
 $matched=false;
 $candidates=DB::table('job_cards as j')->join('am_customer_master as m','j.customer_name','=','m.name')->whereNotNull('m.gstin')->where('m.gstin','<>','')->select('j.*')->distinct()->orderByDesc('j.id')->limit(100)->get();
 foreach($candidates as $candidate){if(G::resolve($candidate)!==null){$job=$candidate;$matched=true;break;}}
 $expected=G::resolve($job);
 $controller=$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class);
 $service=$app->make(\App\Services\JobCardService::class);
 $session=$app->make('session')->driver();$session->start();
 \Illuminate\Support\Facades\Auth::setUser($admin);
 $app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
 foreach([0,1] as $mode){
  $r=\Illuminate\Http\Request::create('/erp/job-cards/'.$job->id.'/summary-print','GET',['gst'=>$mode]);
  $r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);
  $view=$controller->printSummary($r,(int)$job->id,$service);
  $html=$view->render();
  if(!str_contains($html,'<dt>Customer GSTIN</dt><dd>'.($expected??'—').'</dd>'))throw new RuntimeException('GSTIN render mismatch');
 }
 echo 'JC_SUMMARY_GSTIN_BOTH_PRINT_MODES_PASS; REGISTERED_FIXTURE='.($matched?'YES':'NO').'; NO_DB_WRITES'.PHP_EOL;
}finally{DB::rollBack();}

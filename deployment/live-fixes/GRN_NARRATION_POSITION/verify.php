<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
 $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
 if(!$admin)throw new RuntimeException('Missing admin fixture');
 $session=$app->make('session')->driver();$session->start();
 \Illuminate\Support\Facades\Auth::setUser($admin);
 $app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
 $ctrl=$app->make(\App\Http\Controllers\Web\AdminProcurementGrnController::class);
 $r=\Illuminate\Http\Request::create('/erp/procurement/receive','GET');
 $r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);
 $html=$ctrl->newReceipt($r)->render();
 $a=strpos($html,'id="am260-grn-rows"');$b=strpos($html,'<textarea name="notes"');$c=strpos($html,'name="opening_acknowledged"');$d=strpos($html,'Confirm GRN &amp; Stock-In Once');
 if($d===false)$d=strpos($html,'Confirm GRN & Stock-In Once');
 if($a===false||$b===false||$c===false||$d===false||!($a<$b&&$b<$c&&$c<$d)||substr_count($html,'name="notes"')!==1)throw new RuntimeException('Unexpected narration render order');
 echo "GRN_NARRATION_POSITION_RENDER_PASS; ITEMS_BEFORE_NOTES_BEFORE_SAVE; NO_DB_WRITES\n";
}finally{DB::rollBack();}

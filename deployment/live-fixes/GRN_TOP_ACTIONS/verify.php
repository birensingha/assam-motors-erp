<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
 $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
 $receipt=DB::table('am260_grns')->orderByDesc('id')->first();
 if(!$admin||!$receipt)throw new RuntimeException('Missing fixture');
 $session=$app->make('session')->driver();$session->start();
 \Illuminate\Support\Facades\Auth::setUser($admin);$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
 $r=\Illuminate\Http\Request::create('/erp/procurement/grn/'.$receipt->id,'GET');$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);
 $html=$app->make(\App\Http\Controllers\Web\AdminProcurementGrnController::class)->showReceipt($r,(int)$receipt->id)->render();
 $a=strpos($html,'class="am-grn-head-row"');$b=strpos($html,'Confirmed GRN — Stock-In & Item Ledger');$c=strpos($html,'class="actions am-grn-head-actions"');
 $edit=route('erp.procurement.grn.edit',['grn'=>$receipt->id]);$print=route('erp.procurement.grn.print',['grn'=>$receipt->id]);
 $e=strpos($html,e($edit),$c===false?0:$c);$p=strpos($html,e($print),$c===false?0:$c);$d=strpos($html,'<section class="panel">',$c===false?0:$c);
 if($a===false||$b===false||$c===false||$d===false||$e===false||$p===false||!($a<$b&&$b<$c&&$c<$e&&$e<$p&&$p<$d))throw new RuntimeException('Unexpected heading render order');
 echo "GRN_TOP_ACTIONS_RENDER_PASS; HEADING_EDIT_PRINT_SAME_CONTAINER; NO_DB_WRITES\n";
}finally{DB::rollBack();}

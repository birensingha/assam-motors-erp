<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
function checkGrn($ok,$label){if(!$ok)throw new RuntimeException($label);}
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
 $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
 checkGrn($admin,'Missing admin');
 $receipt=DB::table('am260_grns')->orderByDesc('id')->first();
 checkGrn($receipt,'No existing receipt');
 $session=$app->make('session')->driver();$session->start();
 \Illuminate\Support\Facades\Auth::setUser($admin);
 $app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
 $ctrl=$app->make(\App\Http\Controllers\Web\AdminProcurementGrnController::class);
 $request=\Illuminate\Http\Request::create('/erp/procurement/grn/'.$receipt->id.'/print','GET');
 $request->setUserResolver(fn()=>$admin);$request->setLaravelSession($session);$app->instance('request',$request);
 checkGrn($app['router']->getRoutes()->getByName('erp.procurement.grn.print')!==null,'Print route missing');
 $v=$ctrl->printReceipt($request,(int)$receipt->id);$html=$v->render();
 checkGrn(str_contains($html,'GOODS RECEIPT NOTE')&&str_contains($html,'NARRATION / REMARKS')&&str_contains($html,e($receipt->grn_no)),'Missing print header');
 checkGrn(str_contains($html,'NOT A TAX INVOICE')&&str_contains($html,'PENDING'),'Missing bill request terms');
 $expected=DB::table('am260_grn_lines')->where('grn_id',$receipt->id)->count();
 checkGrn($v->getData()['lines']->count()===$expected,'Missing receipt line');
 if(trim((string)$receipt->notes)!=='')checkGrn(str_contains($html,e(trim((string)$receipt->notes))),'Missing narration');
 $detail=$ctrl->showReceipt($request,(int)$receipt->id)->render();
 checkGrn(str_contains($detail,'Vendor Bill Request')&&str_contains($detail,'Narration / Remarks'),'Missing detail controls');
 $r=\Illuminate\Http\Request::create('/erp/procurement/receive','GET');
 $r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);
 $form=$ctrl->newReceipt($r)->render();
 checkGrn(str_contains($form,'<textarea name="notes"')&&str_contains($form,'Narration / Remarks'),'Missing narration input');
 $edit=$ctrl->editReceipt($request,(int)$receipt->id)->render();
 checkGrn(str_contains($edit,'Narration / Delivery Notes')&&str_contains($edit,'name="notes"'),'Missing edit input');
 $idx=$ctrl->index($request)->render();
 checkGrn(str_contains($idx,route('erp.procurement.grn.print',['grn'=>$receipt->id])),'Missing register print action');
 echo "GRN_NARRATION_PRINT_RENDER_PASS; RECEIVE_EDIT_DETAIL_REGISTER; NO_DB_WRITES\n";
}finally{DB::rollBack();}

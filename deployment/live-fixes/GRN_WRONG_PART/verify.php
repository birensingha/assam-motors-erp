<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
function check($ok,$m){if(!$ok)throw new RuntimeException($m);}
check(basename(getcwd())==='assam-erp-staging','Staging only');
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$app['auth']->setUser($admin);$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
$ctrl=$app->make(\App\Http\Controllers\Web\AdminProcurementGrnController::class);
function req($name){
 global $app,$admin,$session;
 $route=app('router')->getRoutes()->getByName($name);
 $r=Request::create(route($name,['grn'=>28]),'GET');$r->setLaravelSession($session);$route->bind($r);$r->setRouteResolver(fn()=>$route);$app->instance('request',$r);$app['url']->setRequest($r);$r->setUserResolver(fn()=>$admin);return $r;
}
$g=DB::table('am260_grns')->where('id',28)->first();check($g&&$g->grn_no==='GRN-261216130842-HEYQH6L','Target GRN mismatch');
$wrong=DB::table('am260_grn_lines')->where('grn_id',28)->where('part_master_id',487)->first();
$right=DB::table('am260_grn_lines')->where('grn_id',28)->where('part_master_id',3)->first();
check($wrong&&(float)$wrong->qty_received===0.0&&$right&&(float)$right->qty_received===1.0,'Target corrected quantities changed');
$m=DB::table('inventory_movements')->where('reference_no',$g->grn_no)->where('part_master_id',487);
check((float)(clone $m)->sum('qty_in')===(float)(clone $m)->sum('qty_out'),'Wrong item reversal mismatch');
echo "GRN_REMOVE_EXISTING_AIR_FILTER_REVERSAL_VERIFIED\n";
$html=$ctrl->editReceipt(req('erp.procurement.grn.edit'),28)->render();
foreach(['am-grn-remove','data-original-qty','Removed — audit retained','Delete','Undo','physical_verified','name="reason"'] as $n)check(str_contains($html,$n),'Missing edit control');
check(str_contains($html,'AM-0487'),'Historical editable row missing');
echo "GRN_REMOVE_EDIT_BUTTON_AND_AUDIT_RENDER_PASS\n";
$html=$ctrl->showReceipt(req('erp.procurement.grn.show'),28)->render();
$pos=strpos($html,'GRN Item Correction History (Audit)');check($pos!==false,'History missing');
$active=substr($html,0,$pos);
check(!str_contains($active,'AM-0487')&&str_contains($active,'AM-0003'),'Active detail includes removed item or missing replacement');
check(str_contains(substr($html,$pos),'Air Filter'),'Historical correction missing');
echo "GRN_REMOVE_ACTIVE_DETAIL_AND_HISTORY_PASS\n";
$html=$ctrl->printReceipt(req('erp.procurement.grn.print'),28)->render();
check(!str_contains($html,'AM-0487')&&str_contains($html,'AM-0003'),'Print active item mismatch');
echo "GRN_REMOVE_PRINT_PASS\nGRN_REMOVE_READ_ONLY_VERIFICATION_PASS\n";

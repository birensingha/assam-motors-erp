<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
function checkMatch($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
 $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
 checkMatch($admin,'Missing admin');
 $session=$app->make('session')->driver();$session->start();\Illuminate\Support\Facades\Auth::setUser($admin);
 $app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
 $ctrl=$app->make(\App\Http\Controllers\Web\AdminProcurementGrnController::class);
 $read=function(array $data)use($app,$admin,$session,$ctrl){$r=Request::create('/erp/procurement/bills/new','GET',$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);return $ctrl->newBill($r);};
 $target='AS01FQ6349';
 $actual=DB::table('am260_grn_lines as l')->join('am260_grns as g','g.id','=','l.grn_id')->join('workshop_vendors as v','v.id','=','g.vendor_id')->join('parts_master as p','p.id','=','l.part_master_id')->join('job_cards as jc','jc.id','=','l.job_card_id')->whereRaw("REGEXP_REPLACE(UPPER(jc.vehicle_reg_no),'[^A-Z0-9]','')=?",[$target])->get(['l.id','g.id as grn_id','g.grn_no','g.receipt_date','g.status','v.vendor_name','g.vendor_id','jc.job_no','p.part_name','p.part_code','l.qty_received','l.qty_billed']);
 $view=$read(['q'=>$target]);$hits=$view->getData()['grnLookup'];$html=$view->render();
 checkMatch(str_contains($html,'GRN Search Results')&&str_contains($html,'Search GRN / Item / Vehicle / Job Card'),'Global search missing');
 foreach($actual as $row)checkMatch($hits->contains('id',$row->id),'Target vehicle missing');
 echo 'GRN_MATCH_TARGET '.json_encode($actual->take(20),JSON_UNESCAPED_UNICODE).PHP_EOL;
 $fixture=$actual->first()??DB::table('am260_grn_lines as l')->join('am260_grns as g','g.id','=','l.grn_id')->join('parts_master as p','p.id','=','l.part_master_id')->leftJoin('job_cards as jc','jc.id','=','l.job_card_id')->whereRaw('l.qty_received-l.qty_billed>0.0005')->select(['l.id','g.vendor_id','g.grn_no','p.part_code','p.part_name','jc.job_no','jc.vehicle_reg_no'])->first();
 checkMatch($fixture,'No GRN test fixture');
 foreach(array_filter([$fixture->grn_no,$fixture->part_code,$fixture->part_name,$fixture->job_no]) as $term){
  $v=$read(['q'=>$term,'vendor_id'=>$fixture->vendor_id]);
  checkMatch($v->getData()['grnLookup']->contains('id',$fixture->id),'Lookup mismatch');
  checkMatch($v->getData()['grnLookup']->every(fn($l)=>(int)$l->vendor_id===(int)$fixture->vendor_id),'Vendor scope mismatch');
 }
 $v=$read(['q'=>$target,'vendor_id'=>$fixture->vendor_id]);$html=$v->render();
 checkMatch(str_contains($html,'id="am-grn-match-filter"')&&str_contains($html,'data-grn-search=')&&str_contains($html,'row.hidden=!(hit||check.checked)'),'Live filtering missing');
 checkMatch(!preg_match('~<input[^>]+name="lines\[\d+\]\[selected\]"[^>]+\bchecked\b~',$html),'Items preselected unexpectedly');
 checkMatch(str_contains($html,'input.disabled=!check.checked'),'Unselected fields not guarded');
 echo "GRN_MATCH_SEARCH_RENDER_PASS; ITEM_CODE_NAME_JOB_GRN_VENDOR_SCOPE; EXPLICIT_SELECTION; NO_DB_WRITES\n";
}finally{DB::rollBack();}

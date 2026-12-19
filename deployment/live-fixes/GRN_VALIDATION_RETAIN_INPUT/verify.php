<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
function mustRetain($condition,$message){if(!$condition)throw new RuntimeException($message);}
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
 $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
 $vendor=DB::table('workshop_vendors')->where('active',1)->first();
 $parts=DB::table('parts_master')->whereRaw("LOWER(TRIM(COALESCE(active,''))) IN ('yes','1','active','true')")->limit(2)->get();
 mustRetain($admin&&$vendor&&$parts->count()===2,'Fixture missing');
 $session=$app->make('session')->driver();$session->start();\Illuminate\Support\Facades\Auth::setUser($admin);
 $ctrl=$app->make(\App\Http\Controllers\Web\AdminProcurementGrnController::class);
 $req=function($verb,$data=[])use($app,$admin,$session){$r=Request::create('/erp/procurement/receive',$verb,$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);return $r;};
 $p=$parts[0];$q=$parts[1];$label=$p->part_code.' | '.$p->part_name;$label2=$q->part_code.' | '.$q->part_name;
 $data=['vendor_id'=>$vendor->id,'challan_no'=>'QA-RETAIN-INPUT','challan_date'=>'2026-12-16','receipt_date'=>'2026-12-16','notes'=>'Retained overall narration','opening_acknowledged'=>'1','lines'=>[
  0=>['part_master_id'=>$p->id,'part_search_label'=>$label,'item_description'=>'First description','qty'=>'2.500','unit_cost'=>'123.45'],
  3=>['part_master_id'=>$p->id,'part_search_label'=>$label,'item_description'=>'Duplicate description','qty'=>'1.000','unit_cost'=>'54.32'],
  7=>['part_master_id'=>$q->id,'part_search_label'=>$label2,'item_description'=>'Third description','qty'=>'4.000','unit_cost'=>'88.00'],
 ]];
 $error=null;
 try{$ctrl->postReceipt($req('POST',$data));}catch(\Illuminate\Validation\ValidationException $e){$error=$e;}
 mustRetain($error&&str_contains(implode(' ',array_merge(...array_values($error->errors()))),'same Part'),'Duplicate validation not preserved');
 $session->flashInput($data);
 $bag=new \Illuminate\Support\ViewErrorBag;$bag->put('default',$error->validator->errors());$app->make('view')->share('errors',$bag);
 $html=$ctrl->newReceipt($req('GET'))->render();
 foreach(['QA-RETAIN-INPUT','Retained overall narration','First description','Duplicate description','Third description','123.45','54.32','88.00','name="lines[0][qty]"','name="lines[3][qty]"','name="lines[7][qty]"','name="lines[3][part_master_id]"','data-grn-validation-replay="1"','Your submitted GRN entries are retained below'] as $v)mustRetain(str_contains($html,e($v))||str_contains($html,$v),'Missing replay value: '.$v);
 mustRetain(!str_contains($html,'if(!tbody.children.length)location.reload()'),'Remove-row reset remains');
 mustRetain(str_contains($html,'refreshNext()'),'Restored row numbering missing');
 echo "GRN_RETAIN_INPUT_RENDER_PASS; DUPLICATE_REJECTED; THREE_ROWS_HEADER_DESCRIPTION_QTY_RATE_RETAINED; NO_DB_WRITES\n";
}finally{DB::rollBack();}

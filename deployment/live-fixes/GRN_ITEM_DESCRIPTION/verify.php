<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
function checkGrnDescription($x,$msg){if(!$x)throw new RuntimeException($msg);}
$controller=$app->make(\App\Http\Controllers\Web\AdminProcurementGrnController::class);
$ref=new ReflectionClass($controller);
$method=$ref->getMethod('postReceipt');
$source=implode('',array_slice(file($method->getFileName()),$method->getStartLine()-1,$method->getEndLine()-$method->getStartLine()+1));
checkGrnDescription(!preg_match('/\b(dispatch|event|notify|mail|curl|exec|shell_exec|file_put_contents|commit|statement|unprepared)\s*\(/i',$source),'Unexpected posting side effects');
$tables=DB::select("SELECT TABLE_NAME AS n, ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'");
foreach($tables as $t)checkGrnDescription(strtoupper((string)$t->e)==='INNODB','Nontransactional table; stop test');
$tested=['am260_grns','am260_grn_lines','parts_master','inventory_movements','am262_grn_opening_exceptions'];
foreach($tested as $t)checkGrnDescription(!DB::select("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?",[$t]),'Unexpected trigger on tested table');
$admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
$vendor=DB::table('workshop_vendors')->where('active',1)->first();
$part=DB::table('parts_master')->whereRaw("LOWER(TRIM(COALESCE(active,''))) IN ('yes','1','active','true')")->whereNotNull('stock_qty')->where('stock_qty','>=',0)->first();
checkGrnDescription($admin&&$vendor&&$part,'Missing staging fixture');
$session=$app->make('session')->driver();$session->start();
\Illuminate\Support\Facades\Auth::setUser($admin);
$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
$makeRequest=function($path,$verb='GET',$data=[])use($app,$admin,$session){
 $r=Request::create($path,$verb,$data);$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);return $r;
};
$r=$makeRequest('/erp/procurement/receive');
$form=$controller->newReceipt($r)->render();
checkGrnDescription(str_contains($form,'Item Description / Remarks')&&str_contains($form,'name="lines[0][item_description]"'),'Missing normal inward field');
echo "GRN_ITEM_DESCRIPTION_FORM_RENDER_PASS\n";
$tag='GRN-DESC-QA-'.strtoupper(bin2hex(random_bytes(8)));
$description='QA item description <test> / vendor delivery';
$before=(string)$part->stock_qty;
$counts=[];
foreach($tested as $t)$counts[$t]=DB::table($t)->count();
DB::beginTransaction();
try{
 $part=DB::table('parts_master')->where('id',$part->id)->lockForUpdate()->first();
 $before=(string)$part->stock_qty;
 $data=['vendor_id'=>$vendor->id,'challan_no'=>$tag,'challan_date'=>now()->toDateString(),'receipt_date'=>now()->toDateString(),'notes'=>'Rollback-only GRN description test','lines'=>[['part_master_id'=>$part->id,'qty'=>1,'unit_cost'=>0,'item_description'=>$description]]];
 $bad=$data;$bad['lines'][0]['item_description']=str_repeat('x',501);
 try{$controller->postReceipt($makeRequest('/erp/procurement/receive','POST',$bad));throw new RuntimeException('Overlength description accepted');}catch(\Illuminate\Validation\ValidationException $e){checkGrnDescription(isset($e->errors()['lines.0.item_description']),'Unexpected validation error');}
 $controller->postReceipt($makeRequest('/erp/procurement/receive','POST',$data));
 $g=DB::table('am260_grns')->where('vendor_id',$vendor->id)->where('challan_no',$tag)->first();
 checkGrnDescription($g,'Receipt save missing');
 $line=DB::table('am260_grn_lines')->where('grn_id',$g->id)->first();
 checkGrnDescription($line&&$line->item_description===$description,'Description not saved');
 checkGrnDescription(abs((float)DB::table('parts_master')->where('id',$part->id)->value('stock_qty')-(float)$before-1)<0.0005,'Unexpected stock delta');
 checkGrnDescription(DB::table('inventory_movements')->where('reference_no',$g->grn_no)->where('movement_type','GRN_RECEIPT_IN')->count()===1,'Expected one stock movement');
 checkGrnDescription(DB::table('parts_master')->where('id',$part->id)->value('part_name')===$part->part_name,'Master name changed');
 $show=$controller->showReceipt($makeRequest('/erp/procurement/grn/'.$g->id),(int)$g->id)->render();
 $print=$controller->printReceipt($makeRequest('/erp/procurement/grn/'.$g->id.'/print'),(int)$g->id)->render();
 checkGrnDescription(str_contains($show,e($description))&&str_contains($print,e($description)),'Description missing or unescaped in detail or print');
 checkGrnDescription(!str_contains($print,$description),'Unsafe raw description in print');
 echo "GRN_ITEM_DESCRIPTION_DETAIL_PRINT_PASS; VALIDATION_PASS; STOCK_ONCE_PASS\n";
}finally{while(DB::transactionLevel()>0)DB::rollBack();}
checkGrnDescription(!DB::table('am260_grns')->where('challan_no',$tag)->exists(),'Rollback failed');
checkGrnDescription(abs((float)DB::table('parts_master')->where('id',$part->id)->value('stock_qty')-(float)$before)<0.0005,'Stock rollback failed');
echo "GRN_ITEM_DESCRIPTION_POST_ROLLBACK_PASS; NO_TEST_ROWS_RETAINED\n";

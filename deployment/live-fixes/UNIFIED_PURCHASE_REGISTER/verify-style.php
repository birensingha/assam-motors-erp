<?php
// Actual staging read-only purchase register checks.
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Http\Controllers\Web\AdminPurchasePageController;
use App\Services\PurchaseService;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'PURCHASE_REGISTER_VERIFY_FAIL: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$c=app(AdminPurchasePageController::class);$service=app(PurchaseService::class);
function page(array $query=[],$render=false){
 global $app,$user,$c,$service;
 $req=Request::create('/erp/purchases','GET',$query);
 $req->setUserResolver(fn()=>$user);
 $route=\Illuminate\Support\Facades\Route::getRoutes()->getByName('erp.purchases.index');
 $req->setRouteResolver(fn()=>$route);$app->instance('request',$req);
 $view=$c->index($req,$service);$data=$view->getData();
 if($render){$html=$view->render();foreach(['Purchase Type','Document Type','Gross Purchase','Net Purchase','Purchase Returns (Less)','OSL Purchase','Parts Purchase','am-column-widths-script','ampr-hero','ampr-stats','ampr-filters','ampr-table','Parts Purchase Register','OSL Purchase Register','ampr-procurement'] as $token)check(str_contains($html,$token),'Missing rendered control '.$token);}
 return $data;
}
function independentlyTotal($type='',$doc='all',$from='',$to=''){
 $q=DB::table('workshop_purchases')->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'");
 if($type)$q->where('purchase_type',$type);
 if($from)$q->whereDate('purchase_date','>=',$from);
 if($to)$q->whereDate('purchase_date','<=',$to);
 $all=$q->get(['id','purchase_batch_no','total_amount']);$groups=$all->groupBy(fn($r)=>$r->purchase_batch_no?'B:'.$r->purchase_batch_no:'P:'.$r->id);
 $headers=DB::table('workshop_purchase_batches')->get(['batch_no','grand_total'])->keyBy('batch_no');
 $gross=0;$count=0;$returns=0;
 if($doc!=='return')foreach($groups as $g){$h=$headers->get((string)$g->first()->purchase_batch_no);$gross+=$h && $h->grand_total!==null?(float)$h->grand_total:round((float)$g->sum('total_amount'),2);$count++;}
 if($doc!=='purchase'){
  $q=DB::table('am_purchase_returns');if($type)$q->where('purchase_type',$type);if($from)$q->whereDate('return_date','>=',$from);if($to)$q->whereDate('return_date','<=',$to);
  $count+=$q->count();$returns=(float)$q->where('record_status','POSTED')->sum('grand_total');
 }
 return [$count,round($gross,2),round($returns,2),round($gross-$returns,2)];
}
function validatePage($params,$render=false){
 $d=page($params,$render);$s=$d['summary'];$p=$d['rows'];
 [$count,$gross,$returns,$net]=independentlyTotal($params['type']??'',$params['document']??'all',$params['from']??'',$params['to']??'');
 check((int)$p->total()===$count && (int)$s['document_count']===$count,'Count mismatch');
 check(abs($s['gross_total']-$gross)<.011 && abs($s['return_total']-$returns)<.011 && abs($s['net_total']-$net)<.011,'Total mismatch');
 $seen=[];
 foreach($p as $r){
  $k=!empty($r['return_id'])?'R:'.$r['return_id']:(!empty($r['purchase_batch_no'])?'B:'.$r['purchase_batch_no']:'P:'.$r['id']);
  check(!isset($seen[$k]),'Duplicate bill');$seen[$k]=true;
  if(!empty($params['type']))check($r['purchase_type']===$params['type'],'Wrong purchase type');
  if(($params['document']??'all')==='return')check(!empty($r['return_id']),'Purchase in return-only report');
  if(($params['document']??'all')==='purchase')check(empty($r['return_id']),'Return in bill-only report');
  if(!empty($r['return_id']))check((float)$r['total_amount']<=0,'Positive return');
 }
 echo 'PURCHASE_FILTER_PASS '.json_encode($params).' DOCUMENTS='.$count.' GROSS='.$gross.' RETURNS='.$returns.' NET='.$net.PHP_EOL;
 return $d;
}
$all=validatePage([],true);
foreach(['PART','OSL'] as $type)foreach(['all','purchase','return'] as $doc)validatePage(['type'=>$type,'document'=>$doc]);
$date=DB::table('workshop_purchases')->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")->max('purchase_date');
if($date){validatePage(['from'=>$date,'to'=>$date]);}
if($all['rows']->total()>50){$p=page(['page'=>2]);check($p['summary']===$all['summary'],'Page two summary changed');echo "PURCHASE_PAGINATION_TOTALS_PASS\n";}
$batch=DB::table('workshop_purchases')->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")->whereNotNull('purchase_batch_no')->where('purchase_batch_no','<>','')->select('purchase_batch_no')->groupBy('purchase_batch_no')->havingRaw('COUNT(*)>1')->first();
if($batch){
 $line=DB::table('workshop_purchases')->where('purchase_batch_no',$batch->purchase_batch_no)->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")->first();
 $d=page(['q'=>$line->purchase_no,'document'=>'purchase']);
 $row=collect($d['rows']->items())->firstWhere('purchase_batch_no',$batch->purchase_batch_no);
 check($row!==null,'Search lost whole bill');
 $qty=DB::table('workshop_purchases')->where('purchase_batch_no',$batch->purchase_batch_no)->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")->count();
 check($row['item_count']===$qty,'Search truncated bill lines');
 echo "PURCHASE_SEARCH_WHOLE_BILL_PASS\n";
}
echo "PURCHASE_REGISTER_REAL_READ_ONLY_TESTS_COMPLETE\n";

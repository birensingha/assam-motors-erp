<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\Paginator;
use App\Http\Controllers\Web\AdminNativeModuleController;
if(!str_ends_with(basename(getcwd()),'staging'))throw new RuntimeException('Staging only');
function requireCheck($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
requireCheck(Schema::hasColumns('parts_master',['vehicle_make','vehicle_model']),'Expected persistent fitment fields missing');
$app['session']->driver()->start();
$m=new ReflectionMethod(AdminNativeModuleController::class,'partsMasterSearchQuery');
$m->setAccessible(true);
$c=app(AdminNativeModuleController::class);
$q=fn($s)=>$m->invoke($c,$s);
function renderPage($page,$term){
    $page->withPath('/erp/parts')->appends(['q'=>$term]);
    $html=view('admin.native.parts-results',['rows'=>$page,'q'=>$term])->render();
    requireCheck(str_contains($html,'Vehicle Make / Model'),'Vehicle column missing');
    requireCheck(substr_count($html,'data-am-vehicle-fitment')===$page->count(),'Fitment cell count mismatch');
    requireCheck(str_contains($html,'partEdit')||$page->isEmpty(),'Part edit actions missing');
    return $html;
}
function fitmentTexts($html){
    preg_match_all('/<td data-am-vehicle-fitment[^>]*>(.*?)<\/td>/s',$html,$m);
    return array_map(fn($s)=>trim(html_entity_decode(strip_tags($s), ENT_QUOTES|ENT_HTML5,'UTF-8')),$m[1]);
}
function checkRows($page,$html){
    $cells=fitmentTexts($html);
    foreach($page->values() as $i=>$r){
        $make=trim((string)($r->vehicle_make??''));
        $model=trim((string)($r->vehicle_model??''));
        if($make===''&&$model===''){
            requireCheck(str_contains($cells[$i],'Not assigned'),'Missing fitment not explicitly marked');
        }else{
            requireCheck(str_contains($cells[$i],$make!==''?$make:'Make not set'),'Make not rendered');
            requireCheck(str_contains($cells[$i],$model!==''?$model:'Model not set'),'Model not rendered');
        }
    }
}
$all=$q('')->simplePaginate(50,['*'],'page',1);
requireCheck($all->count()>0,'No master items');
checkRows($all,renderPage($all,''));
echo "PARTS_VEHICLE_GENERAL_RESULTS_RENDER_PASS\n";
$handle=$q('handle')->simplePaginate(50,['*'],'page',1);
checkRows($handle,renderPage($handle,'handle'));
$assigned=$handle->filter(fn($r)=>trim((string)$r->vehicle_make)!==''&&trim((string)$r->vehicle_model)!=='')->count();
echo 'HANDLE_PAGE_ROWS='.$handle->count().' HANDLE_MAKE_MODEL_ASSIGNED='.$assigned.PHP_EOL;
foreach($handle as $r){
    echo 'HANDLE_PART '.json_encode(['code'=>$r->part_code,'make'=>$r->vehicle_make,'model'=>$r->vehicle_model],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;
}
$sample=DB::table('parts_master')->whereRaw("TRIM(COALESCE(vehicle_make,'')) <> ''")->whereRaw("TRIM(COALESCE(vehicle_model,'')) <> ''")->first();
if($sample){
    $page=new Paginator([$sample],50,1);
    checkRows($page,renderPage($page,''));
    $term=trim($sample->vehicle_model);
    requireCheck($q($term)->where('id',$sample->id)->exists(),'Make/model search did not find linked part');
    echo "PARTS_VEHICLE_SAVED_SAMPLE_AND_MODEL_SEARCH_PASS\n";
}else{
    echo "PARTS_VEHICLE_NO_FULLY_ASSIGNED_SAMPLE_EXISTS\n";
}
$fake=clone $all->first();
$fake->vehicle_make=null;
$fake->vehicle_model=null;
$page=new Paginator([$fake],50,1);
checkRows($page,renderPage($page,''));
echo "PARTS_VEHICLE_MISSING_VALUES_RENDER_PASS\n";
$fake->vehicle_make='Test <make>';
$fake->vehicle_model='Test & model';
$page=new Paginator([$fake],50,1);
$html=renderPage($page,'');
checkRows($page,$html);
requireCheck(str_contains($html,'Test &lt;make&gt;')&&str_contains($html,'Test &amp; model'),'HTML escaping failed');
echo "PARTS_VEHICLE_ESCAPING_PASS\n";
$empty=new Paginator([],50,1);
renderPage($empty,'none');
echo "PARTS_VEHICLE_EMPTY_RESULTS_PASS; READ_ONLY\n";

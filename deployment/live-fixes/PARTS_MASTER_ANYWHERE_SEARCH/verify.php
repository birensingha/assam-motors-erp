<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Web\AdminNativeModuleController;
if(!str_ends_with(basename(getcwd()),'staging'))throw new RuntimeException('Staging only');
$m=new ReflectionMethod(AdminNativeModuleController::class,'partsMasterSearchQuery');
$m->setAccessible(true);
$c=app(AdminNativeModuleController::class);
$query=fn($s)=>$m->invoke($c,$s);
$start=microtime(true);
$old=DB::table('parts_master')->orderBy('part_code')->limit(800)->get();
$oldMs=round((microtime(true)-$start)*1000,1);
$start=microtime(true);
$page=$query('')->simplePaginate(50,['*'],'page',1);
$newMs=round((microtime(true)-$start)*1000,1);
echo 'OLD_ROWS='.$old->count().' OLD_QUERY_MS='.$oldMs.' NEW_ROWS='.$page->count().' NEW_QUERY_MS='.$newMs.PHP_EOL;
if($page->count()>50)throw new RuntimeException('Page size wrong');
if($old->count()>50&&!$page->hasMorePages())throw new RuntimeException('Missing pagination');
if($page->hasMorePages()){
 $next=$query('')->simplePaginate(50,['*'],'page',2);
 if($page->pluck('id')->intersect($next->pluck('id'))->isNotEmpty())throw new RuntimeException('Duplicate page records');
}
echo "PARTS_PAGINATION_PASS\n";
$sample=DB::table('parts_master')->whereNotNull('part_name')->orderBy('id')->limit(500)->get(['id','part_name','part_code']);
$tested=false;$reverse=false;
foreach($sample as $r){
 $words=preg_split('/\s+/u',trim($r->part_name),-1,PREG_SPLIT_NO_EMPTY);
 foreach($words as $word){
  if(mb_strlen($word)<5)continue;
  $needle=mb_substr($word,1,3);
  if(!$query($needle)->where('id',$r->id)->exists())throw new RuntimeException('Middle matching failed');
  if(!$query(mb_strtoupper($needle))->where('id',$r->id)->exists())throw new RuntimeException('Case matching failed');
  $tested=true;break;
 }
 if(count($words)>=2){
  $term=implode(' ',array_reverse($words));
  if(!$query($term)->where('id',$r->id)->exists())throw new RuntimeException('Reverse words failed');
  $reverse=true;
 }
 if($tested&&$reverse)break;
}
if(!$tested||!$reverse)throw new RuntimeException('No sufficient master samples');
echo "PARTS_MIDDLE_CASE_AND_REVERSE_WORD_MATCH_PASS\n";
$page->withPath('/erp/parts')->appends(['q'=>'']);
if($page->count()){
 $app['session']->driver()->start();
 $html=view('admin.native.parts-results',['rows'=>$page,'q'=>''])->render();
 if(!str_contains($html,'table-card')||!str_contains($html,'partEdit')||str_contains($html,'<html'))throw new RuntimeException('Partial rendering failed');
 echo 'PARTS_RESULTS_ONLY_RENDER_PASS BYTES='.strlen($html).PHP_EOL;
}
echo "PARTS_READ_ONLY_VERIFICATION_COMPLETE\n";

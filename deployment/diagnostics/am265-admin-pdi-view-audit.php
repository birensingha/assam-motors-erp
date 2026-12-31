<?php
declare(strict_types=1);
$root = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$root || basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) {
 fwrite(STDERR,"STOP_NOT_STAGING_ROOT\n"); exit(2);
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$kernel=$app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$out=[];
foreach(['am265_pdi_orders','am265_pdi_answers','am265_pdi_photos','am265_pdi_template_audit'] as $t){
 if(Schema::hasTable($t)) $out[$t.'_columns']=Schema::getColumnListing($t);
}
if(Schema::hasTable('am265_pdi_orders')){
 $p=DB::table('am265_pdi_orders')->where('id',1)->first();
 if($p){
  $d=(array)$p;
  $keys=['id','order_no','customer_id','customer_name_snapshot','vehicle_id','job_card_id','delivery_condition','template_code','vehicle_fuel_snapshot','vehicle_label_snapshot','status','inspector_id','reviewed_by','reviewed_at','review_notes','recommendation','template_version'];
  $out['pdi_1_metadata']=array_intersect_key($d,array_flip($keys));
  if(!empty($p->job_card_id)&&Schema::hasTable('job_cards')){
   $j=DB::table('job_cards')->where('id',$p->job_card_id)->first();
   $out['pdi_1_job_card_columns']=$j?array_keys((array)$j):[];
  }
  if(Schema::hasTable('am265_pdi_answers')){
   $out['pdi_1_answer_sample']=DB::table('am265_pdi_answers')->where('pdi_order_id',1)->orderBy('id')->limit(2)->get()->map(function($a){
    $d=(array)$a; return array_intersect_key($d,array_flip(['id','point_key','point_label','category','required','status','reading','remarks','photo_path','photo_url','created_at','updated_at']));
   })->all();
  }
 }
}
foreach([
 'resources/views/pdi-sale/show.blade.php',
 'app/Http/Controllers/Web/Am265PdiSaleController.php'
] as $f){
 $p=$root.'/'.$f;
 if(is_file($p)){
  $lines=explode("\n",file_get_contents($p));
  if(str_ends_with($f,'show.blade.php')) $out['deployed_show_view_excerpt']=array_slice($lines,0,min(20,count($lines)));
  else{
   $s=null; foreach($lines as $i=>$line) if(str_contains($line,'public function show')){$s=$i;break;}
   $out['deployed_controller_show_excerpt']=$s===null?[]:array_slice($lines,$s,25);
  }
 }
}
echo "AM265_ADMIN_PDI_VIEW_AUDIT\n".json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n";

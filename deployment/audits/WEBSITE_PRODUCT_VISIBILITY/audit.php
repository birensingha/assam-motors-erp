<?php
declare(strict_types=1);
$root=getcwd();
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
foreach(DB::select('SHOW TABLES') as $row){
 $table=(string)array_values((array)$row)[0];
 if(!preg_match('/product|fitment/i',$table))continue;
 $cols=Schema::getColumnListing($table);
 echo 'TABLE '.$table.' COLS '.implode(',',$cols).' COUNT '.DB::table($table)->count()."\n";
 $allowed=array_values(array_intersect($cols,['id','product_id','name','brand','part_no','price','mrp','off','stock','active','is_active','status','featured','is_featured','universal_product','img','image','make_name','model_name','year_from','year_to','variant_name','fuel_type']));
 if(in_array('product_id',$cols,true))$q=DB::table($table)->where('product_id',12);
 elseif(in_array('id',$cols,true))$q=DB::table($table)->where('id',12);
 else continue;
 if($allowed)echo 'TARGET '.$table.' '.json_encode($q->get($allowed),JSON_UNESCAPED_SLASHES)."\n";
}
$roots=['staging'=>$root.'/public/legacy','production'=>dirname($root).'/public_html'];
foreach($roots as $site=>$path){
 echo "SITE $site ROOT_EXISTS=".(int)is_dir($path)."\n";
 foreach(['api/get-products.php','admin/get-all-products.php','admin/update-product.php','admin/add-product.php','admin/product-fitment.php'] as $relative){
  $file=$path.'/'.$relative;
  if(!is_file($file)){echo "MISSING $site $relative\n";continue;}
  echo "SOURCE $site $relative\n";
  foreach(file($file) as $i=>$line){
   if(preg_match('/password|secret|token|authorization|private.key|api.key/i',$line))continue;
   echo ($i+1).':'.rtrim($line)."\n";
  }
 }
}
$pdi=$root.'/app/Http/Controllers/Web/Am265PdiSaleController.php';
if(is_file($pdi)){
 echo "PDI_CURRENT_SOURCE\n";
 foreach(file($pdi) as $i=>$line){
  if(preg_match('/am_customer_master|am_vehicle_master|am_erp_customers|customer_vehicles|selectedCustomerId|Strict canonical|function (vehicle|selection|options|customerRows)|jobCustomerId|vehicle_id.*!==/',$line))echo ($i+1).':'.trim($line)."\n";
 }
}
echo "PRODUCT_VISIBILITY_READONLY_COMPLETE\n";

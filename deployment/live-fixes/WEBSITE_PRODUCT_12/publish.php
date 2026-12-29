<?php
declare(strict_types=1);
// Publish only the explicitly requested existing product. No catalogue-wide changes.
$root=getcwd();
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$public=realpath(dirname($root).'/public_html');
if(!$public)throw new RuntimeException('Production public root missing');
$_SERVER['REQUEST_METHOD']='GET';
require_once $public.'/api/product-fitment-core.php';
$pdo=getDB();
$erp=Illuminate\Support\Facades\DB::connection()->getPdo();
$identity=fn($db)=>$db->query('SELECT DATABASE() AS db, @@hostname AS server')->fetch(PDO::FETCH_ASSOC);
if($identity($pdo)!==$identity($erp))throw new RuntimeException('STOP: Website and ERP product databases differ; separate review required');
$pdo->beginTransaction();
try{
 $q=$pdo->prepare('SELECT * FROM products WHERE id=? FOR UPDATE');$q->execute([12]);$p=$q->fetch(PDO::FETCH_ASSOC);
 if(!$p||$p['part_no']!=='93860-02510'||$p['name']!=='SWITCH ASSY-BACK GEAR LAMP'
   ||$p['status']!=='active'||(float)$p['price']!==1103.0||(float)$p['mrp']!==2206.0)
   throw new RuntimeException('STOP: Product identity, status or price changed');
 $rules=$pdo->prepare('SELECT * FROM product_fitment_rules WHERE product_id=?');$rules->execute([12]);$fitment=$rules->fetchAll(PDO::FETCH_ASSOC);
 if(!$fitment&&!$p['universal_product'])throw new RuntimeException('STOP: Fitment rules required');
 $image=(string)$p['image'];
 if(!preg_match('#^images/[A-Za-z0-9_.-]+$#D',$image))throw new RuntimeException('STOP: Unexpected image path');
 $source=realpath($root.'/public/legacy/'.$image);
 if(!$source||!is_file($source)||!getimagesize($source))throw new RuntimeException('STOP: Uploaded product photo missing or invalid');
 $destination=$public.'/'.$image;
 $backup=$root.'/storage/app/am-backups/WEBSITE_PRODUCT_12_20261229';
 if(!is_dir($backup)&&!mkdir($backup,0700,true))throw new RuntimeException('Cannot create backup');
 $record=json_encode(['product'=>$p,'fitment_rules'=>$fitment,'published_at'=>date(DATE_ATOM)],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
 $backupFile=$backup.'/before.json';
 if(!is_file($backupFile)){
  if(file_put_contents($backupFile,$record,LOCK_EX)===false)throw new RuntimeException('Cannot save backup');
  chmod($backupFile,0600);
 }
 if(!is_file($destination)){
  if(!is_dir(dirname($destination)))throw new RuntimeException('STOP: Production images folder missing');
  if(!copy($source,$destination))throw new RuntimeException('Cannot publish product photo');
  chmod($destination,0644);
 }elseif(hash_file('sha256',$source)!==hash_file('sha256',$destination)){
  throw new RuntimeException('STOP: Product photo differs between sites');
 }
 $pdo->prepare('UPDATE products SET featured=1 WHERE id=? AND part_no=?')->execute([12,'93860-02510']);
 $pdo->commit();
 echo "PRODUCT_12_PUBLISHED\n";
 echo "PART_NO=93860-02510 PRICE=1103 MRP=2206 FITMENT_RULES=".count($fitment)."\n";
 echo "PRODUCT_IMAGE=".$image."\n";
}catch(Throwable $e){
 if($pdo->inTransaction())$pdo->rollBack();
 throw $e;
}

<?php
declare(strict_types=1);
// Publish the owner's requested product and existing fitment; preserve every other product.
try {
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
$sourceQuery=$erp->prepare('SELECT * FROM products WHERE id=?');
$sourceQuery->execute([12]);$p=$sourceQuery->fetch(PDO::FETCH_ASSOC);
if(!$p||$p['part_no']!=='93860-02510'||$p['name']!=='SWITCH ASSY-BACK GEAR LAMP'
 ||$p['status']!=='active'||(float)$p['price']!==1103.0||(float)$p['mrp']!==2206.0)
 throw new RuntimeException('STOP: Requested source product identity, status or price changed');
$rulesQuery=$erp->prepare('SELECT * FROM product_fitment_rules WHERE product_id=?');
$rulesQuery->execute([12]);$rules=$rulesQuery->fetchAll(PDO::FETCH_ASSOC);
if(!$rules&&!$p['universal_product'])throw new RuntimeException('STOP: Fitment rules required');
$image=(string)$p['image'];
if(!preg_match('#^images/[A-Za-z0-9_.-]+$#D',$image))throw new RuntimeException('STOP: Unexpected image path');
$source=realpath($root.'/public/legacy/'.$image);
$imageBytes=$source&&is_file($source)?file_get_contents($source):file_get_contents('https://staging.assammotors.com/legacy/'.$image);
$imageHash='62715bd43ae099006a161ce2bd2c8f2e66477fb58a0096b4b7394c7a66c64f88';
if($imageBytes===false||!getimagesizefromstring($imageBytes)||hash('sha256',$imageBytes)!==$imageHash)
 throw new RuntimeException('STOP: Uploaded photo missing or changed');
$destination=$public.'/'.$image;
if(!is_dir(dirname($destination)))throw new RuntimeException('STOP: Production images folder missing');
if(is_file($destination)&&$imageHash!==hash_file('sha256',$destination))
 throw new RuntimeException('STOP: Existing photo differs');
$fields=['name','brand','part_no','price','mrp','off','tag','image','description','origin','class','stock','seller','rating','rating_count','delivery_info','category','status','delivery_badge','trust1','trust2','trust3','universal_product'];
$columns=$pdo->query('SHOW COLUMNS FROM products')->fetchAll(PDO::FETCH_COLUMN);
if(array_diff(array_merge($fields,['featured']),$columns))throw new RuntimeException('STOP: Website schema incompatible');
$pdo->beginTransaction();
try{
 $q=$pdo->prepare('SELECT * FROM products WHERE part_no=? FOR UPDATE');$q->execute([$p['part_no']]);$existing=$q->fetchAll(PDO::FETCH_ASSOC);
 if(count($existing)>1)throw new RuntimeException('STOP: Duplicate production part numbers require review');
 $target=$existing[0]??null;
 if($target&&($target['name']!==$p['name']||strtoupper($target['brand'])!==strtoupper($p['brand'])))
  throw new RuntimeException('STOP: Production part number belongs to a different product');
 if($target){
  foreach($fields as $field){
   if((string)$target[$field]!==(string)$p[$field])throw new RuntimeException('STOP: Existing website product differs in '.$field);
  }
 }
 $backup=$root.'/storage/app/am-backups/WEBSITE_PRODUCT_12_20261229';
 if(!is_dir($backup)&&!mkdir($backup,0700,true))throw new RuntimeException('Cannot create private backup');
 $backupFile=$backup.'/publish-before.json';
 if(!is_file($backupFile)){
  $snapshot=json_encode(['source'=>$p,'source_fitment'=>$rules,'production_before'=>$target,'time'=>date(DATE_ATOM)],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
  if(file_put_contents($backupFile,$snapshot,LOCK_EX)===false)throw new RuntimeException('Cannot save backup');
  chmod($backupFile,0600);
 }
 if(!is_file($destination)){
  if(file_put_contents($destination,$imageBytes,LOCK_EX)===false)throw new RuntimeException('Cannot publish uploaded photo');
  chmod($destination,0644);
 }
 if(!$target){
  $insertFields=array_merge($fields,['featured']);
  $quoted=array_map(fn($field)=>chr(96).$field.chr(96),$insertFields);
  $sql='INSERT INTO products ('.implode(',',$quoted).') VALUES ('.implode(',',array_fill(0,count($insertFields),'?')).')';
  $values=array_map(fn($key)=>$p[$key],$fields);$values[]=0;
  $pdo->prepare($sql)->execute($values);
  $targetId=(int)$pdo->lastInsertId();
 }else{$targetId=(int)$target['id'];}
 $fitmentFields=['make_name','model_name','year_from','year_to','variant_name','fuel_type'];
 $currentQuery=$pdo->prepare('SELECT * FROM product_fitment_rules WHERE product_id=?');
 $currentQuery->execute([$targetId]);$current=$currentQuery->fetchAll(PDO::FETCH_ASSOC);
 foreach($rules as $rule){
  $matches=false;
  foreach($current as $existingRule){
   $equal=true;foreach($fitmentFields as $field)if((string)$existingRule[$field]!==(string)$rule[$field])$equal=false;
   if($equal){$matches=true;break;}
  }
  if(!$matches){
   $values=[$targetId];foreach($fitmentFields as $field)$values[]=$rule[$field];
   $pdo->prepare('INSERT INTO product_fitment_rules (product_id,make_name,model_name,year_from,year_to,variant_name,fuel_type) VALUES (?,?,?,?,?,?,?)')->execute($values);
  }
 }
 $pdo->prepare('UPDATE products SET featured=1 WHERE id=? AND part_no=?')->execute([$targetId,$p['part_no']]);
 $pdo->commit();
 $erp->prepare('UPDATE products SET featured=1 WHERE id=? AND part_no=?')->execute([12,$p['part_no']]);
 echo "PRODUCT_PUBLISHED SOURCE_ID=12 WEBSITE_ID=".$targetId."\n";
 echo "PART_NO=93860-02510 PRICE=1103 MRP=2206 FITMENT_RULES=".count($rules)."\n";
 echo "PRODUCT_IMAGE=".$image."\n";
}catch(Throwable $e){
 if($pdo->inTransaction())$pdo->rollBack();
 throw $e;
}

} catch (Throwable $e) {
 file_put_contents('php://stderr', 'PRODUCT_PUBLISH_FAILED: '.$e->getMessage().PHP_EOL);
 exit(1);
}

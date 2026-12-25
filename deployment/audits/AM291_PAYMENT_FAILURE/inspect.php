<?php
declare(strict_types=1);
/** AM291 read-only payment form incident diagnosis, no private log messages.
 * php inspect.php ABSOLUTE_STAGING_ROOT
 */
$root=realpath($argv[1]??'');
if(!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan')){fwrite(STDERR,"AM291_STOP_NOT_STAGING\n");exit(2);}
$targets=[
 'app/Http/Controllers/Web/AdminPaymentVoucherPageController.php',
 'app/Http/Controllers/Web/AdminExpensePaymentPageController.php',
 'app/Http/Controllers/Web/AdminVendorPageController.php',
 'resources/views/payments/create.blade.php',
 'resources/views/payments/index.blade.php',
 'app/Services/ExpensePaymentService.php',
 'app/Services/MultiPurchasePaymentService.php',
 'app/Http/Controllers/Web/AdminPaymentVoucherEditController.php',
 'routes/web.php'
];
foreach($targets as $name){
 $p=$root.'/'.$name;
 if(!is_file($p)){echo "FILE_MISSING ".$name."\n";continue;}
 $lines=file($p,FILE_IGNORE_NEW_LINES);
 echo "FILE ".$name." LINES ".count($lines)."\n";
 $max=($name==='routes/web.php'?35:($name==='resources/views/payments/create.blade.php'?85:65));$count=0;
 foreach($lines as $n=>$line){
  if($count>=$max)break;
  if(!preg_match('/function (store|save|create|submit|update)|->validate\(|Validator::|request_key|\\bsubmit\\b|\\.disabled\\b|\\.setCustomValidity|preventDefault\\(|source_key|source_type|payment_mode|payment_date|amount|payee_type|vendor_id|purchase_ref|payment-voucher|payments\\./i',$line))continue;
  if($name==='resources/views/payments/create.blade.php' && !preg_match('/submit|disabled|request_key|source_key|source_type|payment_mode|payee_type|preventDefault|form|amount|save/i',$line))continue;
  if($name==='routes/web.php' && !preg_match('/payment|vendor/', $line))continue;
  if(preg_match('/secret|password|bearer|private_key|account_number|api_key|authorization|customer_name|phone/i',$line))continue;
  $str=trim($line);
  if(strlen($str)>330)$str=substr($str,0,330).'...';
  echo "SOURCE_LINE ".$name.":".($n+1)." ".$str."\n";$count++;
 }
}
$logs=glob($root.'/storage/logs/laravel*.log')?:[];
rsort($logs);
$since=strtotime('2026-12-23 00:00:00');
$maxErrors=35;
foreach(array_slice($logs,0,4) as $log){
 $size=filesize($log);
 if(!$size)continue;
 $fd=fopen($log,'rb');
 if(!$fd)continue;
 fseek($fd,max(0,$size-2200000),SEEK_SET);
 $buf=stream_get_contents($fd);fclose($fd);
 if(!$buf)continue;
 $lines=explode("\n",$buf);
 $entry='';
 $records=[];
 foreach($lines as $line){
  if(preg_match('/^\[20\d\d-\d\d-\d\d \d\d:\d\d:\d\d\]\s+\w+\.(ERROR|CRITICAL)/',$line)){
   if($entry!=='')$records[]=$entry;
   $entry=$line."\n";
  }elseif($entry!==''){$entry.=$line."\n";}
 }
 if($entry!=='')$records[]=$entry;
 foreach(array_slice($records,-150) as $record){
  $head=explode("\n",$record,2)[0];
  if(!preg_match('/^\[(.*?)\]/',$head,$mt))continue;
  if(($t=strtotime($mt[1]))===false||$t<$since)continue;
  if(!preg_match('/payment|voucher|purchase|allocation|vendor|receipt|validation|SQLSTATE/i',$record))continue;
  $exception='';
  if(preg_match('/\b((?:Illuminate|App|PDO|Error|TypeError|Exception)[A-Za-z0-9_\\\\]*(?:Exception|Error|TypeError|ErrorException))\b/',$head,$m))$exception=$m[1];
  $source='';
  if(preg_match('/\bin ([A-Za-z0-9\/._-]+\.php):([0-9]+)/',$head,$m))$source=basename($m[1]).':'.$m[2];
  elseif(preg_match('/\b([A-Za-z0-9\/._-]+\/(?:app|resources)\/[A-Za-z0-9\/._-]+\.php)\(([0-9]+)\)/',$record,$m))$source=basename($m[1]).':'.$m[2];
  $sqlstate='';
  if(preg_match('/SQLSTATE\[([A-Z0-9]+)\]/',$head,$m))$sqlstate=$m[1];
  echo "ERROR_META ".json_encode(['time'=>$mt[1],'exception'=>$exception,'source'=>$source,'sqlstate'=>$sqlstate],JSON_THROW_ON_ERROR)."\n";
  if(!--$maxErrors)break 2;
 }
}
echo "AM291_READONLY_PAYMENT_INCIDENT_SOURCE_AND_LOGS_COMPLETE\n";

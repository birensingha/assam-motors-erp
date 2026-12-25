<?php
declare(strict_types=1);
/** Read-only source excerpts, limited to purchase/payment mechanics (no .env or data records). */
$root=realpath($argv[1]??'');if(!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan'))exit(2);
$targets=[
 'app/Http/Controllers/Web/AdminPurchasePageController.php'=>[[1,245],[245,390]],
 'app/Services/PurchaseService.php'=>[[205,365],[829,930]],
 'resources/views/purchases/create.blade.php'=>[[1,110],[490,588]],
 'resources/views/purchases/osl-create.blade.php'=>[[1,105],[490,580]],
 'app/Services/ExpensePaymentService.php'=>[[303,431]]
];
foreach($targets as $name=>$ranges){
 $p=$root.'/'.$name;if(!is_file($p))continue;
 $lines=file($p,FILE_IGNORE_NEW_LINES);if(!$lines)continue;
 echo "SOURCE ".$name." COUNT ".count($lines)."\n";
 foreach($ranges as [$start,$end]){
  echo "RANGE ".$start."-".$end."\n";
  for($i=$start;$i<=min($end,count($lines));$i++){
   $s=$lines[$i-1];
   if(preg_match('/password|secret|api.?key|authorization|session\(|getenv\(|config\(|Bearer|<\?=|base64_decode/i',$s))continue;
   echo $i." ".(strlen($s)>350?substr($s,0,350):$s)."\n";
  }
 }
}
echo "AM290_DETAIL_SCAN_PASS\n";

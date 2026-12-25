<?php
declare(strict_types=1);
/* AM291 read-only inspect JS save gates and server POST, not data or passwords. */
$root=realpath($argv[1]??'');if(!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan'))exit(2);
$targets=[
 "app/Http/Controllers/Web/AdminExpensePaymentPageController.php"=>[[191,290]],
 "resources/views/payments/create.blade.php"=>[[560,668],[820,857],[900,1055],[1970,2070],[2110,2280]]
];
foreach($targets as $file=>$segments){
 $p=$root.'/'.$file;if(!is_file($p))continue;$lines=file($p,FILE_IGNORE_NEW_LINES);echo "FILE $file COUNT ".count($lines)."\n";
 foreach($segments as $range){echo "RANGE ".$range[0]."-".$range[1]."\n";
  for($i=$range[0];$i<=min($range[1],count($lines));$i++){
   $s=$lines[$i-1];if(preg_match('/password|secret|api.?key|authorization|account_number/i',$s))continue;
   echo $i.' '.(strlen($s)>410?substr($s,0,410):$s)."\n";
  }
 }
}
echo "AM291_PAYMENT_SOURCE_DETAILS_PASS\n";

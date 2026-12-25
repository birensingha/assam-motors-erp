<?php
declare(strict_types=1);
/* AM291 only categorical database error codes and payment-related stack markers; never print raw messages */
$root=realpath($argv[1]??'');if(!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan'))exit(2);
$log=$root.'/storage/logs/laravel.log';if(!is_file($log)){echo "AM291_NO_LARAVEL_LOG\n";exit(0);}
$f=fopen($log,'rb');fseek($f,max(0,filesize($log)-3000000));
$raw=stream_get_contents($f);fclose($f);$chunks=preg_split('/(?=\[20\d\d-\d\d-\d\d \d\d:\d\d:\d\d\] \w+\.(?:ERROR|CRITICAL):)/',$raw);
foreach(array_slice($chunks,-90) as $chunk){
 $head=explode("\n",$chunk,2)[0];
 if(!preg_match('/^\[([0-9-: ]+)\] /',$head,$m))continue;
 if($m[1]<'2026-12-24 00:00:00')continue;
 if(!preg_match('/QueryException|PDOException|SQLSTATE/i',$head))continue;
 $sqlstate=preg_match('/SQLSTATE\[([A-Z0-9]+)\]/',$head,$v)?$v[1]:'none';
 $driver=preg_match('/(?:General error|Connection refused|Access denied|server has gone away)\s*:?\s*([0-9]{3,5})/i',$head,$v)?$v[1]:'';
 if($driver==='' && preg_match('/SQLSTATE\[[A-Z0-9]+\]: \[([0-9]{3,5})\]/',$head,$v))$driver=$v[1];
 $context=['payment_controller'=>str_contains($chunk,'AdminExpensePaymentPageController'),
   'payment_service'=>str_contains($chunk,'ExpensePaymentService'),
   'vendor_service'=>str_contains($chunk,'VendorService'),
   'multi_payment'=>str_contains($chunk,'MultiPurchasePaymentService'),
   'purchase_service'=>str_contains($chunk,'PurchaseService'),
   'staff_service'=>str_contains($chunk,'StaffPaymentVoucherService')];
 $table=[];
 foreach(['workshop_payment_vouchers','workshop_payment_allocations','workshop_purchases','workshop_vendor_payments','job_cards','staff_attendance'] as $t){
  if(str_contains($head,$t))$table[]=$t;
 }
 echo "AM291_SQL_ERROR_META ".json_encode(['time'=>$m[1],'sqlstate'=>$sqlstate,'driver_code'=>$driver,'payment_context'=>$context,'tables'=>$table],JSON_THROW_ON_ERROR)."\n";
}
echo "AM291_SQL_CODE_AUDIT_COMPLETE\n";

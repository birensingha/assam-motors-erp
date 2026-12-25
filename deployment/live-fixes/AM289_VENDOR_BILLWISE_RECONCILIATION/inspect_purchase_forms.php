<?php
/** Read-only: inspect installed Parts/OSL Purchase form and payment controller source structure. */
declare(strict_types=1);
$root=realpath($argv[1]??'');
if(!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan')){fwrite(STDERR,"AM290_STOP_WRONG_ROOT\n");exit(2);}
foreach(['resources/views','app/Http/Controllers','app/Services'] as $location){
 $dir=$root.'/'.$location;if(!is_dir($dir))continue;
 $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS));
 foreach($iterator as $f){
  if(!$f->isFile()||!preg_match('/\.(php)$/',$f->getFilename()))continue;
  $relative=substr($f->getPathname(),strlen($root)+1);
  if(!preg_match('/purchase|payment|osl|vendor/i',$relative))continue;
  $lines=@file($f->getPathname(),FILE_IGNORE_NEW_LINES);if(!$lines)continue;
  echo 'FILE '.$relative.' LINES '.count($lines)."\n";
  $printed=0;
  foreach($lines as $i=>$l){
   if($printed>=65)break;
   if(!preg_match('/<form|<\/form|@csrf|method=|action=|route\(|Save Purchase|Purchase Entry|function (store|save|create|update)|DB::transaction|workshop_payment_vouchers|workshop_payment_allocations|payment_mode|payment_amount|purchase_ref|grand_total|supplier|<style|<\/style|purchase_batch_no/i',$l))continue;
   $line=trim($l);
   if(strlen($line)>310) $line=substr($line,0,310);
   if(preg_match('/password|token|secret|authorization|api_key|bank_account/i',$line))continue;
   echo 'LINE '.($i+1).' '.$line."\n";$printed++;
  }
 }
}
echo "AM290_READ_ONLY_FORM_AND_CONTROLLER_SCAN_PASS\n";

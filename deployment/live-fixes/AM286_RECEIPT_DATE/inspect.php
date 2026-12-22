<?php
declare(strict_types=1);
/** Read-only investigation of RCPT-2026-00061 receipt date and associated accounting dates. */
$root=realpath($argv[1]??'');
if(!$root || basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan')){
 fwrite(STDERR,"AM286_STOP_NOT_STAGING_ROOT\n");exit(2);
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$receiptNo='RCPT-2026-00061';
$tables=['customer_payments','customer_payment_allocations','customer_ledger','invoices'];
foreach($tables as $table){
 if(!Schema::hasTable($table)){echo "TABLE_MISSING ".$table."\n";continue;}
 $cols=Schema::getColumnListing($table);
 echo "SCHEMA ".$table." ".json_encode($cols,JSON_THROW_ON_ERROR)."\n";
}
$p=DB::table('customer_payments')->where('receipt_no',$receiptNo)->first();
if(!$p){echo "AM286_RECEIPT_NOT_FOUND\n";exit(4);}
$whitelist=['id','receipt_no','receipt_date','payment_date','entry_date','date','created_at','updated_at','posted_at','reversed_at','payment_status','status','reference_kind','reference_type','invoice_id','customer_id','job_card_id','reference_no','total_amount','allocated_amount','amount'];
$subset=fn($o)=>array_intersect_key((array)$o,array_flip($whitelist));
echo "RECEIPT ".json_encode($subset($p),JSON_THROW_ON_ERROR)."\n";
if(Schema::hasTable('customer_payment_allocations')){
 $a=DB::table('customer_payment_allocations')->where('payment_id',$p->id)->get();
 $fields=['id','payment_id','invoice_id','amount','status','created_at','updated_at','allocation_date','reversed_at'];
 echo "ALLOCATIONS ".json_encode($a->map(fn($o)=>array_intersect_key((array)$o,array_flip($fields))),JSON_THROW_ON_ERROR)."\n";
}
if(Schema::hasTable('customer_ledger')){
 $rows=DB::table('customer_ledger')->where('payment_id',$p->id)->get();
 $fields=['id','payment_id','invoice_id','reference_type','reference_id','reference_no','entry_type','entry_date','created_at','updated_at','debit','credit'];
 echo "LEDGER ".json_encode($rows->map(fn($o)=>array_intersect_key((array)$o,array_flip($fields))),JSON_THROW_ON_ERROR)."\n";
}
if(Schema::hasTable('invoices') && $p->invoice_id){
 $i=DB::table('invoices')->where('id',$p->invoice_id)->first();
 $fields=['id','invoice_no','invoice_date','status','created_at','updated_at','paid_amount','balance_due'];
 if($i)echo "INVOICE ".json_encode(array_intersect_key((array)$i,array_flip($fields)),JSON_THROW_ON_ERROR)."\n";
}
foreach([
 'app/Http/Controllers/Web',
 'resources/views/money-receipts'
] as $folder){
 $dir=$root.'/'.$folder;
 if(!is_dir($dir))continue;
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS));
 foreach($it as $file){
   if(!$file->isFile()||!str_ends_with((string)$file->getFilename(),'.php'))continue;
   $name=str_replace($root.'/','',(string)$file->getPathname());
   if(!str_contains(strtolower($name),'receipt')&&!str_contains(strtolower($name),'payment'))continue;
   $source=@file($file->getPathname(),FILE_IGNORE_NEW_LINES);
   if($source===false)continue;
   foreach($source as $n=>$line){
     if(preg_match('/(receipt_date|payment_date|entry_date|created_at|Receipt Date|paymentDate)/i',$line)){
       $text=trim($line);
       // Exclude verbose output and unrelated private info.
       if(strlen($text)>210||preg_match('/token|password|secret|email|phone|key/i',$text))continue;
       echo "SOURCE ".$name.":".($n+1)." ".$text."\n";
     }
   }
 }
}
echo "AM286_READ_ONLY_RECEIPT_DIAG_COMPLETE\n";

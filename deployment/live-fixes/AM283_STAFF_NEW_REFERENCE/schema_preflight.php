<?php
/** AM283 staging-only read-only table and enum compatibility checks. */
declare(strict_types=1);
if(!is_file(getcwd().'/artisan')) {echo "AM283_SCHEMA_NOT_LARAVEL\n";exit(2);}
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

$required=[
 'staff'=>['id','name','status'],
 'workshop_payment_vouchers'=>['id','voucher_no','payment_date','source_type','source_id',
  'source_reference','job_card_id','payee_type','staff_id','vendor_id','customer_id',
  'payee_name','amount','payment_mode','account_name','reference_no','notes','record_status',
  'request_key','created_by','created_at','void_reason','voided_by','voided_at'],
 'workshop_staff_finance_journals'=>['id','staff_id','voucher_no','entry_date','entry_type',
  'salary_month','amount','payment_mode','account_name','reference_no','narration',
  'request_key','created_by','reversal_of','reversal_reason','created_at','updated_at'],
 'workshop_staff_finance_lines'=>['journal_id','staff_id','account_code','account_group',
  'debit','credit','created_at','updated_at'],
];
foreach($required as $table=>$columns) {
 if(!Schema::hasTable($table)) {echo "AM283_TABLE_MISSING $table\n";exit(3);}
 $actual=Schema::getColumnListing($table);
 $missing=array_diff($columns,$actual);
 if($missing) {echo "AM283_MISSING_COLUMNS $table ".implode(',',$missing)."\n";exit(3);}
}
foreach([
  ['workshop_payment_vouchers','source_type','STAFF_NEW_REFERENCE'],
  ['workshop_payment_vouchers','payee_type','STAFF'],
  ['workshop_staff_finance_journals','entry_type','STAFF_NEW_REFERENCE'],
  ['workshop_staff_finance_journals','entry_type','REVERSAL'],
  ['workshop_staff_finance_lines','account_code','STAFF_UNALLOCATED_ADVANCE'],
  ['workshop_staff_finance_lines','account_group','LOANS_AND_ADVANCES_ASSET'],
] as [$table,$column,$choice]){
 $r=DB::selectOne('SELECT COLUMN_TYPE AS ctype FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?',[$table,$column]);
 $type=(string)($r->ctype??'');
 if(!$type) {echo "AM283_COLUMN_TYPE_NOT_FOUND $table $column\n";exit(3);}
 if(preg_match('/^(?:var)?char\((\d+)\)/i',$type,$size) && (int)$size[1]<strlen($choice)) {
  echo "AM283_COLUMN_TOO_SHORT $table $column\n";exit(3);
 }
 if(strtolower(substr($type,0,5))==='enum(' && !str_contains($type,"'".$choice."'")) {
  echo "AM283_ENUM_RESTRICTED $table $column\n";exit(3);
 }
}
echo "AM283_STAFF_FINANCE_SCHEMA_READ_ONLY_PASS\n";

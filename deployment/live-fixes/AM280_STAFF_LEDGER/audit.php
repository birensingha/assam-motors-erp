<?php
/**
 * AM280 staging-only READ-ONLY finance preflight.
 * Prints schema fields, named routes and COUNT aggregates only.
 * No staff names, personal details, payment amounts or financial writes.
 */
declare(strict_types=1);
if (!is_file(getcwd().'/artisan')) { echo "AM280_NOT_LARAVEL_ROOT\n"; exit(2); }
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

$tables = [
 'staff', 'workshop_payment_vouchers', 'expense_payments',
 'workshop_expenses', 'journal_vouchers', 'journal_entries',
 'ledger_entries', 'cash_bank_ledger', 'payment_voucher_audits'
];
foreach ($tables as $name) {
 try {
   if (!Schema::hasTable($name)) { echo "TABLE_NOT_PRESENT $name\n"; continue; }
   echo 'TABLE '.$name.' COLUMNS '.implode(',',Schema::getColumnListing($name))."\n";
 } catch (\Throwable $e) {
   echo 'SCHEMA_ERROR '.$name.' '.get_class($e)."\n";
 }
}
foreach (app('router')->getRoutes() as $route) {
  $name = $route->getName() ?? '';
  if (!preg_match('/^erp\.(payments|staff-ledger|journal|expenses)/', $name)) continue;
  echo 'ROUTE '.$name.' URI '.$route->uri().' METHODS '.implode(',',$route->methods())."\n";
}
if (Schema::hasTable('workshop_payment_vouchers') &&
 Schema::hasColumn('workshop_payment_vouchers','payee_type')) {
  try {
   $total = DB::table('workshop_payment_vouchers')->where('payee_type','STAFF')->count();
   echo "STAFF_PAYMENT_VOUCHER_COUNT $total\n";
   if (Schema::hasColumn('workshop_payment_vouchers','staff_id')) {
     $linked = DB::table('workshop_payment_vouchers')->where('payee_type','STAFF')
       ->whereNotNull('staff_id')->count();
     echo "STAFF_ID_LINKED_VOUCHER_COUNT $linked\n";
   }
  } catch (\Throwable $e) { echo 'PAYMENT_COUNT_ERROR '.get_class($e)."\n"; }
}
$allTables = DB::select("SHOW TABLES");
foreach ($allTables as $row) {
  $table = (string) array_values((array)$row)[0];
  if (preg_match('/staff|journal|ledger|payment|voucher|salary|advance/i', $table)) {
    echo "RELEVANT_TABLE $table\n";
  }
}
foreach ([
 'app/Http/Controllers/Web/AdminExpensePaymentPageController.php',
 'app/Services/ExpensePaymentService.php',
 'app/Services/MultiPurchasePaymentService.php',
] as $file) {
 if (!is_file($file)) continue;
 echo "SOURCE_METHODS $file\n";
 foreach (file($file) as $line) {
   if (preg_match('/^\s*(?:public|protected|private)\s+(?:static\s+)?function\s+([a-zA-Z0-9_]+)\s*\(/', $line, $m)) {
     echo "METHOD ".$m[1]."\n";
   }
 }
}
if (Schema::hasTable('workshop_payment_vouchers') &&
    Schema::hasColumn('workshop_payment_vouchers','record_status')) {
  foreach (DB::table('workshop_payment_vouchers')
      ->select('record_status',DB::raw('COUNT(*) AS n'))
      ->where('payee_type','STAFF')->groupBy('record_status')->get() as $row) {
    echo "STAFF_VOUCHER_STATUS ".(string)$row->record_status." COUNT ".(int)$row->n."\n";
  }
}
echo "AM280_AUDIT_COMPLETE_NO_FINANCIAL_WRITES\n";

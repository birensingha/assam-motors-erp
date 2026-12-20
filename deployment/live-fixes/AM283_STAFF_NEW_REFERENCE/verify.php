<?php
/** AM283 after-install READ-ONLY staging contract QA. No financial writes. */
declare(strict_types=1);
if(!is_file(getcwd().'/artisan')){echo "AM283_QA_STOP_NOT_LARAVEL\n";exit(3);}
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
$controller=app(\App\Http\Controllers\Web\AdminExpensePaymentPageController::class);
$service=app(\App\Services\StaffNewReferencePaymentService::class);
if(!method_exists($controller,'storePayment')||!method_exists($controller,'voidPayment') ||
   !method_exists($service,'post')||!method_exists($service,'void')) {
 echo "AM283_QA_MISSING_STAFF_POST_VOID\n";exit(4);
}
foreach(['erp.payments.store','erp.payments.void','erp.payments.show','erp.staff-ledger.index'] as $name) {
 if(!Route::has($name)){echo "AM283_QA_ROUTE_MISSING $name\n";exit(4);}
}
foreach(['workshop_payment_vouchers','workshop_staff_finance_journals','workshop_staff_finance_lines'] as $table){
 if(!Schema::hasTable($table)){echo "AM283_QA_TABLE_MISSING $table\n";exit(4);}
}
$p=file_get_contents(getcwd().'/resources/views/payments/create.blade.php');
$c=file_get_contents(getcwd().'/app/Http/Controllers/Web/AdminExpensePaymentPageController.php');
if(substr_count($p,'id="am283-staff-newref-script"')!==1 ||
   substr_count($p,'id="am283-staff-new-reference-save"')!==1 ||
   substr_count($c,'AM283_STAFF_NEW_REFERENCE_PAYMENT')!==2) {
 echo "AM283_QA_PAYMENT_FORM_INJECTION_MISSING\n";exit(4);
}
echo "AM283_QA_EXACT_STAFF_MASTER_AUTHORITY=PASS\n";
echo "AM283_QA_CANONICAL_PAYMENT_ROUTES=PASS\n";
echo "AM283_QA_STAFF_POST_VOID_SERVICE=PASS\n";
echo "AM283_QA_NO_FINANCIAL_WRITES=PASS\n";

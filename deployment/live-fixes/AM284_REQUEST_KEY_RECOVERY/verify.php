<?php
/** AM284 post-apply verification: read-only, NEVER posts a voucher. */
declare(strict_types=1);
if (!is_file(getcwd().'/artisan')) {echo "AM284_NOT_LARAVEL_ROOT\n";exit(3);}
require getcwd().'/vendor/autoload.php';
$app=require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Route;
foreach(['erp.payments.create','erp.payments.store','erp.payments.show','erp.payments.index'] as $name) {
  if(!Route::has($name)) {echo "AM284_MISSING_ROUTE $name\n";exit(4);}
}
$service=file_get_contents(getcwd().'/app/Services/StaffNewReferencePaymentService.php');
$view=file_get_contents(getcwd().'/resources/views/payments/create.blade.php');
if(substr_count($view,'AM284_REQUEST_KEY_RECOVERY')!==2 ||
   substr_count($view,'id="am284-new-payment-key"')!==1 ||
   substr_count($view,'id="am284-payment-request-recovery-script"')!==1 ||
   !str_contains($view,'name="request_key" data-no-autosave="1"') ||
   !str_contains($service,'AM284_REQUEST_KEY_RECOVERY')) {
    echo "AM284_VIEW_SERVICE_INTEGRITY_FAILED\n";exit(4);
}
if(!class_exists(\App\Services\StaffNewReferencePaymentService::class)) {
    echo "AM284_STAFF_PAYMENT_SERVICE_NOT_LOADABLE\n";exit(4);
}
echo "AM284_REQUEST_ID_EXCLUDED_FROM_BROWSER_DRAFT=PASS\n";
echo "AM284_STALE_ID_EXPLICIT_RESET_BUTTON=PASS\n";
echo "AM284_EXISTING_PAYMENT_ROUTES=PASS\n";
echo "AM284_READ_ONLY_QA_PASS\n";

<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(['public/js/payment-voucher.js','app/Services/ExpensePaymentService.php'] as $p){
 $s=file_get_contents(base_path($p));echo 'SOURCE '.$p.PHP_EOL;
 if(str_contains($p,'ExpensePaymentService')){$a=strpos($s,'public function payableSources(');$b=strpos($s,'public function searchPayments(',$a);echo substr($s,$a,$b-$a).PHP_EOL;}
 else echo $s.PHP_EOL;
}
echo 'TARGET_EXPENSES '.json_encode(DB::table('workshop_expenses')->where('vendor_id',6)->get(['id','expense_no','expense_date','total_amount','record_status','payment_status','staff_id'])->all()).PHP_EOL;
$svc=app(\App\Services\ExpensePaymentService::class);
foreach($svc->payableSources() as $s)if((int)($s['vendor_id']??0)===6||str_contains(strtoupper($s['payee']??''),'ASSAM POWER'))echo 'TARGET_OUTSTANDING '.json_encode($s).PHP_EOL;
echo 'PAYMENT_DETAIL_AUDIT_PASS_NO_WRITES'.PHP_EOL;

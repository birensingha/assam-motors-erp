<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$paths=['invoices/print.blade.php','invoices/direct-print.blade.php','direct-osl-sales/print.blade.php','estimates/print.blade.php','job-cards/summary-print.blade.php','money-receipts/print.blade.php','procurement/grn-print.blade.php','purchase-returns/print.blade.php'];
foreach($paths as $path){
 $s=file_get_contents(resource_path('views/'.$path));
 if(substr_count($s,'class="am-print-signoff"')!==1||!str_contains($s,'height:30mm')||!str_contains($s,'For ASSAM MOTORS'))throw new RuntimeException('Signature check failed '.$path);
}
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
 $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
 $receipt=DB::table('am260_grns')->orderByDesc('id')->first();
 if(!$admin||!$receipt)throw new RuntimeException('Missing GRN render fixture');
 $session=$app->make('session')->driver();$session->start();
 \Illuminate\Support\Facades\Auth::setUser($admin);
 $app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
 $request=\Illuminate\Http\Request::create('/erp/procurement/grn/'.$receipt->id.'/print','GET');
 $request->setUserResolver(fn()=>$admin);$request->setLaravelSession($session);$app->instance('request',$request);
 $html=$app->make(\App\Http\Controllers\Web\AdminProcurementGrnController::class)->printReceipt($request,(int)$receipt->id)->render();
 if(!str_contains($html,'BILL REQUIRED QTY')||!str_contains($html,'RECEIVED QTY')||preg_match('~<th[^>]*>BILLED</th>~',$html))throw new RuntimeException('Unexpected GRN columns');
 if(strpos($html,'class="am-print-signoff"')<strpos($html,'This document acknowledges'))throw new RuntimeException('Signature not below paragraphs');
 echo "PRINT_STAMP_GRN_RENDER_PASS; EIGHT_TEMPLATE_SIGNATURE_CHECKS; NO_DB_WRITES\n";
}finally{DB::rollBack();}

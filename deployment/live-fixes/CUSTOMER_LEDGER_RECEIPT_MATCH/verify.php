<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Blade;
use Illuminate\Http\Request;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'LEDGER_RECEIPT_VERIFY_FAIL: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$routes=app('router')->getRoutes();
function req($url,$name){
 global $app,$session,$user,$routes;
 $r=Request::create($url,'GET');$r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);$r->setRouteResolver(fn()=>$routes->getByName($name));$app->instance('request',$r);$app['url']->setRequest($r);return $r;
}
foreach(['erp.money-receipts.show','erp.money-receipts.reconcile','erp.money-receipts.reconcile.post'] as $name){
 $route=$routes->getByName($name);check($route!==null,'Route missing '.$name);
 check(in_array('auth:web',$route->gatherMiddleware(),true),'ERP authentication missing '.$name);
}
$j=DB::table('job_cards')->where('job_no','JC-20261123-00067')->first();
check($j!==null,'Target job missing');
$customer=DB::table('am_customer_master')->where('id',$j->customer_id)->first();
$ledgerEntries=DB::table('customer_ledger')->where('customer_id',$j->customer_id)->get();
$r38=DB::table('customer_payments')->where('receipt_no','RCPT-2026-00038')->where('customer_id',$j->customer_id)->first();
$r45=DB::table('customer_payments')->where('receipt_no','RCPT-2026-00045')->where('customer_id',$j->customer_id)->first();
check($r38&&$r45,'Target receipts missing');
req('https://staging.assammotors.com/erp/money-receipts/'.$r45->id,'erp.money-receipts.show');
$source=file_get_contents(resource_path('views/admin/native/customer-detail.blade.php'));
$a=strpos($source,'{{-- AM_CUSTOMER_LEDGER_RECEIPT_MATCH_V1 --}}');
check($a!==false,'Customer ledger source missing marker');
$b=strpos($source,'</details>',$a);check($b!==false,'Statement closing tag missing');
$html=Blade::render(substr($source,$a,$b+strlen('</details>')-$a),compact('customer','ledgerEntries'));
foreach([$r38,$r45] as $r)check(str_contains($html,'href="'.route('erp.money-receipts.show',$r->id).'"'),'Receipt open link missing');
if((float)$r45->total_amount>(float)$r45->allocated_amount){
 check(str_contains($html,'href="'.route('erp.money-receipts.reconcile',$r45->id).'"')&&str_contains($html,'Against Reference'),'Customer ledger matching link missing');
}
echo "LEDGER_RECEIPT_ACTUAL_STATEMENT_RENDER_PASS\n";
$c=app(\App\Http\Controllers\Web\AdminMoneyReceiptController::class);
foreach([$r38,$r45] as $r){
 $view=$c->show(req('https://staging.assammotors.com/erp/money-receipts/'.$r->id,'erp.money-receipts.show'),(int)$r->id);
 $data=$view->getData();$html=$view->render();
 check(str_contains($html,'Current Against Reference Allocations'),'Current allocations section missing');
 if($r->id===$r38->id){
  $active=DB::table('invoices')->where('id',$j->invoice_id)->first();
  if($active&&$active->status==='paid'){
   check($data['currentAllocations']->contains(fn($a)=>(int)$a->invoice_id===(int)$active->id),'Corrected invoice allocation missing');
   check(str_contains($html,$active->invoice_no),'Corrected invoice not rendered');
  }
 }elseif((float)$r->total_amount>(float)$r->allocated_amount){
  check(str_contains($html,'Against Reference / Match Invoice'),'Receipt matching button missing');
 }
 echo 'LEDGER_RECEIPT_DETAIL_RENDER_PASS RECEIPT='.$r->receipt_no.PHP_EOL;
}
$v=app(\App\Http\Controllers\Web\AdminReceiptReconciliationController::class)->show(req('https://staging.assammotors.com/erp/money-receipts/'.$r45->id.'/reconcile','erp.money-receipts.reconcile'),(int)$r45->id);
$d=$v->getData();
check(str_contains($v->render(),'Invoice Allocation History'),'Reconciliation page failed');
echo 'LEDGER_RECEIPT_MATCH_PAGE_PASS AVAILABLE_CENTS='.$d['available'].' ELIGIBLE_OUTSTANDING='.$d['invoices']->count().' BLOCKED='.($d['blocked']?'YES':'NO').PHP_EOL;
echo 'LEDGER_RECEIPT_VERIFY_COMPLETE_NO_FINANCIAL_WRITES'.PHP_EOL;

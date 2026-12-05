<?php
// Read-only verification against deployed staging source and actual bill data.
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Web\AdminOslPurchaseBatchController;
use Illuminate\Validation\ValidationException;
set_exception_handler(static function(\Throwable $e):void {fwrite(STDERR,'OSL_VERIFY_FAILED: '.$e->getMessage().PHP_EOL);exit(1);});
if(!str_ends_with(basename(getcwd()),'staging'))throw new RuntimeException('Staging only');
$c=app(AdminOslPurchaseBatchController::class);
$invoke=static function($name,...$args)use($c){
 $r=new ReflectionMethod($c,$name);$r->setAccessible(true);return $r->invoke($c,...$args);
};
$anchor=DB::table('workshop_purchases')->where('purchase_type','OSL')->where('purchase_batch_no','OB-261205110729-512')->whereRaw("UPPER(COALESCE(record_status,'ACTIVE')) <> 'DELETED'")->orderBy('id')->first();
if(!$anchor)throw new RuntimeException('Requested staging purchase not found');
[$anchor,$header,$lines,$batchNo]=$invoke('document',(int)$anchor->id);
$protected=$invoke('protectedIds',$lines);
echo 'OSL_REQUESTED_BILL_LINES='.count($lines).' PROTECTED_LINES='.count($protected).PHP_EOL;
try{$invoke('assertSupplierSafe',$lines,$batchNo);echo "OSL_SUPPLIER_BILL_EDIT_ALLOWED\n";}catch(ValidationException $e){echo "OSL_SUPPLIER_BILL_REMAINS_FINANCIALLY_LOCKED\n";throw $e;}
if(!$protected)throw new RuntimeException('No protected line for mixed bill verification');
foreach($lines as $line){
 if(!in_array((int)$line->id,$protected,true))continue;
 $data=(array)$line;$data['gst_mode']=$line->gst_mode?:'EXTRA';
 $invoke('assertProtectedLine',$line,$data);
 $data['unit_cost']=(float)$line->unit_cost+1;
 try{$invoke('assertProtectedLine',$line,$data);throw new RuntimeException('Protected price edit accepted');}catch(ValidationException $e){}
}
echo "OSL_PROTECTED_LINE_RETAIN_AND_TAMPER_REJECT_PASS\n";
try{$invoke('assertSafe',$lines,$batchNo);throw new RuntimeException('Protected whole bill void guard bypassed');}catch(ValidationException $e){}
echo "OSL_WHOLE_BILL_VOID_GUARD_PASS\n";
$admin=DB::table('erp_auth_users')->where('active',1)->where('role','admin')->first();
if(!$admin)throw new RuntimeException('No authorized fixture');
$user=\App\Models\ErpAuthUser::query()->findOrFail($admin->id);
$request=\Illuminate\Http\Request::create('/erp/purchases/osl-batches/'.$anchor->id.'/edit','GET');
$request->setUserResolver(fn()=>$user);
$app['session']->driver()->start();
$result=$c->edit($request,(int)$anchor->id);
$data=$result->getData();
if($data['blocked']!==null||!$data['voidBlocked'])throw new RuntimeException('Edit/void separation failed');
echo 'OSL_ELIGIBLE_NEW_BILLING_LINES='.$data['eligibleLabour']->count().PHP_EOL;
$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
$html=$result->render();
if(!str_contains($html,'data-protected="1"')||!str_contains($html,'id="am241-add-line"'))throw new RuntimeException('Expected form missing');
if(preg_match('/id="am241-add-line"[^>]*\bdisabled\b/',$html))throw new RuntimeException('Add Line disabled');
if(preg_match('/<fieldset[^>]*\bdisabled\b/',$html))throw new RuntimeException('Main fieldset disabled');
echo "OSL_ACTUAL_FORM_ADD_LINE_ENABLED_PASS\n";
echo "OSL_READ_ONLY_VERIFICATION_COMPLETE\n";

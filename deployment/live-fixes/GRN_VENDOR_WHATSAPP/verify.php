<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
 $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
 if(!$admin)throw new RuntimeException('Missing admin fixture');
 $candidates=DB::table('am260_grns as g')->join('workshop_vendors as v','v.id','=','g.vendor_id')->whereNotNull('v.mobile')->select(['g.id','v.mobile'])->orderByDesc('g.id')->get();
 $id=null;$phone=null;
 foreach($candidates as $c){
  $raw=trim((string)$c->mobile);if(!preg_match('/^\+?[0-9 ()-]+$/D',$raw))continue;
  $digits=preg_replace('/\D+/','',$raw);
  if(preg_match('/^[6-9][0-9]{9}$/D',$digits))$digits='91'.$digits;
  elseif(preg_match('/^0[6-9][0-9]{9}$/D',$digits))$digits='91'.substr($digits,1);
  elseif(preg_match('/^0091[6-9][0-9]{9}$/D',$digits))$digits=substr($digits,2);
  if(preg_match('/^91[6-9][0-9]{9}$/D',$digits)){$id=$c->id;$phone=$digits;break;}
 }
 if(!$id)throw new RuntimeException('No valid linked vendor phone fixture');
 $session=$app->make('session')->driver();$session->start();
 \Illuminate\Support\Facades\Auth::setUser($admin);$app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
 $r=\Illuminate\Http\Request::create('/erp/procurement/grn/'.$id.'/print','GET');$r->setUserResolver(fn()=>$admin);$r->setLaravelSession($session);$app->instance('request',$r);
 $controller=$app->make(\App\Http\Controllers\Web\AdminProcurementGrnController::class);
 $view=$controller->printReceipt($r,(int)$id);$html=$view->render();
 if(!str_contains($html,'https://wa.me/'.$phone.'?text=')||!str_contains($html,'Send WhatsApp')||!str_contains($html,'1. Save PDF')||!str_contains($html,'Attach the saved PDF'))throw new RuntimeException('WhatsApp render mismatch');
 if(!str_contains($html,'height:18mm;min-height:18mm'))throw new RuntimeException('Compact signature regression');
 $data=$view->getData();$data['receipt']=clone $data['receipt'];$data['receipt']->vendor_mobile='';
 $blank=view('procurement.grn-print',$data)->render();
 if(str_contains($blank,'https://wa.me/')||!str_contains($blank,'Valid vendor mobile number required'))throw new RuntimeException('Missing number not blocked');
 echo "GRN_VENDOR_WHATSAPP_RENDER_PASS; LINKED_VENDOR_NUMBER; MISSING_PHONE_BLOCKED; NO_MESSAGES_SENT\n";
}finally{DB::rollBack();}

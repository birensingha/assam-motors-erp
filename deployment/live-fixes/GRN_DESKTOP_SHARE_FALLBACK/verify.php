<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
 $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin()&&in_array(strtolower(trim((string)$u->role)),['admin','owner'],true));
 if(!$admin)throw new RuntimeException('Missing admin fixture');
 $candidates=DB::table('am260_grns as g')->join('workshop_vendors as v','v.id','=','g.vendor_id')->whereNotNull('v.mobile')->whereRaw("LOWER(TRIM(COALESCE(g.status,''))) NOT IN ('cancelled','canceled','void','reversed')")->whereExists(function($q){$q->selectRaw('1')->from('am260_grn_lines as l')->whereColumn('l.grn_id','g.id')->whereRaw('l.qty_received-l.qty_billed>0.0005');})->select(['g.id','v.mobile'])->orderByDesc('g.id')->get();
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

 $receipt=$view->getData()['receipt'];
 $expected="Dear ".$receipt->vendor_name.",\n\nKindly provide the supplier Tax Invoice for the pending quantities as per our GRN(Goods Receipt Note).\n\nGRN: ".$receipt->grn_no."\n\nDelivery Challan: ".$receipt->challan_no."\n\nPlease refer to the GRN PDF.\n\nRegards,\n\nASSAM MOTORS";
 if(!str_contains($html,'https://wa.me/'.$phone.'?text='.rawurlencode($expected)))throw new RuntimeException('Exact owner-approved WhatsApp message mismatch');
 if(!str_contains($html,'id="am-grn-pdf-file"')||!str_contains($html,'Share PDF + Message')||!str_contains($html,'navigator.canShare')||!str_contains($html,'Copy Message'))throw new RuntimeException('Missing PDF share controls');
 $paid=$view->getData();$paid['lines']=$paid['lines']->map(function($l){$copy=clone $l;$copy->qty_billed=$copy->qty_received;return $copy;});
 $paidHtml=view('procurement.grn-print',$paid)->render();
 if(str_contains($paidHtml,rawurlencode('Kindly provide the supplier Tax Invoice')))throw new RuntimeException('Bill request for already billed items');

 $data=$view->getData();$data['receipt']=clone $data['receipt'];$data['receipt']->vendor_mobile='';
 $blank=view('procurement.grn-print',$data)->render();
 if(str_contains($blank,'https://wa.me/')||!str_contains($blank,'Valid vendor mobile number required'))throw new RuntimeException('Missing number not blocked');
 if(!str_contains($html,'AM_GRN_DESKTOP_SHARE_FALLBACK')||!str_contains($html,'if(!mobile)')||!str_contains($html,'Desktop: save the PDF')||!str_contains($html,'This is not a delivery confirmation'))throw new RuntimeException('Desktop fallback missing');
 echo "GRN_DESKTOP_SHARE_RENDER_PASS; EXACT_MESSAGE; LINKED_VENDOR_NUMBER; PAID_GUARD; DESKTOP_FALLBACK; MOBILE_SHARE_RETAINED; NO_MESSAGES_SENT\n";
}finally{DB::rollBack();}

<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Http\Controllers\Web\AdminWipInspectionController;
set_exception_handler(static function(\Throwable $e){fwrite(STDERR,'INSPECTION_WIP_VERIFY_FAIL '.$e->getMessage().PHP_EOL);exit(1);});
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
check(basename(getcwd())==='assam-erp-staging','Staging only');
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$routes=app('router')->getRoutes();
foreach(['erp.job-cards.inspection-wip-edit','erp.job-cards.inspection-wip-save'] as $name){
 $route=$routes->getByName($name);check($route&&in_array('auth:web',$route->gatherMiddleware(),true)&&in_array(\App\Http\Middleware\EnsureErpAdmin::class,$route->gatherMiddleware(),true),'Admin protection missing');
}
function req($name,$id,$payload=[],$method='GET'){
 global $app,$session,$user,$routes;
 $r=Request::create(route($name,['job'=>$id]),$method,$payload);
 $r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);$r->setRouteResolver(fn()=>$routes->getByName($name));$app->instance('request',$r);$app['url']->setRequest($r);return $r;
}
function reject($fn,$label){try{$fn();}catch(ValidationException $e){echo "INSPECTION_WIP_BLOCK_PASS $label\n";return;}throw new RuntimeException('Unsafe operation allowed: '.$label);}
$card=DB::table('job_cards as j')->where('j.status','in-progress')->where('j.inspection_status','pending')->whereNull('j.invoice_id')
 ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('job_card_inspection as i')->whereColumn('i.job_card_id','j.id'))
 ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('job_card_inspection_assignments as a')->whereColumn('a.job_card_id','j.id')->whereNotNull('a.completed_at'))
 ->orderByDesc('j.id')->first(['j.*']);
check($card!==null,'No pending WIP test candidate');$id=(int)$card->id;
$ass=DB::table('job_card_inspection_assignments')->where('job_card_id',$id)->first();
$inspector=DB::table('staff')->whereRaw("LOWER(TRIM(status))='active'")->when($ass,fn($q)=>$q->where('id',$ass->assigned_staff_id))->first();
check($inspector!==null,'Active test inspector missing');
$counts=[];foreach(['job_card_inspection','job_card_change_audits','job_card_inspection_assignments','job_card_labour','job_card_parts','invoices','rot_sessions','am189_inspection_defects'] as $t)$counts[$t]=DB::table($t)->count();
$c=app(AdminWipInspectionController::class);
$beforeCard=(array)$card;
DB::beginTransaction();
try{
 $v=$c->edit(req('erp.job-cards.inspection-wip-edit',$id),$id);$d=$v->getData();$html=$v->render();
 check($d['initial']&&count($d['names'])===30&&str_contains($html,'Fill Vehicle Inspection')&&str_contains($html,'Actual Inspector'),'Pending WIP form not rendered');
 echo "INSPECTION_WIP_PENDING_FORM_RENDER_PASS JOB=$id\n";
 $items=array_map(fn($name)=>['item_name'=>$name,'status'=>'good','remarks'=>'QA rollback only'],$d['names']);
 $items[0]['status']='poor';$items[0]['remarks']='QA rollback-only negative finding';
 $payload=['fingerprint'=>$d['fingerprint'],'reason'=>'QA rollback inspection test','inspector_id'=>$inspector->id,'items'=>$items];
 $bad=$payload;$bad['items'][0]['remarks']='';
 reject(fn()=>$c->save(req('erp.job-cards.inspection-wip-save',$id,$bad,'POST'),$id),'missing negative remarks');
 $c->save(req('erp.job-cards.inspection-wip-save',$id,$payload,'POST'),$id);
 $after=(array)DB::table('job_cards')->where('id',$id)->first();
 foreach($beforeCard as $k=>$value)if(!in_array($k,['inspection_status','inspection_submitted_at','inspection_submitted_by','updated_at'],true))check($after[$k]===$value,'Unexpected Job Card mutation: '.$k);
 check($after['inspection_status']==='completed'&&DB::table('job_card_inspection')->where('job_card_id',$id)->count()===30,'WIP entry failed');
 echo "INSPECTION_WIP_FILL_SAVE_PASS_WORKFLOW_UNCHANGED\n";
 $v=$c->edit(req('erp.job-cards.inspection-wip-edit',$id),$id);$d=$v->getData();$html=$v->render();
 check(!$d['initial']&&str_contains($html,'Edit Vehicle Inspection')&&str_contains($html,'Original finding protected'),'Prefilled editor not rendered');
 $next=$payload;$next['fingerprint']=$d['fingerprint'];$next['items'][1]['remarks']='QA corrected observation';
 $bad=$next;$bad['items'][0]['status']='good';reject(fn()=>$c->save(req('erp.job-cards.inspection-wip-save',$id,$bad,'POST'),$id),'original negative finding');
 $c->save(req('erp.job-cards.inspection-wip-save',$id,$next,'POST'),$id);
 check(DB::table('job_card_inspection')->where('job_card_id',$id)->where('item_name',$items[1]['item_name'])->value('remarks')==='QA corrected observation','Edit not saved');
 check(DB::table('job_card_change_audits')->where('job_card_id',$id)->where('action','WIP_INSPECTION_EDIT')->whereNotNull('before_json')->whereNotNull('after_json')->exists(),'Edit audit missing');
 reject(fn()=>$c->save(req('erp.job-cards.inspection-wip-save',$id,$next,'POST'),$id),'stale edit');
 $findings=app(\App\Services\InspectionQcGuard::class)->findings($id);
 check(count(array_filter($findings,fn($x)=>!$x['verified']))>=1,'Negative finding did not reach QC guard');
 echo "INSPECTION_WIP_EDIT_AUDIT_QC_GUARD_PASS\n";
 $report=app(\App\Http\Controllers\Web\AdminJobCardPageController::class)->inspectionReport(req('erp.job-cards.inspection-report',$id),$id)->render();
 check(str_contains($report,'Edit Inspection Report'),'Report action missing');
 $jc=app(\App\Http\Controllers\Web\AdminJobCardPageController::class);
 $html=$app->call([$jc,'show'],['request'=>req('erp.job-cards.show',$id),'job'=>$id])->render();
 check(str_contains($html,'Edit Inspection Report'),'Job Card action missing');
 echo "INSPECTION_WIP_JOB_CARD_REPORT_LINK_RENDER_PASS\n";
 $closed=DB::table('job_cards')->where('status','invoiced')->first();
 if($closed)reject(fn()=>$c->edit(req('erp.job-cards.inspection-wip-edit',$closed->id),$closed->id),'invoiced report');
 foreach(['job_card_labour','job_card_parts','invoices','rot_sessions','am189_inspection_defects'] as $t)check(DB::table($t)->count()===$counts[$t],'Unexpected count change '.$t);
}finally{DB::rollBack();}
foreach($counts as $t=>$n)check(DB::table($t)->count()===$n,'Rollback count mismatch '.$t);
check((array)DB::table('job_cards')->where('id',$id)->first()===$beforeCard,'Original Job Card changed');
echo "INSPECTION_WIP_ROLLBACK_PASS_NO_TEST_RECORDS_RETAINED\n";

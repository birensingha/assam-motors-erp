<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Http\Controllers\Web\AdminLabourLineAuditController;
use App\Services\JobCardTaxTotals;
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,'ASSIGNED_ROT_VERIFY_FAIL: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$user=\App\Models\ErpAuthUser::query()->where('active',1)->where('role','admin')->firstOrFail();
$session=$app['session']->driver();$session->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$app['auth']->setUser($user);
$job=DB::table('job_cards')->where('job_no','JC-20261208-00080')->first();
check($job && $job->vehicle_reg_no==='DL5CT8055','Target identity mismatch');
$id=(int)$job->id;$line=DB::table('job_card_labour')->where('job_card_id',$id)->where('rot_code','ROT-CUS-0219')->first();
check($line!==null,'Reported ROT missing; no deletion attempted');
$lid=(int)$line->id;$sid=(string)$line->rot_session_id;
$rot=DB::table('rot_sessions')->where('id',$sid)->first();check($rot!==null,'ROT session missing');
$eventTable=(new \App\Models\RotSessionEvent)->getTable();
$req=Request::create('/erp/job-cards/'.$id,'GET');$req->setUserResolver(fn()=>$user);$req->setLaravelSession($session);$app->instance('request',$req);
$html=view('job-cards.partials.planned-rot-delete',['job'=>$job,'line'=>$line,'linkedRot'=>$rot])->render();
check(str_contains($html,'Confirm Delete ROT')&&str_contains($html,'expected_old_total'),'Assigned target Delete button not rendered');
echo "ASSIGNED_ROT_TARGET_DELETE_CONTROL_RENDER_PASS\n";
$tables=['job_cards','job_card_labour','job_card_parts','rot_sessions','rot_mechanic_segments','workshop_purchases','job_card_rot_voids','rot_admin_corrections','am_rot_work_complaints',$eventTable,'job_card_change_audits','invoices','job_estimate_items'];
$schemas=[];$rows=[];
foreach(array_unique($tables) as $t){
 $schemas[$t]=DB::select("SELECT COLUMN_NAME AS c,DATA_TYPE AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION",[$t]);
 check(count($schemas[$t])>0,'Missing actual schema '.$t);
 $cols=array_column($schemas[$t],'c');$q=DB::table($t);
 if($t==='job_cards')$q->where('id',$id);
 elseif($t===$eventTable)$q->whereIn('session_id',DB::table('rot_sessions')->where('job_card_id',$id)->pluck('id'));
 elseif($t==='job_estimate_items')$q->whereIn('id',DB::table('job_card_labour')->where('job_card_id',$id)->whereNotNull('source_estimate_item_id')->pluck('source_estimate_item_id'));
 elseif($t==='job_card_change_audits'){$rows[$t]=[];continue;}
 elseif(in_array('job_card_id',$cols,true))$q->where('job_card_id',$id);
 elseif(in_array('rot_session_id',$cols,true))$q->where('rot_session_id',$sid);
 elseif(in_array('labour_line_id',$cols,true))$q->where('labour_line_id',$lid);
 else throw new RuntimeException('Unknown reference shape '.$t);
 $rows[$t]=$q->get()->map(fn($r)=>(array)$r)->all();
}
echo 'ASSIGNED_ROT_TARGET_EVENT_COUNT='.count($rows[$eventTable]).PHP_EOL;
foreach($rows[$eventTable] as $e)if((string)($e['session_id']??'')===$sid)echo 'ASSIGNED_ROT_TARGET_EVENT_TYPE='.($e['event_type']??$e['action']??$e['event']??'UNKNOWN').PHP_EOL;
$estimateRows=$rows['job_estimate_items'];
$baseline=JobCardTaxTotals::forJob($id);
echo 'ASSIGNED_ROT_ACTUAL_BASELINE_TOTAL='.$baseline['grand_total'].PHP_EOL;
check(in_array('sqlite',PDO::getAvailableDrivers(),true),'SQLite unavailable');
config(['database.connections.assigned_rot_test'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
DB::setDefaultConnection('assigned_rot_test');
foreach($schemas as $table=>$cols){
 Schema::create($table,function(Blueprint $t)use($cols,$table){
  foreach($cols as $col){
   if($col->c==='id'){
    if(in_array($col->d,['varchar','char','text'],true))$t->string('id')->primary();
    else $t->increments('id');continue;
   }
   if(in_array($col->d,['int','bigint','tinyint','smallint','mediumint'],true))$t->integer($col->c)->nullable();
   elseif(in_array($col->d,['decimal','numeric','double','float'],true))$t->decimal($col->c,18,4)->nullable();
   else $t->text($col->c)->nullable();
  }
 });
 foreach($rows[$table] as $r)DB::table($table)->insert($r);
}
$c=app(AdminLabourLineAuditController::class);
function deleteLine($id,$lid,$total){
 global $app,$user,$session,$c;
 $r=Request::create('/erp/job-cards/'.$id.'/labour/'.$lid,'DELETE',['reason'=>'QA never started cancellation','expected_old_total'=>$total]);
 $r->setUserResolver(fn()=>$user);$r->setLaravelSession($session);$app->instance('request',$r);
 return $c->delete($r,$id,$lid);
}
function reject($fn,$label){
 try{$fn();}catch(ValidationException $e){echo "ASSIGNED_ROT_BLOCKED_PASS $label\n";return;}
 throw new RuntimeException('Unsafe delete accepted: '.$label);
}
function scenario($mutate,$label){
 global $id,$lid,$line;
 DB::beginTransaction();
 try{$mutate();reject(fn()=>deleteLine($id,$lid,$line->total),$label);
 check(DB::table('job_card_labour')->where('id',$lid)->exists(),'Blocked scenario removed line');}
 finally{DB::rollBack();}
}
scenario(fn()=>DB::table('rot_sessions')->where('id',$sid)->update(['first_start_at'=>'2026-12-08 21:30:00']),'prior start');
scenario(fn()=>DB::table('rot_sessions')->where('id',$sid)->update(['status'=>'Running']),'running');
scenario(fn()=>DB::table('rot_mechanic_segments')->where('rot_session_id',$sid)->update(['productive_seconds'=>1]),'productive segment');
scenario(fn()=>DB::table('job_cards')->where('id',$id)->update(['invoice_id'=>999]),'invoice lock');
scenario(fn()=>DB::table('workshop_purchases')->insert(['job_card_id'=>$id,'labour_line_id'=>$lid]),'purchase reference');
reject(fn()=>deleteLine($id,$lid,(float)$line->total+1),'stale amount');
$other=DB::table('rot_sessions')->where('job_card_id',$id)->where('id','<>',$sid)->orderBy('id')->get()->toArray();
$worked=DB::table('job_card_labour')->where('job_card_id',$id)->where('id','<>',$lid)->where('productive_seconds','>',0)->first();
if($worked)reject(fn()=>deleteLine($id,(int)$worked->id,$worked->total),'completed ROT');
deleteLine($id,$lid,$line->total);
check(!DB::table('job_card_labour')->where('id',$lid)->exists(),'Labour still exists');
check(!DB::table('rot_sessions')->where('id',$sid)->exists(),'Assignment still exists');
check(!DB::table('rot_mechanic_segments')->where('rot_session_id',$sid)->exists(),'Assignment segment still exists');
check(!DB::table($eventTable)->where('session_id',$sid)->exists(),'Orphan events remain');
$aud=DB::table('job_card_change_audits')->where('entity_id',$lid)->where('action','UNSTARTED_ASSIGNED_ROT_CANCEL')->first();
check($aud!==null,'Cancellation audit missing');
$archive=json_decode($aud->before_json,true,512,JSON_THROW_ON_ERROR);
check(($archive['cancelled_assignment']['session']['id']??null)===$sid&&count($archive['cancelled_assignment']['segments'])===1,'Assignment archive incomplete');
check(DB::table('rot_sessions')->where('job_card_id',$id)->where('id','<>',$sid)->orderBy('id')->get()->toArray()==$other,'Other sessions changed');
$after=JobCardTaxTotals::forJob($id);$card=DB::table('job_cards')->where('id',$id)->first();
foreach(['parts_total','labour_total','gst_total','pre_round_total','round_off','grand_total'] as $k)check(abs((float)$card->$k-(float)$after[$k])<0.011,'Total mismatch '.$k);
check(abs((float)$baseline['labour_total']-(float)$after['labour_total']-(float)$line->total)<0.011,'Incorrect labour deduction');
check(DB::table('job_estimate_items')->get()->map(fn($r)=>(array)$r)->all()==$estimateRows,'Original approved estimate changed');
echo 'ASSIGNED_ROT_TARGET_CLONE_CANCEL_PASS OLD_TOTAL='.$baseline['grand_total'].' NEW_TOTAL='.$after['grand_total'].PHP_EOL;
echo "ASSIGNED_ROT_ARCHIVE_OTHER_SESSIONS_ESTIMATE_TOTALS_PASS\n";
$unassigned=DB::table('job_card_labour')->where('job_card_id',$id)->whereNull('rot_session_id')->where('mechanic_id',0)->first();
if($unassigned){deleteLine($id,(int)$unassigned->id,$unassigned->total);check(!DB::table('job_card_labour')->where('id',$unassigned->id)->exists(),'Unassigned regression');echo "ASSIGNED_ROT_EXISTING_UNASSIGNED_DELETE_PASS\n";}
DB::purge('assigned_rot_test');
echo "ASSIGNED_ROT_ISOLATED_TESTS_COMPLETE_NO_REAL_DATA_WRITES\n";

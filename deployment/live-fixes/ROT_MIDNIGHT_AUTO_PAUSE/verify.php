<?php
// Verification only: real service with rollback-only DB transaction.
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RotWorkflowService;
use App\Models\RotSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
if(!str_ends_with(basename(getcwd()),'staging')) throw new RuntimeException('Staging only');
$service=app(RotWorkflowService::class);
$start=CarbonImmutable::parse('2026-12-01 20:00:00','Asia/Kolkata');
$cut=RotWorkflowService::midnightCutoff($start);
if($cut->toDateTimeString()!=='2026-12-02 00:00:00' || (int)$start->diffInSeconds($cut,false)!==14400)throw new RuntimeException('Midnight cutoff wrong');
echo "ROT_IST_CUTOFF_4_HOUR_PASS\n";
$start=CarbonImmutable::parse('2026-12-31 23:59:59','Asia/Kolkata');
if(RotWorkflowService::midnightCutoff($start)->toDateTimeString()!=='2027-01-01 00:00:00')throw new RuntimeException('Year boundary wrong');
echo "ROT_YEAR_BOUNDARY_PASS\n";
$heartbeat=storage_path('app/rot-midnight-scheduler-heartbeat');
if(is_readable($heartbeat)){
 $stamp=CarbonImmutable::parse(trim(file_get_contents($heartbeat)));
 $age=(int)$stamp->diffInSeconds(CarbonImmutable::now('Asia/Kolkata'),false);
 echo "ROT_SCHEDULER_HEARTBEAT_AGE_SECONDS=$age\n";
 echo ($age>=0 && $age<=180)?"ROT_SCHEDULER_HEARTBEAT_FRESH\n":"ROT_SCHEDULER_HEARTBEAT_STALE\n";
}else echo "ROT_SCHEDULER_HEARTBEAT_MISSING\n";
$tables=['rot_sessions','rot_mechanic_segments','rot_session_events','job_card_labour','attendance'];
$engines=DB::select("SELECT TABLE_NAME AS n, ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()");
$map=[];foreach($engines as $x)$map[$x->n]=$x->e;
foreach($tables as $t)if(strtoupper($map[$t]??'')!=='INNODB')throw new RuntimeException('Nontransactional or missing table: '.$t);
if(DB::select("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('".implode("','",$tables)."')"))throw new RuntimeException('Triggers present; rollback test refused');
DB::beginTransaction();
try {
 $rot=RotSession::query()->where('status','Running')->whereNotNull('start_time')->orderBy('id')->lockForUpdate()->first();
 if(!$rot){
  // No active work: use a paused staging session only within the rollback.
  $rot=RotSession::query()->where('status','Paused')
   ->whereExists(function($q){
    $q->selectRaw('1')->from('rot_mechanic_segments')
      ->whereColumn('rot_mechanic_segments.rot_session_id','rot_sessions.id')
      ->whereColumn('rot_mechanic_segments.staff_id','rot_sessions.staff_id')
      ->whereNull('rot_mechanic_segments.ended_at')
      ->whereNull('rot_mechanic_segments.running_started_at');
   })->orderBy('id')->lockForUpdate()->first();
  if(!$rot){echo "ROT_SAVE_TEST_SKIPPED_NO_SAFE_FIXTURE\n";return;}
  $fixtureSegment=DB::table('rot_mechanic_segments')->where('rot_session_id',$rot->id)->whereNull('ended_at')->orderByDesc('id')->lockForUpdate()->first();
  if(!$fixtureSegment || (int)$fixtureSegment->staff_id!==(int)$rot->staff_id || $fixtureSegment->running_started_at!==null){echo "ROT_SAVE_TEST_SKIPPED_NO_SAFE_SEGMENT\n";return;}
  $fixtureStart=CarbonImmutable::now('Asia/Kolkata')->subDay()->setTime(20,0)->toDateTimeString();
  DB::table('rot_sessions')->where('id',$rot->id)->update(['status'=>'Running','start_time'=>$fixtureStart]);
  DB::table('rot_mechanic_segments')->where('id',$fixtureSegment->id)->update(['running_started_at'=>$fixtureStart]);
  $rot->refresh();
  echo "ROT_ROLLBACK_ONLY_SIMULATED_RUNNING_FIXTURE\n";
 }
 $id=(string)$rot->id;
 $before=$rot->getRawOriginal();
 $segment=DB::table('rot_mechanic_segments')->where('rot_session_id',$id)->whereNull('ended_at')->orderByDesc('id')->lockForUpdate()->first();
 if(!$segment || (int)$segment->staff_id!==(int)$rot->staff_id || !$segment->running_started_at){echo "ROT_SAVE_TEST_SKIPPED_NO_MATCHING_ACTIVE_SEGMENT\n";return;}
 $attendanceBefore=DB::table('attendance')->where('staff_id',$rot->staff_id)->orderBy('id')->get()->toJson();
 $eventCount=DB::table('rot_session_events')->where('session_id',$id)->count();
 $start=CarbonImmutable::parse((string)$before['start_time'],'Asia/Kolkata');
 $cut=RotWorkflowService::midnightCutoff($start);
 $delta=(int)$start->diffInSeconds($cut,false);
 $segmentDelta=max(0,(int)CarbonImmutable::parse($segment->running_started_at,'Asia/Kolkata')->diffInSeconds($cut,false));
 CarbonImmutable::setTestNow($cut->subSecond());
 if($service->pauseOverdueAtMidnight($id))throw new RuntimeException('Paused before midnight');
 echo "ROT_BEFORE_MIDNIGHT_NO_PAUSE_PASS\n";
 CarbonImmutable::setTestNow($cut->addMinutes(15));
 if(!$service->pauseOverdueAtMidnight($id))throw new RuntimeException('Overdue pause failed');
 $after=$rot->fresh();
 if($after->status!=='Paused'||$after->start_time!==null||(int)$after->total_seconds!==(int)$before['total_seconds']+$delta)throw new RuntimeException('ROT state or seconds wrong');
 $pause=collect($after->pauses)->last();
 if($pause['reason']!=='AUTO_MIDNIGHT_PAUSE'||$pause['paused_at']!==$cut->toDateTimeString())throw new RuntimeException('Pause history wrong');
 $seg=DB::table('rot_mechanic_segments')->where('id',$segment->id)->first();
 if($seg->running_started_at!==null||(int)$seg->productive_seconds!==(int)$segment->productive_seconds+$segmentDelta)throw new RuntimeException('Segment mismatch');
 if($after->labour_line_id){
  $labour=DB::table('job_card_labour')->where('id',$after->labour_line_id)->first();
  if(!$labour || (int)$labour->productive_seconds!==(int)$after->total_seconds)throw new RuntimeException('Labour sync mismatch');
 }
 if(DB::table('rot_session_events')->where('session_id',$id)->count()!==$eventCount+1)throw new RuntimeException('Event count mismatch');
 if($service->pauseOverdueAtMidnight($id))throw new RuntimeException('Duplicate pause');
 if(DB::table('rot_session_events')->where('session_id',$id)->count()!==$eventCount+1)throw new RuntimeException('Duplicate event');
 if(DB::table('attendance')->where('staff_id',$rot->staff_id)->orderBy('id')->get()->toJson()!==$attendanceBefore)throw new RuntimeException('Attendance changed');
 echo "ROT_ACTUAL_PAUSE_SEGMENT_HISTORY_IDEMPOTENCE_ATTENDANCE_PASS\n";
} finally {
 CarbonImmutable::setTestNow();
 while(DB::transactionLevel()>0)DB::rollBack();
 echo "ROT_TEST_TRANSACTION_ROLLED_BACK\n";
}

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

/* Independent synthetic database: exercise the deployed service without
   selecting, creating or changing any permanent staging business rows. */
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) {
 throw new RuntimeException('ROT_ISOLATED_TEST_BLOCKED_SQLITE_DRIVER_MISSING');
}
$originalConnection=DB::getDefaultConnection();
$name='rot_midnight_verify_memory';
config(['database.connections.'.$name=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
DB::purge($name);
DB::setDefaultConnection($name);
try {
 $db=DB::connection($name);
 foreach ([\App\Models\RotSession::class,\App\Models\RotMechanicSegment::class,\App\Models\RotSessionEvent::class,\App\Models\JobCardLabour::class] as $class) {
  if ((new $class)->getConnection()->getPdo() !== $db->getPdo()) throw new RuntimeException('Model not isolated: '.$class);
 }
 $db->statement("CREATE TABLE rot_sessions (id TEXT PRIMARY KEY,job_card_id INTEGER,job_card_no TEXT,labour_line_id INTEGER,staff_id INTEGER,staff_code TEXT,staff_name TEXT,status TEXT,start_time TEXT,end_time TEXT,first_start_at TEXT,completed_at TEXT,total_seconds INTEGER,pauses TEXT,last_action_by TEXT,created_at TEXT,updated_at TEXT)");
 $db->statement("CREATE TABLE rot_mechanic_segments (id INTEGER PRIMARY KEY AUTOINCREMENT,rot_session_id TEXT,job_card_id INTEGER,labour_line_id INTEGER,staff_id INTEGER,staff_code TEXT,staff_name TEXT,assigned_at TEXT,first_started_at TEXT,running_started_at TEXT,ended_at TEXT,end_reason TEXT,productive_seconds INTEGER,changed_by TEXT,change_reason TEXT,change_note TEXT,created_at TEXT,updated_at TEXT)");
 $db->statement("CREATE TABLE rot_session_events (id INTEGER PRIMARY KEY AUTOINCREMENT,session_id TEXT,staff_id INTEGER,action TEXT,event_at TEXT,created_at TEXT,updated_at TEXT)");
 $db->statement("CREATE TABLE job_card_labour (id INTEGER PRIMARY KEY,mechanic_id INTEGER,mechanic_name TEXT,rot_start TEXT,rot_end TEXT,productive_seconds INTEGER,total_hours REAL,execution_status TEXT,created_at TEXT,updated_at TEXT)");
 $db->statement("CREATE TABLE attendance (id INTEGER PRIMARY KEY,staff_id INTEGER,date TEXT,check_in TEXT,check_out TEXT)");
 $start='2026-12-01 20:00:00';$cut=CarbonImmutable::parse('2026-12-02 00:00:00','Asia/Kolkata');
 $fixture=['id'=>'MIDNIGHT-TEST-RUNNING','job_card_id'=>1,'job_card_no'=>'ISOLATED-QA','labour_line_id'=>1,'staff_id'=>1,'staff_code'=>'QA','staff_name'=>'Synthetic staff','status'=>'Running','start_time'=>$start,'first_start_at'=>$start,'total_seconds'=>600,'pauses'=>'[]'];
 $db->table('rot_sessions')->insert($fixture);
 foreach (['Assigned','Paused','Completed'] as $status) {
  $db->table('rot_sessions')->insert(array_replace($fixture,['id'=>'MIDNIGHT-TEST-'.$status,'status'=>$status,'start_time'=>null,'labour_line_id'=>null]));
 }
 $db->table('rot_mechanic_segments')->insert(['rot_session_id'=>$fixture['id'],'job_card_id'=>1,'labour_line_id'=>1,'staff_id'=>1,'staff_code'=>'QA','staff_name'=>'Synthetic staff','assigned_at'=>$start,'first_started_at'=>$start,'running_started_at'=>$start,'productive_seconds'=>600]);
 $db->table('job_card_labour')->insert(['id'=>1,'productive_seconds'=>600]);
 $db->table('attendance')->insert(['id'=>1,'staff_id'=>1,'date'=>'2026-12-01','check_in'=>'2026-12-01 09:00:00','check_out'=>null]);
 $attendanceBefore=$db->table('attendance')->get()->toJson();
 $otherBefore=$db->table('rot_sessions')->where('id','<>',$fixture['id'])->orderBy('id')->get()->toJson();
 CarbonImmutable::setTestNow($cut->subSecond());
 if($service->pauseMidnightOverdueRot()!==0)throw new RuntimeException('Paused before midnight');
 echo "ROT_ISOLATED_BEFORE_MIDNIGHT_NO_PAUSE_PASS\n";
 CarbonImmutable::setTestNow($cut->addMinutes(15));
 if($service->pauseMidnightOverdueRot()!==1)throw new RuntimeException('Expected one automatic pause');
 $after=RotSession::query()->findOrFail($fixture['id']);
 if($after->status!=='Paused'||$after->start_time!==null||(int)$after->total_seconds!==15000||$after->last_action_by!=='system')throw new RuntimeException('ROT status or total seconds wrong');
 $pause=collect($after->pauses)->last();
 if(($pause['reason']??null)!=='AUTO_MIDNIGHT_PAUSE'||($pause['paused_at']??null)!==$cut->toDateTimeString())throw new RuntimeException('Pause history mismatch');
 $segment=$db->table('rot_mechanic_segments')->first();
 if($segment->running_started_at!==null||(int)$segment->productive_seconds!==15000)throw new RuntimeException('Segment mismatch');
 $labour=$db->table('job_card_labour')->first();
 if((int)$labour->productive_seconds!==15000||abs((float)$labour->total_hours-4.17)>0.001||$labour->execution_status!=='ACTIVE')throw new RuntimeException('Labour sync mismatch');
 $event=$db->table('rot_session_events')->first();
 if(!$event||$event->action!=='pause'||$event->event_at!==$cut->toDateTimeString())throw new RuntimeException('Pause event timestamp wrong');
 if($service->pauseMidnightOverdueRot()!==0||$db->table('rot_session_events')->count()!==1)throw new RuntimeException('Duplicate pause/event');
 if($db->table('attendance')->get()->toJson()!==$attendanceBefore)throw new RuntimeException('Attendance changed');
 if($db->table('rot_sessions')->where('id','<>',$fixture['id'])->orderBy('id')->get()->toJson()!==$otherBefore)throw new RuntimeException('Other ROT statuses changed');
 echo "ROT_ISOLATED_PAUSE_AT_0015_CUTOFF_0000_PASS\n";
 echo "ROT_ISOLATED_PRODUCTIVE_SECONDS_SEGMENT_LABOUR_PASS\n";
 echo "ROT_ISOLATED_PAUSE_HISTORY_DUPLICATE_GUARD_PASS\n";
 echo "ROT_ISOLATED_ATTENDANCE_AND_OTHER_ROT_UNCHANGED_PASS\n";
} finally {
 CarbonImmutable::setTestNow();
 DB::setDefaultConnection($originalConnection);
 DB::purge($name);
}
echo "ROT_ISOLATED_TEST_COMPLETE_NO_PERMANENT_DATA_WRITES\n";

#!/usr/bin/env python3
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
ctl=root/'app/Http/Controllers/Web/AdminLabourLineAuditController.php'
show=root/'resources/views/job-cards/show.blade.php'
partial=root/'resources/views/job-cards/partials/planned-rot-delete.blade.php'
old={p:p.read_bytes() for p in (ctl,show,partial)}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
mark='AM_ASSIGNED_UNSTARTED_ROT_DELETE_V1'
if all(mark in x for x in src.values()):
 print('ASSIGNED_ROT_DELETE_ALREADY_INSTALLED')
 subprocess.run(['php',str(Path(__file__).with_name('verify.php'))],cwd=root,check=True);sys.exit(0)
assert not any(mark in x for x in src.values())
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]
 return s.replace(a,b,1)
s=src[ctl]
a=s.index("            $linkedSession=Schema::hasTable('rot_sessions')",s.index('public function delete('))
b=s.index("            $purchaseLinked=",a)
s=s[:a]+r"""            // AM_ASSIGNED_UNSTARTED_ROT_DELETE_V1
            // Lock assignment and execution records before assessing cancellation.
            $sessions=DB::table('rot_sessions')->where(function($q)use($line,$old){
                $q->where(function($w)use($line,$old){
                    $w->where('job_card_id',$old->job_card_id)->where('labour_line_id',$line);
                });
                if(!empty($old->rot_session_id))$q->orWhere('id',(string)$old->rot_session_id);
            })->lockForUpdate()->get();
            $segments=DB::table('rot_mechanic_segments')->where(function($q)use($job,$line,$sessions){
                $q->where(function($w)use($job,$line){$w->where('job_card_id',$job)->where('labour_line_id',$line);});
                if($sessions->isNotEmpty())$q->orWhereIn('rot_session_id',$sessions->pluck('id')->all());
            })->lockForUpdate()->get();
            $linkedSession=$sessions->isNotEmpty();$linkedSegments=$segments->isNotEmpty();
            $assignment=null;$events=collect();
"""+s[b:]
a=s.index("            $execution=strtolower",s.index('public function delete('))
b=s.index("            if(!Schema::hasTable('job_card_change_audits'))",a)
s=s[:a]+r"""            $execution=strtolower(trim((string)($old->execution_status??'planned')));
            $reject=static function(string $message):never{
                throw ValidationException::withMessages(['reason'=>$message]);
            };
            if($purchaseLinked||!empty($old->rot_start)||!empty($old->rot_end)||
                (int)($old->productive_seconds??0)!==0||(float)($old->total_hours??0)!=0)
                $reject('Worked or purchase-linked ROT cannot be deleted. Use authorised reversal.');
            if($linkedSession){
                if($sessions->count()!==1||$segments->count()!==1)
                    $reject('Multiple or missing assignment records require reversal review.');
                $rot=$sessions->first();$seg=$segments->first();
                $pauses=json_decode((string)($rot->pauses??'[]'),true);
                if((string)$old->rot_session_id!==(string)$rot->id||(int)$rot->job_card_id!==$job||
                    (int)$rot->labour_line_id!==$line||(int)$rot->staff_id<=0||
                    (int)$old->mechanic_id!==(int)$rot->staff_id||
                    strtolower((string)$rot->status)!=='assigned'||
                    !empty($rot->first_start_at)||!empty($rot->start_time)||!empty($rot->end_time)||
                    !empty($rot->completed_at)||(int)$rot->total_seconds!==0||$pauses!==[]||
                    !in_array($execution,['active','assigned','planned','pending','not_started','not started'],true)||
                    (string)$seg->rot_session_id!==(string)$rot->id||(int)$seg->job_card_id!==$job||
                    (int)$seg->labour_line_id!==$line||(int)$seg->staff_id!==(int)$rot->staff_id||
                    !empty($seg->first_started_at)||!empty($seg->running_started_at)||!empty($seg->ended_at)||
                    !empty($seg->end_reason)||(int)$seg->productive_seconds!==0||
                    strtoupper((string)$seg->change_reason)!=='INITIAL_ASSIGNMENT')
                    $reject('ROT has execution or reassignment history; use authorised reversal.');
                foreach(['job_card_rot_voids','rot_admin_corrections','am_rot_work_complaints'] as $table){
                    if(!Schema::hasTable($table)||!Schema::hasColumn($table,'rot_session_id'))
                        $reject('ROT reference check unavailable: '.$table);
                    $q=DB::table($table)->where(function($w)use($table,$rot,$line){
                        $w->where('rot_session_id',$rot->id);
                        if(Schema::hasColumn($table,'labour_line_id'))$w->orWhere('labour_line_id',$line);
                    });
                    if($q->lockForUpdate()->first())$reject('ROT has correction, complaint or void history.');
                }
                $eventTable=(new \App\Models\RotSessionEvent)->getTable();
                if(!Schema::hasTable($eventTable)||!Schema::hasColumn($eventTable,'session_id'))
                    $reject('ROT event history unavailable.');
                $events=DB::table($eventTable)->where('session_id',$rot->id)->lockForUpdate()->get();
                foreach($events as $event){
                    $type=strtoupper(trim((string)($event->event_type??$event->action??$event->event??'')));
                    if(!in_array($type,['ASSIGN','ASSIGNED','INITIAL_ASSIGNMENT','ROT_ASSIGNED','ASSIGN_ROT','CREATED','CREATE'],true))
                        $reject('ROT has non-assignment event history; use authorised reversal.');
                }
                $assignment=['session'=>(array)$rot,'segments'=>$segments->map(fn($x)=>(array)$x)->all(),
                    'events'=>$events->map(fn($x)=>(array)$x)->all(),'event_table'=>$eventTable];
            }elseif($linkedSegments||!empty($old->rot_session_id)||(int)($old->mechanic_id??0)>0||
                !in_array($execution,['','planned','pending','not_started','not started'],true)){
                $reject('Inconsistent or worked ROT assignment; use authorised reversal.');
            }
"""+s[b:]
s=once(s,"'before_json'=>json_encode((array)$old,JSON_INVALID_UTF8_SUBSTITUTE),\n                'after_json'=>json_encode(['removed_from_job_card'=>true,'source_estimate_item_id'=>$old->source_estimate_item_id??null],JSON_INVALID_UTF8_SUBSTITUTE)",r"""'before_json'=>json_encode((array)$old+['cancelled_assignment'=>$assignment],JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR),
                'after_json'=>json_encode(['removed_from_job_card'=>true,'source_estimate_item_id'=>$old->source_estimate_item_id??null,'assignment_cancelled'=>$assignment!==null],JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR)""")
s=once(s,"'action'=>!empty($old->source_estimate_item_id) ? 'UNSTARTED_ESTIMATE_ROT_CANCEL_AM117' : 'UNSTARTED_LABOUR_DELETE_FIX92',","'action'=>$assignment!==null?'UNSTARTED_ASSIGNED_ROT_CANCEL':(!empty($old->source_estimate_item_id) ? 'UNSTARTED_ESTIMATE_ROT_CANCEL_AM117' : 'UNSTARTED_LABOUR_DELETE_FIX92'),")
s=once(s,"            DB::table('job_card_labour')->where('job_card_id',$job)->where('id',$line)->delete();",r"""            if($assignment!==null){
                $sid=$assignment['session']['id'];
                DB::table($assignment['event_table'])->where('session_id',$sid)->delete();
                DB::table('rot_mechanic_segments')->where('rot_session_id',$sid)->where('labour_line_id',$line)->delete();
                if(DB::table('rot_sessions')->where('id',$sid)->where('status','Assigned')->delete()!==1)
                    throw new \RuntimeException('ROT assignment changed; cancellation rolled back.');
            }
            DB::table('job_card_labour')->where('job_card_id',$job)->where('id',$line)->delete();""")
s=s.replace('Unstarted unassigned ROT removed from Job Card. Audit saved; approved Estimate preserved.','Never-started ROT removed from Job Card. Assignment audit saved; approved Estimate preserved.')
v=once(src[show],'''        @if($rot->status==='Assigned')<form method="post" action="{{ route('erp.rot.start',$rot->id) }}">@csrf<button class="btn small success-btn">▶ Start</button></form>@endif''',r"""        @if($rot->status==='Assigned')<form method="post" action="{{ route('erp.rot.start',$rot->id) }}">@csrf<button class="btn small success-btn">▶ Start</button></form>
        {{-- AM_ASSIGNED_UNSTARTED_ROT_DELETE_V1 --}}
        @include('job-cards.partials.planned-rot-delete', ['line'=>$line, 'job'=>$job, 'linkedRot'=>$rot])
        @endif""")
p=src[partial]
a=p.index('    $am117Candidate=')
b=p.index('@endphp',a)
p=p[:a]+r"""    // AM_ASSIGNED_UNSTARTED_ROT_DELETE_V1: backend checks every reference under lock.
    $am117Unassigned=empty($linkedRot) && empty($line->rot_session_id)
        && empty($line->mechanic_id) && in_array($am117State,['','planned','pending','not_started','not started'],true);
    $am117Assigned=$linkedRot && strtolower((string)$linkedRot->status)==='assigned'
        && empty($linkedRot->first_start_at) && empty($linkedRot->start_time)
        && empty($linkedRot->end_time) && empty($linkedRot->completed_at)
        && (int)($linkedRot->total_seconds??0)===0
        && (string)$line->rot_session_id===(string)$linkedRot->id
        && in_array($am117State,['active','assigned','planned','pending','not_started','not started'],true);
    $am117Candidate=$am117Admin && ($am117Unassigned || $am117Assigned)
        && empty($line->rot_start) && empty($line->rot_end)
        && (int)($line->productive_seconds??0)===0 && (float)($line->total_hours??0)==0
        && strtoupper(trim((string)($line->rot_code??'')))!=='OSL'
        && strtoupper(trim((string)($line->mechanic_name??'')))!=='OSL';
    $am117Eligible=$am117Candidate && $am117Wip && empty($job->invoice_id);
"""+p[b:]
p=p.replace('Assigned/worked ROTs cannot use this control.','A never-started assignment will be cancelled and archived. Worked or linked ROTs remain protected.')
candidate={ctl:s,show:v,partial:p}
with tempfile.TemporaryDirectory() as d:
 for f,data in candidate.items():
  t=Path(d)/f.name;t.write_bytes(data.encode('utf8','surrogateescape'))
  if f.name.endswith('.blade.php'):
   compiled=Path(d)/(f.name+'.compiled.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('ASSIGNED_ROT_DELETE_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=mark+'-',dir=parent))
for f in old:shutil.copy2(f,backup/f.name)
def write(f,b):
 fd,tmp=tempfile.mkstemp(dir=f.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,f.stat().st_mode&0o777);os.replace(tmp,f)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for f,data in candidate.items():write(f,data.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(Path(__file__).with_name('verify.php'))],cwd=root,check=True)
except BaseException:
 for f,b in old.items():write(f,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('ASSIGNED_ROT_DELETE_ROLLED_BACK')
 raise
print('ASSIGNED_ROT_DELETE_INSTALLED_TESTED_NO_REAL_DATA_WRITES')

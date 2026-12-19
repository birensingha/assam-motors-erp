<?php
declare(strict_types=1);
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Read-only reminder. The existing ROT workflow remains the sole timing authority. */
final class AdminRotReminderController extends Controller {
    public const WARNING_SECONDS=300;
    private const TZ='Asia/Kolkata';
    public static function timing(object $r,CarbonImmutable $now): ?array {
        if(($r->status??null)!=='Running'||empty($r->start_time)||!is_numeric($r->std_hours??null)||!is_numeric($r->total_seconds??null))return null;
        $standard=(int)round((float)$r->std_hours*3600);
        $accumulated=(int)$r->total_seconds;
        if($standard<=0||$accumulated<0)return null;
        try{$start=CarbonImmutable::parse((string)$r->start_time,self::TZ);}catch(\Throwable){return null;}
        $now=$now->setTimezone(self::TZ);
        // Midnight auto-pause is owned by RotWorkflowService; never invent a timer for a stale prior-day running row.
        if($start->gt($now)||$start->toDateString()!==$now->toDateString())return null;
        $active=max(0,$now->getTimestamp()-$start->getTimestamp());
        $remaining=$standard-$accumulated-$active;
        return [
            'standard_seconds'=>$standard,'productive_seconds'=>$accumulated+$active,
            'remaining_seconds'=>$remaining,'due_at'=>$accumulated<$standard?$start->addSeconds($standard-$accumulated)->format('H:i:s'):null,
            'stage'=>$remaining<0?'overdue':($remaining===0?'due':($remaining<=self::WARNING_SECONDS?'warning':'upcoming')),
            // Current running segment + standard/earned seconds identify one warning cycle; new resume or edited allowance re-arms it.
            'key'=>hash('sha256',(string)$r->id.'|'.$start->format('Y-m-d H:i:s').'|'.$standard.'|'.$accumulated.'|'.(string)($r->staff_id??''))
        ];
    }
    public function poll(Request $request): JsonResponse {
        $user=$request->user();
        abort_unless($user instanceof ErpAuthUser&&$user->active&&$user->isAdmin()&&in_array(strtolower(trim((string)$user->role)),['admin','owner'],true),403);
        $now=CarbonImmutable::now(self::TZ);
        $rows=DB::table('rot_sessions as r')->join('job_cards as j','j.id','=','r.job_card_id')
            ->where('r.status','Running')->whereNotNull('r.start_time')
            ->get(['r.id','r.status','r.start_time','r.std_hours','r.total_seconds','r.staff_id','r.staff_name','r.staff_code','r.rot_code','r.rot_desc','r.job_card_id','r.job_card_no','j.job_no','j.vehicle_reg_no']);
        $alerts=[];$next=null;$suppressed=0;
        foreach($rows as $r){
            $time=self::timing($r,$now);
            if(!$time){$suppressed++;continue;}
            $remaining=$time['remaining_seconds'];
            if($remaining>self::WARNING_SECONDS){
                $in=$remaining-self::WARNING_SECONDS;
                $next=$next===null?$in:min($in,$next);
                continue;
            }
            $alerts[]=$time+[
                'staff_name'=>(string)($r->staff_name??''),'staff_code'=>(string)($r->staff_code??''),
                'rot_code'=>(string)$r->rot_code,'rot_description'=>(string)$r->rot_desc,
                'job_no'=>(string)($r->job_no??$r->job_card_no),'vehicle_no'=>(string)($r->vehicle_reg_no??''),
                'job_url'=>route('erp.job-cards.show',['job'=>(int)$r->job_card_id])
            ];
        }
        usort($alerts,fn($a,$b)=>$a['remaining_seconds']<=>$b['remaining_seconds']);
        return response()->json(['as_of'=>$now->toIso8601String(),'warning_seconds'=>self::WARNING_SECONDS,'next_due_seconds'=>$next,'running_count'=>$rows->count(),'suppressed_count'=>$suppressed,'items'=>$alerts])
            ->header('Cache-Control','private, no-store, max-age=0')->header('Pragma','no-cache');
    }
}

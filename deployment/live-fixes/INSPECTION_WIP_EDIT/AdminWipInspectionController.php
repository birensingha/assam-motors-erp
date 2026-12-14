<?php
namespace App\Http\Controllers\Web;
use App\Http\Controllers\Controller;
use App\Models\ErpAuthUser;
use App\Support\VehicleInspectionChecklist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdminWipInspectionController extends Controller
{
    private function admin(Request $r): ErpAuthUser
    {
        $u=$r->user();
        abort_unless($u instanceof ErpAuthUser && $u->active && $u->isAdmin(),403);
        return $u;
    }
    private function fail(string $message): never
    { throw ValidationException::withMessages(['inspection'=>$message]); }
    private function editable(object $card): void
    {
        if(!in_array(strtolower(trim((string)$card->status)),['open','in-progress','in progress','work in progress','wip'],true)
            || !empty($card->invoice_id)
            || DB::table('invoices')->where('job_card_id',$card->id)->whereRaw("LOWER(COALESCE(status,'')) <> 'reversed'")->exists())
            $this->fail('Only OPEN or WIP Job Cards without an active invoice can be inspected or corrected.');
    }
    private function snapshot(int $job,bool $lock=false): array
    {
        $q=DB::table('job_card_inspection')->where('job_card_id',$job)->orderBy('id');
        if($lock)$q->lockForUpdate();
        return $q->get()->map(fn($x)=>(array)$x)->all();
    }
    private function labels(object $card,array $rows): array
    {
        $names=array_map(fn($x)=>trim((string)$x['item_name']),$rows);
        if(in_array('', $names,true)||count(array_unique($names))!==count($names))
            $this->fail('Duplicate or blank historical inspection names need audit review.');
        // Preserve completed historical 10/20-point forms; fill all canonical
        // points on an unfinished form without deleting any historical rows.
        if(!$rows || strtolower((string)$card->inspection_status)!=='completed')
            $names=array_values(array_unique(array_merge($names,VehicleInspectionChecklist::items())));
        return $names;
    }
    private function protectedPoints(int $job,array $rows): array
    {
        $keys=DB::table('am189_inspection_defects')->where('job_card_id',$job)->pluck('point_key')->all();
        $out=[];
        foreach($rows as $r){
            $name=trim((string)$r['item_name']);
            $status=strtolower(trim((string)$r['status']));
            if(in_array($status,['fair','poor'],true)||in_array(sha1(mb_strtolower($name)),$keys,true))
                $out[$name]=true;
            // Noncanonical legacy answers remain intact.
            if($status!==''&&!in_array($status,['good','fair','poor'],true))$out[$name]=true;
        }
        return $out;
    }
    private function fingerprint(object $card,array $rows): string
    {
        return hash('sha256',json_encode([$card->status,$card->inspection_status,$card->inspection_submitted_by,$card->inspection_submitted_at,$rows],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE));
    }
    public function edit(Request $r,int $job)
    {
        $u=$this->admin($r);
        $card=DB::table('job_cards')->where('id',$job)->first();abort_unless($card,404);
        $this->editable($card);
        $rows=$this->snapshot($job);$names=$this->labels($card,$rows);
        $saved=collect($rows)->keyBy(fn($x)=>trim((string)$x['item_name']));
        $protected=$this->protectedPoints($job,$rows);
        $assignment=DB::table('job_card_inspection_assignments')->where('job_card_id',$job)->first();
        $staff=DB::table('staff')->whereRaw("LOWER(TRIM(status))='active'")->orderBy('name')->get(['id','name','staff_code']);
        $initial=strtolower((string)$card->inspection_status)!=='completed'||!$rows;
        $fingerprint=$this->fingerprint($card,$rows);
        return view('job-cards.inspection-wip-edit',compact('card','names','saved','protected','assignment','staff','initial','fingerprint','u'));
    }
    public function save(Request $r,int $job)
    {
        $u=$this->admin($r);
        $data=$r->validate([
            'fingerprint'=>['required','string','size:64'],
            'reason'=>['required','string','min:8','max:500'],
            'inspector_id'=>['nullable','integer','min:1'],
            'items'=>['required','array','min:1','max:100'],
            'items.*.item_name'=>['required','string','max:100'],
            'items.*.status'=>['nullable','string','max:30'],
            'items.*.remarks'=>['nullable','string','max:1000'],
        ]);
        DB::transaction(function()use($job,$u,$data){
            $card=DB::table('job_cards')->where('id',$job)->lockForUpdate()->first();abort_unless($card,404);
            $this->editable($card);
            $before=$this->snapshot($job,true);
            if(!hash_equals($this->fingerprint($card,$before),$data['fingerprint']))$this->fail('Inspection changed. Reload the report before saving.');
            $names=$this->labels($card,$before);$protected=$this->protectedPoints($job,$before);
            $items=collect($data['items']);$submitted=$items->pluck('item_name')->all();
            if(count($submitted)!==count($names)||count(array_unique($submitted))!==count($names)||array_diff($submitted,$names)||array_diff($names,$submitted))
                $this->fail('Inspection checklist changed or is incomplete. Reload the form.');
            $old=collect($before)->keyBy(fn($x)=>trim((string)$x['item_name']));
            $assignment=DB::table('job_card_inspection_assignments')->where('job_card_id',$job)->lockForUpdate()->first();
            $initial=strtolower((string)$card->inspection_status)!=='completed'||!$before;
            $inspector=(int)($data['inspector_id']??0);
            if($initial){
                if(!$inspector||!DB::table('staff')->where('id',$inspector)->whereRaw("LOWER(TRIM(status))='active'")->exists())
                    $this->fail('Select the active staff member who actually performed this inspection.');
                if($assignment&&((int)$assignment->assigned_staff_id!==$inspector||$assignment->completed_at))
                    $this->fail('Inspection assignment differs or is already complete. Review assignment before submitting.');
            }
            $now=now('Asia/Kolkata');
            foreach($items as $it){
                $name=$it['item_name'];$prior=$old->get($name);
                $status=strtolower(trim((string)($it['status']??'')));$remarks=trim((string)($it['remarks']??''));
                if(isset($protected[$name])){
                    if($status!==strtolower(trim((string)$prior['status']))||$remarks!==trim((string)($prior['remarks']??'')))
                        $this->fail('Original defect/legacy answer is protected: '.$name.'. Use Defect Management for repair and verification.');
                    continue;
                }
                if(!in_array($status,['good','fair','poor'],true))$this->fail('Select condition for '.$name);
                if(in_array($status,['fair','poor'],true)&&$remarks==='')$this->fail('Enter observation for '.$name);
                if($prior){
                    DB::table('job_card_inspection')->where('job_card_id',$job)->where('id',$prior['id'])->update(['status'=>$status,'remarks'=>$remarks]);
                }else{
                    DB::table('job_card_inspection')->insert(['job_card_id'=>$job,'item_name'=>$name,'status'=>$status,'remarks'=>$remarks,'photo'=>'','created_at'=>$now]);
                }
            }
            if($initial){
                DB::table('job_cards')->where('id',$job)->update(['inspection_status'=>'completed','inspection_submitted_at'=>$now,'inspection_submitted_by'=>$inspector]);
                if($assignment)DB::table('job_card_inspection_assignments')->where('id',$assignment->id)->update(['completed_at'=>$now,'completed_by_staff_id'=>$inspector,'updated_at'=>$now]);
            }
            $after=$this->snapshot($job);
            DB::table('job_card_change_audits')->insert([
                'job_card_id'=>$job,'entity_type'=>'INSPECTION','entity_id'=>$job,
                'action'=>$initial?'WIP_INSPECTION_ENTRY':'WIP_INSPECTION_EDIT',
                'before_json'=>json_encode(['inspection_status'=>$card->inspection_status,'inspector'=>$card->inspection_submitted_by,'items'=>$before],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),
                'after_json'=>json_encode(['inspection_status'=>'completed','inspector'=>$initial?$inspector:$card->inspection_submitted_by,'items'=>$after],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE),
                'reason'=>trim($data['reason']),'actor_id'=>$u->id,'actor_name'=>mb_substr((string)$u->name,0,180),'created_at'=>$now,'updated_at'=>$now,
            ]);
            // Existing QC guard reads the same report rows. Never mark a finding repaired here.
        },3);
        return redirect()->route('erp.job-cards.inspection-report',$job)->with('success','Inspection report saved with audit. Job Card stage, diagnosis, estimate and billing unchanged.');
    }
}

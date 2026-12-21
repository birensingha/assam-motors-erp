<?php
namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * AM285 buyer-facing PDI report; existing job-card inspection remains untouched.
 * No photos in customer printout. Market valuation must be supplied and reviewed
 * by Admin; an inspection score alone must not invent a car market price.
 */
final class AdminBuyerPdiReportController extends Controller
{
    /** AM285_POWERTRAIN_PDI_V1 — Buyer PDI-only checks; original inspection rows stay untouched. */
    private const POWERTRAIN_CHECKS=[
        'pickup_response'=>['Engine Pickup / Throttle Response','ALL'],
        'acceleration_load'=>['Acceleration Under Load','ALL'],
        'power_loss_hesitation'=>['Power Loss / Hesitation / Misfire','ALL'],
        'engine_idle_vibration'=>['Engine Idle / Abnormal Vibration','ALL'],
        'gear_engagement'=>['Gear Engagement','ALL'],
        'shift_quality'=>['Gear Shift Quality / Smoothness','ALL'],
        'gearbox_noise'=>['Gearbox / Transmission Noise','ALL'],
        'transmission_leak_mount'=>['Transmission Leakage / Mounting','ALL'],
        'reverse_operation'=>['Reverse Gear Operation','ALL'],
        'clutch_pedal_bite'=>['Clutch Pedal / Free Play / Bite Point','MANUAL'],
        'clutch_slip_judder'=>['Clutch Slip / Judder / Abnormal Noise','MANUAL'],
        'automatic_drive_reverse_delay'=>['Automatic D/R Engagement Delay','AUTO'],
        'automatic_shift_jerk_slip'=>['Automatic Shift Jerk / Slipping','AUTO'],
        'kickdown_creep_response'=>['Kick-down / Creep Response','AUTO'],
    ];
    private const TRANSMISSIONS=['MANUAL','AUTOMATIC','CVT','AMT','DCT_DSG','OTHER'];

    private function powertrainValues($report): array
    {
        $decoded=$report && !empty($report->powertrain_checks_json)
            ? json_decode((string)$report->powertrain_checks_json,true) : [];
        if(!is_array($decoded))$decoded=[];
        $out=[];
        foreach(self::POWERTRAIN_CHECKS as $key=>$meta) {
            $row=is_array($decoded[$key]??null)?$decoded[$key]:[];
            $status=strtoupper(trim((string)($row['status']??'NOT_TESTED')));
            if(!in_array($status,['NOT_TESTED','GOOD','FAIR','POOR','NOT_APPLICABLE'],true))$status='NOT_TESTED';
            $out[$key]=['status'=>$status,'note'=>trim((string)($row['note']??''))];
        }
        return $out;
    }

    private function powertrainRows($report): array
    {
        if(!$report)return [];
        $rows=[];
        foreach($this->powertrainValues($report) as $key=>$value) {
            if($value['status']==='NOT_APPLICABLE')continue;
            $rows[]=['item'=>self::POWERTRAIN_CHECKS[$key][0],
                'status'=>strtolower($value['status']),'remarks'=>$value['note'],
                'category'=>'Powertrain & Road Test'];
        }
        return $rows;
    }

    private function requiredPowertrainKeys(string $transmission): array
    {
        $keys=[];
        foreach(self::POWERTRAIN_CHECKS as $key=>$meta) {
            if($meta[1]==='ALL' || ($meta[1]==='MANUAL' && $transmission==='MANUAL')
               || ($meta[1]==='AUTO' && in_array($transmission,['AUTOMATIC','CVT','AMT','DCT_DSG'],true)))$keys[]=$key;
        }
        return $keys;
    }
    private function assertAdmin(Request $request): void
    {
        // Route is additionally inside existing auth:web + EnsureErpAdmin group.
        abort_unless($request->user() && $request->user()->id, 403);
    }

    private function job(int $job)
    {
        abort_unless(Schema::hasTable('job_cards') &&
            Schema::hasTable('job_card_inspection') &&
            Schema::hasTable('am285_buyer_reports'), 503, 'Buyer Report module not installed.');
        $card=DB::table('job_cards')->where('id',$job)->first();
        abort_unless($card,404);
        return $card;
    }

    private function inspectionRows(int $job)
    {
        return DB::table('job_card_inspection')->where('job_card_id',$job)->orderBy('id')->get();
    }

    private function snapshot($card): array
    {
        $rows=$this->inspectionRows((int)$card->id);
        $result=[];
        foreach($rows as $row) {
            $status=strtolower(trim((string)($row->status??'')));
            $status=in_array($status,['good','fair','poor'],true)?$status:'not_tested';
            $result[]=[
                'item'=>(string)($row->item_name??'Unknown check'),
                'status'=>$status,
                'remarks'=>(string)($row->remarks??''),
                // The original photo field is NEVER included in the snapshot.
            ];
        }
        return $result;
    }

    private function score(array $rows): array
    {
        $values=['good'=>100,'fair'=>60,'poor'=>0];
        $sum=0;$n=0;$poor=0;$fair=0;
        foreach($rows as $item) {
            $s=$item['status'];
            if(!array_key_exists($s,$values))continue;
            $sum+=$values[$s];$n++;
            if($s==='poor')$poor++;
            if($s==='fair')$fair++;
        }
        return ['score'=>$n?(int)round($sum/$n):null,
            'count'=>$n,'total'=>count($rows),'poor'=>$poor,'fair'=>$fair];
    }

    private function category(string $item): string
    {
        $s=strtolower($item);
        if(preg_match('/paint|body|panel|dent|scratch|door|bonnet|bumper|windshield|glass|exterior|light.damage|rust|underbody|chassis/i',$s))return 'Body & Exterior';
        if(preg_match('/seat|interior|cabin|dashboard|seatbelt|air.condition|a\\/c|ac |audio|steering|window|mirror|key /i',$s))return 'Cabin & Comfort';
        if(preg_match('/engine|oil|coolant|transmission|gear|clutch|exhaust|leak|dpf|fuel|injector|turbo/i',$s))return 'Engine & Drivetrain';
        if(preg_match('/tyre|tire|wheel|brake|suspension|shock|alignment/i',$s))return 'Tyres, Brakes & Ride';
        if(preg_match('/battery|electri|wiper|horn|indicator|bulb|switch|sensor|warning/i',$s))return 'Electrical & Safety';
        return 'General Inspection';
    }

    private function categories(array $rows): array
    {
        $categories=[];
        foreach($rows as $row) {
            $name=(string)($row['category']??$this->category($row['item']));
            if(!isset($categories[$name]))$categories[$name]=[];
            $categories[$name][]=$row;
        }
        foreach($categories as $name=>$items) {
            $categories[$name]=['items'=>$items,'stats'=>$this->score($items)];
        }
        return $categories;
    }

    private function latest(int $job)
    {
        return DB::table('am285_buyer_reports')->where('job_card_id',$job)
            ->orderByDesc('revision')->first();
    }

    private function issueWarnings(int $job): array
    {
        if(!Schema::hasTable('am189_inspection_defects')) return [];
        return DB::table('am189_inspection_defects')->where('job_card_id',$job)
            ->orderBy('id')->get(['point_label','severity','status'])
            ->map(fn($r)=>[
                'point'=>(string)$r->point_label,'severity'=>(string)$r->severity,
                'status'=>(string)$r->status
            ])->all();
    }

    private function data($card,$report,bool $print=false): array
    {
        $snapshot=$report && $report->status==='APPROVED' && $report->inspection_snapshot
            ? json_decode($report->inspection_snapshot,true) : $this->snapshot($card);
        if(!is_array($snapshot))$snapshot=[];
        $powertrainRows=$this->powertrainRows($report);
        $combinedRows=array_merge($snapshot,$powertrainRows);
        $stats=$this->score($combinedRows);
        $allDefects=$this->issueWarnings((int)$card->id);
        // Signed report uses frozen original inspection plus the locked report's powertrain JSON.
        $approved=$report && $report->status==='APPROVED';
        return [
            'card'=>$card,'report'=>$report,'rows'=>$combinedRows,'stats'=>$stats,
            'categories'=>$this->categories($combinedRows),
            'powertrainChecks'=>self::POWERTRAIN_CHECKS,
            'powertrainValues'=>$this->powertrainValues($report),
            'transmissionTypes'=>self::TRANSMISSIONS,
            'defects'=>$allDefects,
            'print'=>$print,'approved'=>$approved,
            'canEdit'=>!$print && (!$report || !$approved),
            'canRevise'=>!$print && $approved,
        ];
    }

    public function index(Request $request,int $job): View
    {
        $this->assertAdmin($request);
        $card=$this->job($job);
        return view('buyer-pdi.report',$this->data($card,$this->latest($job)));
    }

    private function inputs(Request $request): array
    {
        return $request->validate([
          'structural_status'=>['required','in:NOT_TESTED,NO_CONCERN_OBSERVED,CONCERN_OBSERVED'],
          'flood_status'=>['required','in:NOT_TESTED,NO_CONCERN_OBSERVED,CONCERN_OBSERVED'],
          'odometer_status'=>['required','in:NOT_VERIFIED,CONSISTENT,DISCREPANCY'],
          'documents_status'=>['required','in:NOT_VERIFIED,VERIFIED,DISCREPANCY'],
          'road_test_status'=>['required','in:NOT_TESTED,NO_CONCERN_OBSERVED,CONCERN_OBSERVED'],
          'buyer_verdict'=>['required','in:REVIEW_REQUIRED,CONSIDER,NEGOTIATE,AVOID'],
          'transmission_type'=>['required','in:MANUAL,AUTOMATIC,CVT,AMT,DCT_DSG,OTHER'],
          'powertrain'=>['required','array'],
          'powertrain.*.status'=>['required','in:NOT_TESTED,GOOD,FAIR,POOR,NOT_APPLICABLE'],
          'powertrain.*.note'=>['nullable','string','max:500'],
          'market_low'=>['nullable','numeric','gte:0','max:999999999'],
          'market_high'=>['nullable','numeric','gte:market_low','max:999999999'],
          'repair_estimate'=>['nullable','numeric','gte:0','max:999999999'],
          'approved_low'=>['nullable','numeric','gte:0','max:999999999'],
          'approved_high'=>['nullable','numeric','gte:approved_low','max:999999999'],
          'valuation_basis'=>['nullable','string','max:250'],
          'buyer_summary'=>['nullable','string','max:3000'],
          'critical_findings'=>['nullable','string','max:3000'],
          'valuation_reason'=>['nullable','string','max:1500'],
          'inspector_name'=>['nullable','string','max:160'],
          'revision'=>['nullable','integer','min:1'],
        ]);
    }

    public function save(Request $request,int $job)
    {
        $this->assertAdmin($request);
        $card=$this->job($job);
        $input=$this->inputs($request);
        $actor=(int)$request->user()->id;
        DB::transaction(function()use($job,$actor,$input) {
            DB::table('job_cards')->where('id',$job)->lockForUpdate()->first();
            $r=$this->latest($job);
            if($r && $r->status==='APPROVED') {
                throw ValidationException::withMessages([
                    'revision'=>'This report is approved and locked. Create a revision to change it.'
                ]);
            }
            if($r && isset($input['revision']) && (int)$input['revision']!==(int)$r->revision){
                throw ValidationException::withMessages(['revision'=>'Report revision changed. Refresh.']);
            }
            $marketLow=isset($input['market_low']) ? (float)$input['market_low'] : null;
            $marketHigh=isset($input['market_high']) ? (float)$input['market_high'] : null;
            $repair=isset($input['repair_estimate']) ? (float)$input['repair_estimate'] : null;
            $powertrain=[];
            foreach(self::POWERTRAIN_CHECKS as $key=>$meta) {
                $row=$input['powertrain'][$key]??null;
                if(!is_array($row))throw ValidationException::withMessages(['powertrain'=>'Complete every Powertrain & Road Test row.']);
                $powertrain[$key]=['status'=>(string)$row['status'],'note'=>trim((string)($row['note']??''))];
            }
            // AM285_AUTO_APPROVED_RANGE_V1: default final range to comparable
            // market range less estimated repairs; Admin may still override it.
            $indicativeLow=is_null($marketLow)||is_null($repair) ? null : max(0,$marketLow-$repair);
            $indicativeHigh=is_null($marketHigh)||is_null($repair) ? null : max(0,$marketHigh-$repair);
            $approvedLow=isset($input['approved_low']) ? (float)$input['approved_low'] : $indicativeLow;
            $approvedHigh=isset($input['approved_high']) ? (float)$input['approved_high'] : $indicativeHigh;
            $fields=[
                'structural_status'=>$input['structural_status'],
                'flood_status'=>$input['flood_status'],
                'odometer_status'=>$input['odometer_status'],
                'documents_status'=>$input['documents_status'],
                'road_test_status'=>$input['road_test_status'],
                'buyer_verdict'=>$input['buyer_verdict'],
                'transmission_type'=>$input['transmission_type'],
                'powertrain_checks_json'=>json_encode($powertrain,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'market_low'=>$marketLow,
                'market_high'=>$marketHigh,
                'repair_estimate'=>$repair,
                'indicative_low'=>$indicativeLow,
                'indicative_high'=>$indicativeHigh,
                'approved_low'=>$approvedLow,
                'approved_high'=>$approvedHigh,
                'valuation_basis'=>$input['valuation_basis']??null,
                'buyer_summary'=>$input['buyer_summary']??null,
                'critical_findings'=>$input['critical_findings']??null,
                'valuation_reason'=>$input['valuation_reason']??null,
                'inspector_name'=>$input['inspector_name']??null,
                'updated_at'=>now(),
            ];
            if($r) {
                DB::table('am285_buyer_reports')->where('id',$r->id)
                    ->where('status','DRAFT')->update($fields);
            } else {
                $fields+=['job_card_id'=>$job,'revision'=>1,'status'=>'DRAFT',
                    'created_by'=>$actor,'created_at'=>now()];
                DB::table('am285_buyer_reports')->insert($fields);
            }
        },3);
        return redirect()->route('erp.buyer-pdi.show',$job)
            ->with('success','Buyer PDI valuation and Powertrain/Road Test findings saved. Approval is required before customer-ready printing.');
    }

    public function approve(Request $request,int $job)
    {
        $this->assertAdmin($request);
        $this->job($job);
        $request->validate(['revision'=>['required','integer','min:1'],
                             'approval_ack'=>['required','accepted']]);
        DB::transaction(function()use($request,$job) {
            $card=DB::table('job_cards')->where('id',$job)->lockForUpdate()->first();
            $r=$this->latest($job);
            if(!$r || $r->status!=='DRAFT' || (int)$r->revision!==(int)$request->input('revision')){
                throw ValidationException::withMessages(['revision'=>'A current draft must be saved before approval.']);
            }
            $rows=$this->snapshot($card);
            if (($r->road_test_status??'NOT_TESTED')==='NOT_TESTED') {
                throw ValidationException::withMessages(['road_test_status'=>'Complete and record the overall Road Test result before approval.']);
            }
            $powertrain=$this->powertrainValues($r);
            $transmission=strtoupper(trim((string)($r->transmission_type??'')));
            if(!in_array($transmission,self::TRANSMISSIONS,true)){
                throw ValidationException::withMessages(['transmission_type'=>'Select the vehicle transmission type before approval.']);
            }
            foreach($this->requiredPowertrainKeys($transmission) as $key) {
                $result=$powertrain[$key]??['status'=>'NOT_TESTED','note'=>''];
                if(!in_array($result['status'],['GOOD','FAIR','POOR'],true)){
                    throw ValidationException::withMessages(['powertrain'=>'Complete required Powertrain & Road Test: '.self::POWERTRAIN_CHECKS[$key][0].'.']);
                }
                if(in_array($result['status'],['FAIR','POOR'],true) && trim((string)$result['note'])===''){
                    throw ValidationException::withMessages(['powertrain'=>'Enter the finding for '.self::POWERTRAIN_CHECKS[$key][0].'.']);
                }
            }
            $combinedRows=array_merge($rows,$this->powertrainRows($r));
            $stats=$this->score($combinedRows);
            if(!$stats['count'] || strtolower((string)$card->inspection_status)!=='completed'){
                throw ValidationException::withMessages([
                    'revision'=>'Complete and submit the vehicle inspection before approving buyer report.'
                ]);
            }
            foreach(['market_low','market_high','repair_estimate','approved_low','approved_high',
                     'inspector_name'] as $field){
                if($r->{$field}===null || trim((string)$r->{$field})===''){
                    throw ValidationException::withMessages([
                        $field=>'Complete market basis, repair estimate, approved range and inspector review before approval.'
                    ]);
                }
            }
            if((float)$r->approved_low>(float)$r->approved_high ||
               $r->buyer_verdict==='REVIEW_REQUIRED'){
                throw ValidationException::withMessages(['buyer_verdict'=>'Admin buyer verdict and approved valuation range are mandatory.']);
            }
            if(in_array('CONCERN_OBSERVED',[$r->structural_status,$r->flood_status],true)
               && trim((string)$r->critical_findings)===''){
                throw ValidationException::withMessages(['critical_findings'=>'Describe observed structural/flood concerns before approval.']);
            }
            $json=json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            DB::table('am285_buyer_reports')->where('id',$r->id)->where('status','DRAFT')
                ->update(['inspection_snapshot'=>$json,'inspection_hash'=>hash('sha256',$json),
                    'observed_score'=>$stats['score'],'observed_count'=>$stats['count'],
                    'status'=>'APPROVED','approved_by'=>(int)$request->user()->id,
                    'approved_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('erp.buyer-pdi.show',$job)
            ->with('success','Buyer PDI report approved and inspection snapshot locked for printing.');
    }

    public function revise(Request $request,int $job)
    {
        $this->assertAdmin($request);
        $this->job($job);
        $request->validate(['reason'=>['required','string','min:12','max:400']]);
        DB::transaction(function()use($request,$job) {
            DB::table('job_cards')->where('id',$job)->lockForUpdate()->first();
            $last=$this->latest($job);
            abort_unless($last && $last->status==='APPROVED',409,'Only an approved report may be revised.');
            $copy=(array)$last;
            unset($copy['id']);
            $copy['revision']=(int)$last->revision+1;
            $copy['status']='DRAFT';
            $copy['inspection_snapshot']=null;
            $copy['inspection_hash']=null;
            $copy['observed_score']=null;
            $copy['observed_count']=0;
            $copy['approved_at']=null;$copy['approved_by']=null;
            $copy['created_by']=(int)$request->user()->id;
            $copy['created_at']=now();$copy['updated_at']=now();
            $copy['valuation_reason']=trim((string)$last->valuation_reason)
                ."\nRevision request: ".trim((string)$request->input('reason'));
            DB::table('am285_buyer_reports')->insert($copy);
        },3);
        return redirect()->route('erp.buyer-pdi.show',$job)
            ->with('success','New draft revision created; previous approved report preserved.');
    }

    public function print(Request $request,int $job): View
    {
        $this->assertAdmin($request);
        $card=$this->job($job);
        $revision=$request->query('revision');
        // AM285_PRINT_UI_V2: Admin may print a clearly watermarked draft preview;
        // only APPROVED revisions are customer-ready and remain locked snapshots.
        $q=DB::table('am285_buyer_reports')->where('job_card_id',$job);
        if($revision!==null)$q->where('revision',(int)$revision);
        $report=$q->orderByDesc('revision')->first();
        abort_unless($report,404,'Save the Buyer PDI valuation draft before printing.');
        return view('buyer-pdi.report',$this->data($card,$report,true));
    }
}

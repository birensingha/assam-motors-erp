<?php
// Staging-only read-only verification of the current reported OSL item.
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Web\AdminMasterItemLedgerController;
set_exception_handler(static function(\Throwable $e):void {fwrite(STDERR,'OSL_LEDGER_VERIFY_FAILED: '.$e->getMessage().PHP_EOL);exit(1);});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$controller=app(AdminMasterItemLedgerController::class);
$method=new ReflectionMethod($controller,'oslReport');$method->setAccessible(true);
$report=static fn($m)=>$method->invoke($controller,$m,null,null)['events'];
$has=static fn($events,$id)=>collect($events)->contains(fn($e)=>($e['type']??'')==='OSL · JC BILLING' && (int)($e['sort_id']??0)===(int)$id);
$masters=DB::table('workshop_osl_master')->whereRaw('LOWER(TRIM(osl_name))=LOWER(TRIM(?))',['PAINTING COMPLETE FENDER LH'])->get();
if($masters->count()!==1)throw new RuntimeException('Reported new master missing or ambiguous');
$new=$masters->first();
$rows=DB::table('job_card_labour')->whereRaw("UPPER(TRIM(COALESCE(mechanic_name,'')))='OSL'")
 ->whereRaw('LOWER(TRIM(description))=LOWER(TRIM(?))',[$new->osl_name])->get();
$events=$report($new);
$checked=0;
foreach($rows as $row){
 if((string)$row->rot_code===(string)$new->osl_code)continue;
 $old=DB::table('workshop_osl_master')->where('osl_code',$row->rot_code)->first();
 if(!$old)continue;
 $proof=DB::table('job_card_change_audits')->where('entity_id',$row->id)->where('job_card_id',$row->job_card_id)
   ->where('entity_type','JOB_CARD_LABOUR')->where('action','OSL_EDIT_FIX55')->get()->contains(function($a)use($row){
     $before=json_decode($a->before_json??'',true);$after=json_decode($a->after_json??'',true);
     $normalize=static fn($x)=>mb_strtolower(trim((string)$x));
     return is_array($before)&&is_array($after)&&($after['rot_code']??null)===$row->rot_code &&
       $normalize($after['description']??'')===$normalize($row->description) &&
       $normalize($before['description']??'')!==$normalize($row->description);
   });
 if(!$proof)continue;
 if(!$has($events,$row->id))throw new RuntimeException('Replacement missing from new item ledger');
 if($has($report($old),$row->id))throw new RuntimeException('Replacement still in old item ledger');
 $checked++;
}
echo 'OSL_REPORTED_ITEM_AUDITED_REPLACEMENTS_VERIFIED='.$checked.PHP_EOL;
if(!$checked)throw new RuntimeException('No audit-proven stale reference for reported item found; exact complaint not verified');
echo "OSL_OLD_LEDGER_REMOVED_NEW_LEDGER_PRESENT_PASS\n";
echo "OSL_LEDGER_READ_ONLY_VERIFICATION_COMPLETE\n";

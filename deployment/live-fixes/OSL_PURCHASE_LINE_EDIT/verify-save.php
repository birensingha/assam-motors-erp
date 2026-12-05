<?php
// Staging-only actual controller save test, rolled back before exit.
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Web\AdminOslPurchaseBatchController;
use Illuminate\Validation\ValidationException;
set_exception_handler(static function(\Throwable $e):void {
 if($e instanceof ValidationException)fwrite(STDERR,'OSL_VALIDATION: '.json_encode($e->errors()).PHP_EOL);
 else if($e instanceof \Illuminate\Database\QueryException)fwrite(STDERR,'OSL_SQL_ERROR: '.($e->errorInfo[0]??'').' '.($e->errorInfo[1]??'').' '.($e->errorInfo[2]??'').PHP_EOL);
 else fwrite(STDERR,'OSL_TEST_ERROR: '.$e->getMessage().PHP_EOL);
 exit(1);
});
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
$tables=['workshop_purchases','workshop_purchase_batches','purchase_audit_logs'];
foreach($tables as $t){
 $engine=DB::selectOne("SELECT ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",[$t]);
 if(strtoupper($engine->e??'')!=='INNODB')throw new RuntimeException('Nontransactional table '.$t);
}
if(DB::select("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('".implode("','",$tables)."')"))throw new RuntimeException('Triggers present; refusing save test');
$admin=DB::table('erp_auth_users')->where('active',1)->where('role','admin')->first();
if(!$admin)throw new RuntimeException('No authorized fixture');
$user=\App\Models\ErpAuthUser::query()->findOrFail($admin->id);
$c=app(AdminOslPurchaseBatchController::class);
$app['session']->driver()->start();
$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
$anchor=DB::table('workshop_purchases')->where('purchase_type','OSL')->where('purchase_batch_no','OB-261205110729-512')->whereRaw("UPPER(COALESCE(record_status,'ACTIVE')) <> 'DELETED'")->orderBy('id')->first();
if(!$anchor)throw new RuntimeException('Requested bill missing');
DB::beginTransaction();
try {
 $get=\Illuminate\Http\Request::create('/erp/purchases/osl-batches/'.$anchor->id.'/edit','GET');
 $get->setUserResolver(fn()=>$user);
 $view=$c->edit($get,(int)$anchor->id);
 $d=$view->getData();
 if($d['blocked'])throw new RuntimeException('Supplier lock: '.$d['blocked']);
 $candidate=$d['eligibleLabour']->first();
 if(!$candidate)throw new RuntimeException('No eligible unpurchased OSL work');
 // Serialize the rendered form, exactly as the browser submits successful controls.
 $dom=new DOMDocument();
 libxml_use_internal_errors(true);
 $dom->loadHTML('<?xml encoding="UTF-8">'.$view->render(),LIBXML_NONET);
 libxml_clear_errors();
 $xp=new DOMXPath($dom);$pairs=[];
 foreach($xp->query('//*[@id="am241-edit-form"]//input[@name] | //*[@id="am241-edit-form"]//textarea[@name] | //*[@id="am241-edit-form"]//select[@name]') as $el){
  if($el->hasAttribute('disabled'))continue;
  if($el->tagName==='select'){
   $opt=$xp->query('.//option[@selected]',$el)->item(0)??$xp->query('.//option',$el)->item(0);
   $value=$opt?($opt->hasAttribute('value')?$opt->getAttribute('value'):$opt->textContent):'';
  }elseif($el->tagName==='textarea')$value=$el->textContent;
  else $value=$el->getAttribute('value');
  $pairs[]=urlencode($el->getAttribute('name')).'='.urlencode($value);
 }
 parse_str(implode('&',$pairs),$data);
 $data['reason']='Automated rollback-only OSL purchase correction test';
 if(count($data['lines']??[])!==count($d['lines']))throw new RuntimeException('Rendered form lost existing lines');
 echo 'OSL_FORM_SERIALIZED_LINES='.count($data['lines']).PHP_EOL;
 $before=DB::table('workshop_purchases')->where('purchase_batch_no',$anchor->purchase_batch_no)->orderBy('id')->get()->toJson();
 $headerBefore=DB::table('workshop_purchase_batches')->where('batch_no',$anchor->purchase_batch_no)->first();
 $protectedBefore=[];
 foreach($d['lines'] as $line)if(in_array((int)$line->id,$d['protectedIds'],true))$protectedBefore[$line->id]=(array)$line;
 $editId=null;
 foreach($data['lines'] as &$line)if(!in_array((int)$line['purchase_id'],$d['protectedIds'],true)){
  $editId=(int)$line['purchase_id'];$line['unit_cost']=(float)$line['unit_cost']+1; $expectedRate=$line['unit_cost'];break;
 }
 unset($line);
 if(!$editId)throw new RuntimeException('No editable line');
 $data['lines'][1000]=['job_card_id'=>$candidate->job_card_id,'labour_line_id'=>$candidate->id,'osl_master_id'=>null,'description'=>$candidate->description,'qty'=>1,'unit_cost'=>100,'discount_percent'=>0,'gst_mode'=>'NONE','gst_percent'=>0];
 // Mirror Laravel TrimStrings and ConvertEmptyStringsToNull.
 $clean=static function($v)use(&$clean){if(is_array($v))return array_map($clean,$v);return is_string($v)?(trim($v)===''?null:trim($v)):$v;};
 $req=\Illuminate\Http\Request::create('/erp/purchases/osl-batches/'.$anchor->id,'PUT',$clean($data));
 $req->setUserResolver(fn()=>$user);$req->setLaravelSession($app['session']->driver());
 $result=$c->update($req,(int)$anchor->id);
 $row=DB::table('workshop_purchases')->where('id',$editId)->first();
 if(abs((float)$row->unit_cost-$expectedRate)>0.001)throw new RuntimeException('Existing line did not update');
 $added=DB::table('workshop_purchases')->where('purchase_batch_no',$anchor->purchase_batch_no)->where('labour_line_id',$candidate->id)->first();
 if(!$added)throw new RuntimeException('New line not saved');
 foreach($protectedBefore as $id=>$old)if((array)DB::table('workshop_purchases')->where('id',$id)->first()!==$old)throw new RuntimeException('Protected row modified');
 $head=DB::table('workshop_purchase_batches')->where('batch_no',$anchor->purchase_batch_no)->first();
 $active=DB::table('workshop_purchases')->where('purchase_batch_no',$anchor->purchase_batch_no)->whereRaw("UPPER(COALESCE(record_status,'ACTIVE')) <> 'DELETED'");
 if((int)$head->item_count!==$active->count() || abs((float)$head->grand_total-round((float)$active->sum('total_amount'),0,PHP_ROUND_HALF_UP))>0.001)throw new RuntimeException('Batch total mismatch');
 if(!DB::table('purchase_audit_logs')->where('purchase_id',$added->id)->where('action','ADD_OSL_PURCHASE_LINE')->exists())throw new RuntimeException('Add audit missing');
 echo "OSL_ACTUAL_CONTROLLER_ADD_EDIT_TOTAL_AUDIT_PASS\n";
}finally{
 while(DB::transactionLevel()>0)DB::rollBack();
 echo "OSL_TEST_ROLLBACK_COMPLETE\n";
}
if(isset($before) && DB::table('workshop_purchases')->where('purchase_batch_no',$anchor->purchase_batch_no)->orderBy('id')->get()->toJson()!==$before)throw new RuntimeException('Rollback record mismatch');
echo "OSL_PERMANENT_RECORDS_UNCHANGED_PASS\n";

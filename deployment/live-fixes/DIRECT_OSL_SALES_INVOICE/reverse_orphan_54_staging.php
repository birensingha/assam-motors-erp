<?php
declare(strict_types=1);
/**
 * Targeted owner-requested STAGING subledger correction, not a GST credit note.
 * Retain original invoice header and debit. No fabricated tax/service snapshots.
 */
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
function requireCondition(bool $ok,string $message):void {
    if(!$ok)throw new RuntimeException($message);
}
function cents($x):int{return (int)round((float)$x*100);}
$root=realpath($argv[1]??'');
requireCondition($root!==false && basename($root)==='assam-erp-staging' && is_file($root.'/artisan'),'Wrong staging root');
chdir($root);
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$apply=in_array('--apply',$argv,true);
$id=54;$number='INV-2026-00054';$ref='OSLR-2026-00054';
$tables=['invoices','customer_ledger','direct_invoice_requests','direct_osl_invoice_details','direct_osl_invoice_lines','invoice_credit_notes','customer_payments','customer_payment_allocations','customer_journal_allocations','workshop_purchases'];
foreach($tables as $t){
    $engine=DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$t]);
    requireCondition($engine!==null && strtoupper((string)$engine->engine)==='INNODB','Required transactional table missing: '.$t);
}
foreach(['invoices','customer_ledger'] as $t){
    requireCondition(DB::select('SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?',[$t])===[],'Unexpected trigger on '.$t);
}
$audit='direct_osl_recovery_adjustments';
$verify=function(bool $lock)use($id,$number,$ref,$audit):array{
    $q=DB::table('invoices')->where('id',$id)->where('invoice_no',$number);if($lock)$q->lockForUpdate();
    $i=$q->first();requireCondition($i!==null,'Target invoice missing');
    requireCondition($i->job_card_id===null && $i->original_job_card_id===null && $i->vehicle_id===null,'Unexpected vehicle/job card linkage');
    requireCondition(cents($i->grand_total)===36600 && cents($i->subtotal)===31000 && cents($i->gst_total)===5580 && cents($i->parts_total)===0 && cents($i->labour_total)===31000 && cents($i->tax_total)===5580 && cents($i->pre_round_total)===36580 && cents($i->round_off)===20,'Original totals differ from verified audit');
    $source=DB::table('direct_invoice_requests')->where('invoice_id',$id)->get();
    requireCondition($source->count()===1 && $source->first()->source_kind==='DIRECT_OSL','Source identity mismatch');
    foreach(['direct_osl_invoice_details','direct_osl_invoice_lines','invoice_credit_notes','customer_payments','customer_payment_allocations','customer_journal_allocations'] as $t){
        requireCondition(Schema::hasColumn($t,'invoice_id') && !DB::table($t)->where('invoice_id',$id)->exists(),'Unexpected linked record in '.$t);
    }
    requireCondition(Schema::hasColumn('workshop_purchases','direct_osl_invoice_id')&&!DB::table('workshop_purchases')->where('direct_osl_invoice_id',$id)->exists(),'Linked OSL purchase or unverified schema');
    // Detect other explicit invoice references before posting, not generic ID collisions.
    $cols=DB::select("SELECT TABLE_NAME AS t,COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('invoice_id','direct_osl_invoice_id','original_invoice_id','source_invoice_id','against_invoice_id','sales_invoice_id','allocated_invoice_id')");
    $allowed=['invoices','customer_ledger','direct_invoice_requests','direct_osl_invoice_details','direct_osl_invoice_lines','invoice_credit_notes','customer_payments','customer_payment_allocations','customer_journal_allocations','workshop_purchases',$audit];
    foreach($cols as $col){
        if(in_array($col->t,$allowed,true))continue;
        if(DB::table($col->t)->where($col->c,$id)->exists())throw new RuntimeException('Unreviewed linked record in '.$col->t);
    }
    $q=DB::table('customer_ledger')->where('invoice_id',$id);if($lock)$q->lockForUpdate();$rows=$q->get();
    $original=$rows->first(fn($x)=>$x->reference_type==='INVOICE' && (int)$x->reference_id===$id);
    requireCondition($original!==null && (int)$original->customer_id===(int)$i->customer_id && $original->reference_no===$number && strtoupper($original->entry_type)==='DEBIT' && $original->job_card_id===null && $original->vehicle_id===null && $original->payment_id===null && cents($original->amount)===36600 && cents($original->debit)===36600 && cents($original->credit)===0,'Original ledger debit mismatch');
    $recovery=Schema::hasTable($audit)?DB::table($audit)->where('invoice_id',$id)->first():null;
    if($recovery){
        $credit=$rows->first(fn($x)=>$x->reference_type==='OSL_RECOVERY' && (int)$x->reference_id===(int)$recovery->id && $x->reference_no===$ref);
        requireCondition($rows->count()===2 && $credit!==null && (int)$credit->customer_id===(int)$i->customer_id && cents($credit->credit)===36600 && cents($credit->debit)===0 && cents($credit->amount)===36600 && strtoupper($credit->entry_type)==='CREDIT' && strtolower($i->status)==='reversed' && cents($i->balance_due)===0 && cents($i->balance_total)===0 && cents($i->paid_amount)===0 && cents($i->paid_total)===0 && cents($recovery->amount)===36600 && $recovery->tax_review_status==='PENDING','Existing recovery inconsistent');
        return [$i,$original,$recovery];
    }
    requireCondition(strtolower($i->status)==='issued' && cents($i->paid_amount)===0 && cents($i->paid_total)===0 && cents($i->balance_due)===36600 && cents($i->balance_total)===36600 && $rows->count()===1,'Invoice not fully unpaid and unadjusted');
    requireCondition(!DB::table('customer_ledger')->where('reference_no',$ref)->exists(),'Recovery reference already exists');
    return [$i,$original,null];
};
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{[$before,$original,$existing]=$verify(false);}finally{DB::rollBack();}
if($existing){echo "DIRECT_OSL_54_ALREADY_REVERSED; DUE=0.00; GST_REVIEW_PENDING\n";exit(0);}
echo "DIRECT_OSL_54_RECOVERY_PREFLIGHT_PASS; UNPAID=366.00; GST_REVIEW_PENDING\n";
if(!$apply)exit(0);
if(!Schema::hasTable($audit)){
    Schema::create($audit,function(Blueprint $t){
        $t->bigIncrements('id');$t->unsignedBigInteger('invoice_id')->unique();
        $t->string('reference_no',40)->unique();$t->unsignedBigInteger('customer_id');
        $t->decimal('amount',12,2);$t->decimal('original_taxable',12,2);$t->decimal('original_gst',12,2);
        $t->decimal('original_round_off',12,2);$t->string('tax_review_status',20);
        $t->string('reason',255);$t->string('operation_origin',150);
        $t->longText('original_snapshot');$t->string('backup_sha256',64);
        $t->date('entry_date');$t->timestamp('created_at');
    });
}
$reason='Owner-requested internal reversal of incomplete Direct OSL invoice; original OSL snapshots missing. GST review pending.';
DB::transaction(function()use($verify,$audit,$id,$number,$ref,$root,$reason){
    [$i,$original,$existing]=$verify(true);
    if($existing)return;
    $source=DB::table('direct_invoice_requests')->where('invoice_id',$id)->first();
    $snapshot=json_encode(['invoice'=>(array)$i,'original_debit'=>(array)$original,'source'=>(array)$source,'missing'=>['vehicle_snapshot','service_lines'],'tax_note'=>'No GST credit note generated; original tax treatment requires separate finance review'],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
    $dir=$root.'/storage/app/direct-osl-recovery-private';
    $old=umask(0077);
    try{
        if(!is_dir($dir))requireCondition(mkdir($dir,0700,true),'Backup directory failed');
        requireCondition(!is_link($dir) && (fileperms($dir)&0077)===0,'Backup directory not private');
        $file=$dir.'/invoice54-'.bin2hex(random_bytes(8)).'.json';
        $handle=fopen($file,'xb');requireCondition($handle!==false,'Backup open failed');
        try{requireCondition(fwrite($handle,$snapshot)===strlen($snapshot),'Backup write failed');requireCondition(fflush($handle),'Backup flush failed');}finally{fclose($handle);}
        requireCondition(hash_file('sha256',$file)===hash('sha256',$snapshot),'Backup checksum mismatch');
    }finally{umask($old);}
    $now=now('Asia/Kolkata');$date=$now->toDateString();
    $rid=DB::table($audit)->insertGetId([
        'invoice_id'=>$id,'reference_no'=>$ref,'customer_id'=>$i->customer_id,'amount'=>$i->grand_total,
        'original_taxable'=>$i->subtotal,'original_gst'=>$i->gst_total,'original_round_off'=>$i->round_off,
        'tax_review_status'=>'PENDING','reason'=>$reason,'operation_origin'=>'Owner requested reversal via project chat; staging repair workflow',
        'original_snapshot'=>$snapshot,'backup_sha256'=>hash('sha256',$snapshot),'entry_date'=>$date,'created_at'=>$now
    ]);
    DB::table('customer_ledger')->insert([
        'customer_id'=>$i->customer_id,'customer_name'=>$i->customer_name,'customer_email'=>$i->customer_email,
        'invoice_id'=>$id,'payment_id'=>null,'job_card_id'=>null,'vehicle_id'=>null,
        'entry_type'=>'CREDIT','amount'=>$i->grand_total,'debit'=>0,'credit'=>$i->grand_total,
        'reference_type'=>'OSL_RECOVERY','reference_id'=>$rid,'reference_no'=>$ref,
        'note'=>$reason,'narration'=>'Internal OSL reversal against '.$number.'; GST review pending (not a GST credit note)',
        'entry_date'=>$date,'created_at'=>$now,
    ]);
    requireCondition(DB::table('invoices')->where('id',$id)->where('status','issued')->update([
        'status'=>'reversed','returned_at'=>$now,'return_reason'=>$reason,'balance_due'=>0,'balance_total'=>0,
    ])===1,'Invoice status update failed');
    // Re-verify entire ledger, exact amount, status and absence of statutory CN before commit.
    [$after,$debit,$recovery]=$verify(true);
    requireCondition($recovery!==null && cents(DB::table('customer_ledger')->where('invoice_id',$id)->sum('debit'))===36600 && cents(DB::table('customer_ledger')->where('invoice_id',$id)->sum('credit'))===36600,'Reversal postcondition failed');
},3);
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{[$after,$debit,$recovery]=$verify(false);requireCondition($recovery!==null,'Recovery missing after commit');}finally{DB::rollBack();}
echo "DIRECT_OSL_54_INTERNAL_REVERSAL_PASS; DEBIT=366.00; CREDIT=366.00; DUE=0.00; GST_REVIEW_PENDING; NO_GST_CREDIT_NOTE\n";

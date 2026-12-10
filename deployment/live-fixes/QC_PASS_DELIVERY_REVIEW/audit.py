#!/usr/bin/env python3
from pathlib import Path
import re,sys,subprocess
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for p in (root/'app/Http/Controllers/Web').glob('*.php'):
 s=p.read_text(errors='replace')
 if p.name=='AdminJobCardLifecyclePageController.php' or 'Admin QC submission is unavailable' in s or re.search(r'function\s+(readyForDelivery|deliver|markDelivered|closeJobCard|qualityCheck)',s,re.I):
  print('SOURCE',p.relative_to(root))
  if len(s)<45000:print(s)
  else:
   lines=s.splitlines()
   for i,l in enumerate(lines):
    if re.search(r'function\s+\w*(deliver|close|quality|qc|invoice)\w*\(',l,re.I):
     end=next((j for j in range(i+1,len(lines)) if re.match(r'\s*(public|private|protected)\s+function',lines[j])),len(lines))
     print('\n'.join(lines[i:end])[:14000])
for p in [root/'resources/views/job-cards/show.blade.php',root/'routes/web.php']:
 print('SOURCE',p.relative_to(root))
 lines=p.read_text(errors='replace').splitlines();ix=set()
 for i,l in enumerate(lines):
  if re.search(r'ready.for.delivery|mark.delivered|delivery|quality.check|admin.qc|qc.review|qc.pass|close.job|closeJob',l,re.I):
   ix.update(range(max(0,i-2),min(len(lines),i+3)))
 for i in sorted(ix):print(i+1,lines[i][:1000])
code=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$j=DB::table('job_cards')->where('job_no','JC-20261126-00071')->first();
if(!$j||$j->vehicle_reg_no!=='AS01BG5519')throw new RuntimeException('Target identity mismatch');
$pick=fn($r,$keys)=>array_intersect_key((array)$r,array_flip($keys));
echo 'TARGET_JC '.json_encode($pick($j,['id','job_no','vehicle_reg_no','status','customer_public_status','invoice_id','completed_at','closed_at','delivered_at','ready_for_delivery_at','updated_at'])).PHP_EOL;
echo 'JC_STATUS_COLUMNS '.json_encode(array_values(array_filter(Schema::getColumnListing('job_cards'),fn($v)=>preg_match('/status|deliver|qc|quality|closed|completed|invoice/', $v)))).PHP_EOL;
foreach(DB::table('invoices')->where('job_card_id',$j->id)->get() as $r)echo 'TARGET_INVOICE '.json_encode($pick($r,['id','invoice_no','status','grand_total','paid_amount','balance_due','invoice_date','returned_at'])).PHP_EOL;
foreach(DB::select("SELECT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='job_card_id' AND (TABLE_NAME LIKE '%quality%' OR TABLE_NAME LIKE '%qc%' OR TABLE_NAME LIKE '%defect%' OR TABLE_NAME LIKE '%status%')") as $t){
 $rows=DB::table($t->t)->where('job_card_id',$j->id)->get();
 echo 'QC_TABLE '.$t->t.' COUNT='.$rows->count().' COLUMNS='.implode(',',Schema::getColumnListing($t->t)).PHP_EOL;
 foreach($rows as $r)echo 'QC_ROW '.$t->t.' '.json_encode($pick($r,['id','status','result','qc_status','assigned_staff_id','reviewed_at','completed_at','created_at','updated_at','passed_at','is_safety_critical','safety_critical','resolution_status','from_status','to_status','action'])).PHP_EOL;
}
echo 'QC_TARGET_AUDIT_COMPLETE_NO_WRITES'.PHP_EOL;
"""
subprocess.run(['php','-r',code],cwd=root,check=True)

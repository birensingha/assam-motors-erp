from pathlib import Path
import sys,re,subprocess
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for rel in ['resources/views/job-cards/partials/planned-rot-delete.blade.php','app/Services/RotWorkflowService.php']:
 p=root/rel;print('FILE',rel);s=p.read_text(errors='replace')
 if 'blade' in rel:print(s)
 else:
  ls=s.splitlines()
  for i,l in enumerate(ls):
   if re.search(r'function\s+\w*(assign|start|segment|cancel|history)\w*\(',l,re.I):
    end=next((j for j in range(i+1,len(ls)) if re.match(r'\s*(public|private|protected)\s+(?:static\s+)?function',ls[j])),len(ls))
    print('\n'.join(ls[i:end])[:12000])
code=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
echo 'ROT_SEGMENTS '.json_encode(DB::table('rot_mechanic_segments')->where('job_card_id',80)->where('labour_line_id',253)->get()).PHP_EOL;
foreach(DB::select("SELECT TABLE_NAME AS t,COLUMN_NAME AS c,COLUMN_TYPE AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND (COLUMN_NAME IN ('rot_session_id','labour_line_id','job_card_labour_id','source_estimate_item_id','billing_line_id','customer_billing_line_id') OR (TABLE_NAME='rot_sessions' AND COLUMN_NAME='status'))") as $r)echo 'LINK_COLUMN '.json_encode($r).PHP_EOL;
foreach(DB::select("SELECT TABLE_NAME AS t,COLUMN_NAME AS c,REFERENCED_TABLE_NAME AS rt,REFERENCED_COLUMN_NAME AS rc FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IN ('rot_sessions','job_card_labour')") as $r)echo 'LINK_FK '.json_encode($r).PHP_EOL;
foreach(DB::select("SELECT TABLE_NAME AS t,COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('rot_session_id','labour_line_id','job_card_labour_id','billing_line_id','customer_billing_line_id')") as $r){
 if(in_array($r->t,['rot_sessions','job_card_labour']))continue;
 $value=$r->c==='rot_session_id'?'ROT261208211925TDCXW':253;
 $q=DB::table($r->t)->where($r->c,$value);
 if(Schema::hasColumn($r->t,'job_card_id'))$q->where('job_card_id',80);
 echo 'LINK_COUNT '.$r->t.'.'.$r->c.'='.$q->count().PHP_EOL;
}
echo 'ASSIGNED_ROT_LINK_AUDIT_COMPLETE'.PHP_EOL;
"""
subprocess.run(['php','-r',code],cwd=root,check=True)

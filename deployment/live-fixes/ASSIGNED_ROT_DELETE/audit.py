from pathlib import Path
import sys,re,subprocess
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/job-cards/show.blade.php'
ls=p.read_text(errors='replace').splitlines()
ix=set()
for i,l in enumerate(ls):
 if re.search(r'Delete ROT|rot.*(?:delete|destroy)|(?:delete|destroy).*rot',l,re.I) and not l.strip().startswith(('.', '//')):
  ix.update(range(max(0,i-18),min(len(ls),i+22)))
for i in sorted(ix):print('VIEW',i+1,ls[i][:1800])
for p in (root/'app').rglob('*.php'):
 s=p.read_text(errors='replace');ls=s.splitlines()
 for i,l in enumerate(ls):
  if re.search(r'function\s+\w*(?:delete|destroy|remove|reverse)\w*\(',l,re.I):
   end=next((j for j in range(i+1,len(ls)) if re.match(r'\s*(public|private|protected)\s+(?:static\s+)?function',ls[j])),len(ls))
   chunk='\n'.join(ls[i:end])
   if re.search(r'rot_sessions|RotSession|job_card_labour|deleteRot|removeRot',chunk,re.I):print('METHOD',p.relative_to(root),chunk[:18000])
for i,l in enumerate((root/'routes/web.php').read_text(errors='replace').splitlines(),1):
 if re.search(r'rot.*(?:delete|destroy)|(?:delete|destroy).*rot',l,re.I):print('ROUTE',i,l)
code=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$j=DB::table('job_cards')->where('job_no','JC-20261208-00080')->first();
if(!$j||$j->vehicle_reg_no!=='DL5CT8055')throw new RuntimeException('Target identity mismatch');
echo 'TARGET_JC '.json_encode(array_intersect_key((array)$j,array_flip(['id','status','invoice_id','job_no','vehicle_reg_no']))).PHP_EOL;
foreach(DB::table('job_card_labour')->where('job_card_id',$j->id)->get() as $r)echo 'TARGET_LABOUR '.json_encode($r).PHP_EOL;
foreach(DB::table('rot_sessions')->where('job_card_id',$j->id)->get() as $r)echo 'TARGET_ROT '.json_encode($r).PHP_EOL;
echo "ROT_DELETE_AUDIT_COMPLETE_NO_WRITES\n";
"""
subprocess.run(['php','-r',code],cwd=root,check=True)

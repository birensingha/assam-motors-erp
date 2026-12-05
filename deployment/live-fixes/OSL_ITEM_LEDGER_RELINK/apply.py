#!/usr/bin/env python3
"""Fix OSL billing identity and separate supplier cost from customer billing.
Staging source only. Existing records are reconciled separately."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
ctl=root/'app/Http/Controllers/Web/AdminJobCardOslLineController.php'
ledger=root/'app/Http/Controllers/Web/AdminMasterItemLedgerController.php'
old={p:p.read_text() for p in (ctl,ledger)}
marker='AM_OSL_ITEM_LEDGER_RELINK_V1'
if all(marker in s for s in old.values()):print('OSL_ITEM_LEDGER_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in old.values())
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]
 return s.replace(a,b,1)
s=once(old[ctl],"""          $fields=[
            'description'=>trim($d['description']),'standard_hours'=>$qty,""","""          // AM_OSL_ITEM_LEDGER_RELINK_V1: master identity must follow every OSL edit.
          $fields=[
            'rot_code'=>(string)$master->osl_code,
            'description'=>trim($d['description']),'standard_hours'=>$qty,""")
s=once(s,"'job_card_id'=>$job,'rot_code'=>$master ? (string)$master->osl_code : 'OSL','mechanic_id'=>0,","'job_card_id'=>$job,'mechanic_id'=>0,")
v=once(old[ledger],"""            ->where(function($w)use($master,$ids){
                $w->where('jl.rot_code',(string)$master->osl_code);
                if($ids)$w->orWhereIn('jl.id',array_unique($ids));
            });""","""            // AM_OSL_ITEM_LEDGER_RELINK_V1: supplier link cannot override a
            // recognized customer billing code. For previously edited rows,
            // use unique current description ONLY with matching edit audit evidence.
            // Historical invoice/purchase records remain untouched.
            ->where(function($w)use($master,$ids){
                $auditMismatch=static function($q){
                    $q->selectRaw('1')->from('job_card_change_audits as ca')
                        ->whereColumn('ca.entity_id','jl.id')->whereColumn('ca.job_card_id','jl.job_card_id')
                        ->where('ca.entity_type','JOB_CARD_LABOUR')->where('ca.action','OSL_EDIT_FIX55')
                        ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(CASE WHEN JSON_VALID(ca.after_json) THEN ca.after_json ELSE '{}' END,'$.rot_code'))=jl.rot_code")
                        ->whereRaw("LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(CASE WHEN JSON_VALID(ca.after_json) THEN ca.after_json ELSE '{}' END,'$.description'))))=LOWER(TRIM(jl.description))")
                        ->whereRaw("LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(CASE WHEN JSON_VALID(ca.before_json) THEN ca.before_json ELSE '{}' END,'$.description'))))<>LOWER(TRIM(jl.description))")
                        ->whereExists(function($replacement){
                            $replacement->selectRaw('1')->from('workshop_osl_master as replacement')
                                ->whereRaw('LOWER(TRIM(replacement.osl_name))=LOWER(TRIM(jl.description))')
                                ->whereRaw("COALESCE(replacement.osl_code,'')<>COALESCE(jl.rot_code,'')")
                                ->whereNotExists(function($duplicate){
                                    $duplicate->selectRaw('1')->from('workshop_osl_master as duplicate')
                                        ->whereColumn('duplicate.id','<>','replacement.id')
                                        ->whereRaw('LOWER(TRIM(duplicate.osl_name))=LOWER(TRIM(jl.description))');
                                });
                        });
                };
                $w->where(function($code)use($master,$auditMismatch){
                    $code->where('jl.rot_code',(string)$master->osl_code)->whereNotExists($auditMismatch);
                });
                $w->orWhere(function($legacy)use($master,$ids,$auditMismatch){
                    $legacy->where(function($unresolved)use($auditMismatch){
                        $unresolved->whereNotExists(function($known){
                            $known->selectRaw('1')->from('workshop_osl_master as om')
                                ->whereColumn('om.osl_code','jl.rot_code');
                        })->orWhereExists($auditMismatch);
                    });
                    $legacy->where(function($match)use($master,$ids){
                        $match->where(function($name)use($master){
                            $name->whereRaw('LOWER(TRIM(jl.description))=LOWER(TRIM(?))',[(string)$master->osl_name])
                                ->whereNotExists(function($other)use($master){
                                    $other->selectRaw('1')->from('workshop_osl_master as other')
                                        ->where('other.id','<>',(int)$master->id)
                                        ->whereRaw('LOWER(TRIM(other.osl_name))=LOWER(TRIM(jl.description))');
                                });
                        });
                        if($ids)$match->orWhere(function($linked)use($ids){
                            $linked->whereIn('jl.id',array_unique($ids))
                                ->whereNotExists(function($named){
                                    $named->selectRaw('1')->from('workshop_osl_master as named')
                                        ->whereRaw('LOWER(TRIM(named.osl_name))=LOWER(TRIM(jl.description))');
                                })
                                ->whereNotExists(function($otherPurchase){
                                    $otherPurchase->selectRaw('1')->from('workshop_purchases as other_purchase')
                                        ->where('other_purchase.purchase_type','OSL')
                                        ->whereColumn('other_purchase.labour_line_id','jl.id')
                                        ->whereNotNull('other_purchase.osl_master_id')
                                        ->groupBy('other_purchase.labour_line_id')
                                        ->havingRaw('COUNT(DISTINCT other_purchase.osl_master_id)>1');
                                });
                        });
                    });
                });
            });""")
candidate={ctl:s,ledger:v}
with tempfile.TemporaryDirectory() as d:
 for p,data in candidate.items():
  t=Path(d)/p.name;t.write_text(data)
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('OSL_ITEM_LEDGER_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists()
backup.mkdir(parents=True)
for p in old:shutil.copy2(p,backup/p.name)
def write(p,data):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'w') as f:f.write(data)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,data in candidate.items():write(p,data)
 for p,data in candidate.items():assert p.read_text()==data
except BaseException:
 for p,data in old.items():write(p,data)
 raise
print('OSL_ITEM_LEDGER_SOURCE_PATCH_APPLIED_NO_DATA_WRITES')

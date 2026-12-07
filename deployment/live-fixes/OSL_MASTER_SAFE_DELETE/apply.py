#!/usr/bin/env python3
"""Admin-only OSL master deletion for genuinely unused items. Staging source only."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
ctl=root/'app/Http/Controllers/Web/AdminOslQuickMasterController.php'
view=root/'resources/views/osl-masters/index.blade.php'
routes=root/'routes/web.php'
old={p:p.read_bytes() for p in (ctl,view,routes)}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
marker='AM_OSL_MASTER_SAFE_DELETE_V1'
if all(marker in s for s in src.values()):print('OSL_SAFE_DELETE_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in src.values())
assert all('AM_OSL_MASTER_BULK_CASE_V1' in s for s in src.values()),'Bulk master baseline not installed'
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]
 return s.replace(a,b,1)
s=once(src[ctl],"    public function update(Request $request,int $id): RedirectResponse",r"""    // AM_OSL_MASTER_SAFE_DELETE_V1: conservative, all-status usage checks.
    // Do not filter deleted purchases or excluded billing: historical use counts.
    private function deletionUsage(object $master): ?string
    {
        $schema=\Illuminate\Support\Facades\Schema::class;
        $required=[
          'workshop_purchases'=>['osl_master_id','purchase_type','description'],
          'job_card_labour'=>['mechanic_name','rot_code','description'],
          'job_estimate_items'=>['item_type','reference_id','item_code','description'],
          'workshop_osl_requests'=>['description'],
          'rot_sessions'=>['rot_code','rot_desc'],
          'am_purchase_return_lines'=>['item_description'],
          'job_card_change_audits'=>['before_json','after_json'],
          'purchase_audit_logs'=>['before_json','after_json'],
          'invoice_credit_notes'=>['original_snapshot'],
          'am193_deleted_job_card_audits'=>['snapshot_json'],
          'job_card_delete_audit'=>['snapshot_json'],
          'workshop_owner_audit_logs'=>['before_json','after_json','meta_json'],
        ];
        foreach($required as $table=>$columns){
            if(!$schema::hasTable($table) || !$schema::hasColumns($table,$columns))
                return 'Reference check unavailable: '.$table.'. Deletion blocked for safety.';
        }
        $id=(int)$master->id;
        $code=mb_strtolower(trim((string)$master->osl_code));
        $name=mb_strtolower(trim((string)$master->osl_name));
        if($code===''||$name==='')return 'Master identity incomplete.';
        // Lock matching transaction rows during the enclosing delete transaction.
        $same=static function($q,string $column,string $value){
            $q->whereRaw("LOWER(TRIM(COALESCE({$column},''))) = ?",[$value]);
        };
        $queries=[
          'Supplier purchase / history'=>DB::table('workshop_purchases')->where(function($q)use($id,$name,$same){
            $q->where('osl_master_id',$id)->orWhere(function($w)use($name,$same){
                $w->whereRaw("UPPER(TRIM(purchase_type))='OSL'");$same($w,'description',$name);
            });
          }),
          'Job Card labour / billing'=>DB::table('job_card_labour')->where(function($q)use($code,$name,$same){
            $same($q,'rot_code',$code);
            $q->orWhere(function($w)use($name,$same){
                $w->whereRaw("UPPER(TRIM(COALESCE(mechanic_name,'')))='OSL'");$same($w,'description',$name);
            });
          }),
          'Estimate / approved or historical'=>DB::table('job_estimate_items')->where(function($q)use($id,$code,$name,$same){
            $same($q,'item_code',$code);
            $q->orWhere(function($w)use($id,$name,$same){
                $w->whereRaw("UPPER(TRIM(item_type)) IN ('OSL','OUTSIDE LABOUR','OUTSIDE_LABOUR','OUTSIDE LABOR')");
                $w->where(function($x)use($id,$name,$same){
                    $x->where('reference_id',$id)->orWhere(function($n)use($name,$same){$same($n,'description',$name);});
                });
            });
          }),
          'OSL request'=>DB::table('workshop_osl_requests')->whereRaw("LOWER(TRIM(description))=?",[$name]),
          'ROT execution'=>DB::table('rot_sessions')->where(function($q)use($code,$name,$same){
              $same($q,'rot_code',$code);$q->orWhere(function($w)use($name,$same){$same($w,'rot_desc',$name);});
          }),
          'Supplier return history'=>DB::table('am_purchase_return_lines')->whereRaw("LOWER(TRIM(item_description))=?",[$name]),
        ];
        foreach($queries as $label=>$query)if($query->lockForUpdate()->first())return $label;
        // Check historical JSON snapshots, including removed or renamed rows.
        // Match explicit OSL ID, stable code, or exact service description.
        $matches=static function($value,$key=null)use(&$matches,$id,$code,$name):bool{
            if(is_array($value)){
                foreach($value as $k=>$v)if($matches($v,is_string($k)?strtolower($k):null))return true;
                // Estimate snapshots may use reference_id rather than osl_master_id.
                $type=strtoupper(trim((string)($value['item_type']??'')));
                if(in_array($type,['OSL','OUTSIDE LABOUR','OUTSIDE_LABOUR','OUTSIDE LABOR'],true)
                    && (int)($value['reference_id']??0)===$id)return true;
                return false;
            }
            if(!is_scalar($value))return false;
            if($key==='osl_master_id' && (string)$value===(string)$id)return true;
            if(!is_string($value))return false;
            $norm=mb_strtolower(trim($value));
            return $norm===$code || $norm===$name;
        };
        foreach(array_slice($required,6,null,true) as $table=>$columns){
            foreach(DB::table($table)->select($columns)->orderBy('id')->cursor() as $snapshot){
                foreach($columns as $column){
                    $raw=(string)($snapshot->$column??'');
                    if($raw==='')continue;
                    $decoded=json_decode($raw,true);
                    if(json_last_error()!==JSON_ERROR_NONE){
                        // Legacy malformed snapshots cannot safely be parsed.
                        // Block if a literal stable code or name is visible.
                        $lower=mb_strtolower($raw);
                        if(str_contains($lower,$code)||str_contains($lower,$name))return 'Historical record: '.$table;
                        continue;
                    }
                    if($matches($decoded))return 'Historical record: '.$table;
                }
            }
        }
        return null;
    }

    public function destroy(Request $request,int $id): RedirectResponse
    {
        $actor=$this->authorizeMaster($request);
        $data=$request->validate([
            'reason'=>['required','string','min:4','max:250'],
            'confirm_delete'=>['required','accepted'],
        ]);
        DB::transaction(function()use($actor,$id,$data){
            $row=DB::table('workshop_osl_master')->where('id',$id)->lockForUpdate()->first();
            abort_unless($row,404,'OSL Master not found.');
            $usage=$this->deletionUsage($row);
            if($usage!==null)throw \Illuminate\Validation\ValidationException::withMessages([
                'delete_osl'=>'Cannot delete '.$row->osl_name.': '.$usage.'. Used items must be retained; mark Inactive instead.'
            ]);
            // Audit and deletion are committed atomically. No financial writes.
            DB::table('workshop_owner_audit_logs')->insert([
                'admin_user_id'=>(int)$actor->id,'admin_name'=>(string)($actor->name??'Admin'),
                'action'=>'OSL_MASTER_DELETE_UNUSED','entity_type'=>'OSL_MASTER','entity_id'=>(string)$id,
                'job_card_id'=>null,'staff_id'=>null,'reason'=>trim($data['reason']),
                'before_json'=>json_encode((array)$row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                'after_json'=>null,'meta_json'=>json_encode(['reference_check'=>'unused','source'=>'OSL Master']),
                'created_at'=>now(),
            ]);
            DB::table('workshop_osl_master')->where('id',$id)->delete();
        },3);
        return redirect()->route('erp.osl-masters.index')->with('success','Unused OSL Master deleted with audit history.');
    }

    public function update(Request $request,int $id): RedirectResponse""")
r=once(src[routes],"    // AM233_OSL_MASTER_REGISTER: reusable OSL service register.",r"""    // AM_OSL_MASTER_SAFE_DELETE_V1: existing Admin-protected group.
    \Illuminate\Support\Facades\Route::delete('/osl-masters/{id}',[\App\Http\Controllers\Web\AdminOslQuickMasterController::class,'destroy'])->whereNumber('id')->name('erp.osl-masters.destroy');
    // AM233_OSL_MASTER_REGISTER: reusable OSL service register.""")
v=once(src[view],'<th>Update / Audit Reason</th>','<th>Update / Audit Reason</th><th>Delete</th>')
v=once(v,'      </form></td>\n    </tr>',r"""      </form></td>
      <td>
        {{-- AM_OSL_MASTER_SAFE_DELETE_V1: server checks all transaction/history references. --}}
        <form method="post" action="{{ route('erp.osl-masters.destroy',$row->id) }}" class="am233-delete-form" style="display:flex;align-items:center;gap:5px">
          @csrf @method('DELETE')
          <input type="hidden" name="confirm_delete" value="1">
          <input name="reason" minlength="4" maxlength="250" required placeholder="Delete reason" aria-label="Delete reason for {{ $row->osl_code }}" style="min-width:105px">
          <button type="submit" class="btn small" style="color:#b42318;border:1px solid #e5b4b0;background:#fff5f4" title="Delete only if unused">Delete</button>
        </form>
      </td>
    </tr>""")
v=once(v,'colspan="8">No matching OSL Master','colspan="9">No matching OSL Master')
v=once(v,'Duplicates are blocked by the existing OSL Master service. Existing invoice and job card lines are not altered by master changes.','Duplicates are blocked by the existing OSL Master service. Delete is permitted only for unused items. Any historical use blocks deletion; use Inactive instead.')
v=once(v,"const form=document.getElementById('am233-create'),feedback=document.getElementById('am233-feedback');",r"""document.querySelectorAll('.am233-delete-form').forEach(f=>f.addEventListener('submit',e=>{
  if(!window.confirm('Delete this OSL Master permanently? Only unused items can be deleted.'))e.preventDefault();
}));
const form=document.getElementById('am233-create'),feedback=document.getElementById('am233-feedback');""")
# Preserve category letter case on create/update/import, including default.
# No automatic rewrite of existing master data.
assert s.count("'OUTSIDE LABOUR'")>=3
s=s.replace("'category'=>'OUTSIDE LABOUR'","'category'=>'outside labour'")
s=s.replace("?: 'OUTSIDE LABOUR'","?: 'outside labour'").replace("?:'OUTSIDE LABOUR'","?:'outside labour'")
s=once(s,"'name'=>['required','string','min:3','max:180'],\n           // Quick-create compatible;","'name'=>['required','string','min:3','max:180'],\n           'category'=>['nullable','string','max:100'],\n           // Quick-create compatible;")
s=once(s,"'category'=>'outside labour',","'category'=>trim((string)($data['category']??''))?:'outside labour',")
v=once(v,'<label for="am233-create-sac"', '<label for="am233-create-category"><strong>Category</strong></label><input id="am233-create-category" name="category" maxlength="100" value="outside labour" placeholder="e.g. Painting" style="text-transform:none!important"><label for="am233-create-sac"')
v=once(v,"const sac_code=String(form.querySelector('[name=sac_code]').value||'').trim();","const sac_code=String(form.querySelector('[name=sac_code]').value||'').trim();\n  const category=String(form.querySelector('[name=category]').value||'').trim();")
v=once(v,"JSON.stringify({name,sac_code})","JSON.stringify({name,sac_code,category})")
# The global layout can force uppercase on inputs; scope override to both fields.
v=once(v,"document.querySelectorAll('.am233-delete-form')",'''document.querySelectorAll('.am233-wrap input[name="category"],.am233-wrap input[name="name"]').forEach(input=>{
  input.style.setProperty('text-transform','none','important');
  input.setAttribute('autocapitalize','off');
});
document.querySelectorAll('.am233-delete-form')''')
candidate={ctl:s,view:v,routes:r}
with tempfile.TemporaryDirectory() as d:
 for p,data in candidate.items():
  t=Path(d)/p.name;t.write_bytes(data.encode('utf8','surrogateescape'))
  if p==view:
   compiled=Path(d)/'compiled.php'
   script=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',script,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('OSL_SAFE_DELETE_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists()
backup.mkdir(parents=True)
for p in old:shutil.copy2(p,backup/p.name)
def write(p,data):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(data)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,data in candidate.items():write(p,data.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','route:clear'],cwd=root,check=True)
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 for p,data in candidate.items():assert p.read_bytes()==data.encode('utf8','surrogateescape')
except BaseException:
 for p,data in old.items():write(p,data)
 subprocess.run(['php','artisan','route:clear'],cwd=root)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 raise
print('OSL_SAFE_DELETE_PATCH_APPLIED_NO_DATA_WRITES')

#!/usr/bin/env python3
"""OSL Master bulk CSV preview/apply/export, preserve name case. Staging only."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
ctl=root/'app/Http/Controllers/Web/AdminOslQuickMasterController.php'
jc=root/'app/Http/Controllers/Web/AdminJobCardOslLineController.php'
view=root/'resources/views/osl-masters/index.blade.php'
routes=root/'routes/web.php'
old={p:p.read_bytes() for p in (ctl,jc,view,routes)}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
mark='AM_OSL_MASTER_BULK_CASE_V1'
if all(mark in src[p] for p in old):
 print('OSL_MASTER_BULK_ALREADY_INSTALLED');sys.exit(0)
assert not any(mark in v for v in src.values())
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]
 return s.replace(a,b,1)
s=src[ctl]
a="$name=mb_strtoupper(preg_replace('/\\s+/u',' ',trim((string)$data['name'])));"
assert s.count(a)==2
s=s.replace(a,"$name=preg_replace('/\\s+/u',' ',trim((string)$data['name']));")
s=once(s,"    public function store(Request $request): JsonResponse",r"""    // AM_OSL_MASTER_BULK_CASE_V1
    private const CSV_COLUMNS=['osl_code','osl_name','sac_code','category','default_cost','gst_percent','active'];

    public function exportCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeMaster($request);
        $template=$request->boolean('template');
        return response()->streamDownload(function()use($template){
            $out=fopen('php://output','w');
            fwrite($out,"\xEF\xBB\xBF");
            fputcsv($out,self::CSV_COLUMNS,',','"','');
            if(!$template){
                foreach(DB::table('workshop_osl_master')->orderBy('id')->cursor() as $r){
                    $fields=[];
                    foreach(self::CSV_COLUMNS as $key){
                        $value=(string)($r->$key??'');
                        // Prevent formula execution in spreadsheet software.
                        if(preg_match('/^[\s]*[=+\-@]/u',$value))$value="'".$value;
                        $fields[]=$value;
                    }
                    fputcsv($out,$fields,',','"','');
                }
            }
            fclose($out);
        },$template?'osl-master-template.csv':'osl-master-export.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'no-store']);
    }

    private function parseCsv(string $path): array
    {
        $fail=static function(string $message): never {
            throw \Illuminate\Validation\ValidationException::withMessages(['csv_file'=>$message]);
        };
        $fp=fopen($path,'rb');
        if(!$fp)$fail('Cannot open CSV file.');
        $rows=[];
        try{
            $header=fgetcsv($fp,0,',','"','');
            if(!$header)$fail('CSV header is missing.');
            $header[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$header[0]);
            $header=array_map(static fn($v)=>strtolower(trim((string)$v)),$header);
            if($header!==self::CSV_COLUMNS)$fail('Use the downloaded template with the original seven columns.');
            $line=1;
            while(($values=fgetcsv($fp,0,',','"',''))!==false){
                $line++;
                if(count($values)===1 && trim((string)$values[0])==='')continue;
                if(count($rows)>=1000)$fail('Maximum 1,000 records per upload.');
                if(count($values)!==count($header))$fail("Row {$line}: expected seven columns.");
                $r=array_combine($header,array_map(static function($v){
                    $v=trim((string)$v);
                    if(preg_match("/^'[\s]*[=+\\-@]/u",$v))$v=substr($v,1);
                    return $v;
                },$values));
                foreach($r as $value)if(!mb_check_encoding($value,'UTF-8'))$fail("Row {$line}: save CSV as UTF-8.");
                $r['osl_name']=preg_replace('/\s+/u',' ',$r['osl_name']);
                $r['category']=($r['category']?:'OUTSIDE LABOUR');
                $v=\Illuminate\Support\Facades\Validator::make($r,[
                    'osl_code'=>['nullable','string','max:100'],
                    'osl_name'=>['required','string','min:3','max:180'],
                    'sac_code'=>['nullable','regex:/^[0-9]{6}$/'],
                    'category'=>['required','string','max:100'],
                    'default_cost'=>['required','numeric','min:0','max:99999999.99'],
                    'gst_percent'=>['required','numeric','between:0,100'],
                    'active'=>['required','in:0,1'],
                ]);
                if($v->fails())$fail("Row {$line}: ".$v->errors()->first());
                $rows[]=['line'=>$line,'code'=>$r['osl_code'],'fields'=>[
                    'osl_name'=>$r['osl_name'],'sac_code'=>$r['sac_code']?:null,
                    'category'=>$r['category'],'default_cost'=>round((float)$r['default_cost'],2),
                    'gst_percent'=>round((float)$r['gst_percent'],2),'active'=>(int)$r['active']
                ]];
            }
        }finally{fclose($fp);}
        if(!$rows)$fail('No data rows found.');
        return $rows;
    }

    private function planBulk(array $rows, bool $lock): array
    {
        $q=DB::table('workshop_osl_master')->orderBy('id');
        if($lock)$q->lockForUpdate();
        $existing=$q->get();
        $codes=[];$names=[];$seenCodes=[];$seenNames=[];$plan=[];
        $norm=static fn($v)=>mb_strtolower(trim((string)$v));
        $fail=static function(int $line,string $message): never {
            throw \Illuminate\Validation\ValidationException::withMessages(['csv_file'=>"Row {$line}: ".$message]);
        };
        foreach($existing as $r){
            $codes[$norm($r->osl_code)][]=$r;
            $names[$norm($r->osl_name)][]=(int)$r->id;
        }
        foreach($rows as $entry){
            $line=$entry['line'];$key=$norm($entry['code']);$fields=$entry['fields'];
            $name=$norm($fields['osl_name']);$row=null;
            if(isset($seenNames[$name]))$fail($line,'Duplicate service name in uploaded file.');
            $seenNames[$name]=true;
            if($key!==''){
                if(isset($seenCodes[$key]))$fail($line,'Duplicate OSL Code in uploaded file.');
                $seenCodes[$key]=true;
                if(count($codes[$key]??[])!==1)$fail($line,'Unknown or ambiguous OSL Code. Leave blank only for a new service.');
                $row=$codes[$key][0];
            }
            foreach($names[$name]??[] as $owner){
                if(!$row || $owner!==(int)$row->id)$fail($line,'Service name already belongs to another master.');
            }
            $changed=!$row;
            if($row){
                foreach($fields as $k=>$v){
                    $same=in_array($k,['default_cost','gst_percent'],true)?abs((float)$row->$k-(float)$v)<0.00001:
                        (string)($row->$k??'')===(string)($v??'');
                    if(!$same)$changed=true;
                }
            }
            $plan[]=['line'=>$line,'row'=>$row,'fields'=>$fields,'action'=>$row?($changed?'UPDATE':'UNCHANGED'):'CREATE'];
        }
        return $plan;
    }

    private function bulkFingerprint(array $plan): string
    {
        return hash('sha256',json_encode(array_map(static fn($p)=>[
            'row'=>$p['row']?(array)$p['row']:null,'fields'=>$p['fields'],'action'=>$p['action']
        ],$plan),JSON_THROW_ON_ERROR));
    }

    public function bulkCsv(Request $request): RedirectResponse
    {
        $actor=$this->authorizeMaster($request);
        $data=$request->validate([
            'csv_file'=>['required','file','max:4096'],
            'mode'=>['required','in:preview,apply'],
            'reason'=>['required','string','min:4','max:250'],
            'confirm'=>['nullable','accepted'],
        ]);
        $file=$request->file('csv_file');
        if(strtolower($file->getClientOriginalExtension())!=='csv')
            throw \Illuminate\Validation\ValidationException::withMessages(['csv_file'=>'Upload an Excel-compatible UTF-8 CSV file.']);
        $rows=$this->parseCsv($file->getRealPath());
        $hash=hash_file('sha256',$file->getRealPath());
        if($data['mode']==='preview'){
            $plan=$this->planBulk($rows,false);
            $preview=array_map(static fn($p)=>['row'=>$p['line'],'action'=>$p['action'],
                'code'=>$p['row']->osl_code??'(auto)','name'=>$p['fields']['osl_name']],$plan);
            $request->session()->put('osl_bulk_preview_hash',$hash);
            $request->session()->put('osl_bulk_preview_fingerprint',$this->bulkFingerprint($plan));
            return redirect()->route('erp.osl-masters.index')->with('osl_bulk_preview',$preview);
        }
        if(empty($data['confirm']) || $request->session()->get('osl_bulk_preview_hash')!==$hash)
            throw \Illuminate\Validation\ValidationException::withMessages(['csv_file'=>'Preview the same file first, then select Apply and confirm.']);
        $counts=['CREATE'=>0,'UPDATE'=>0,'UNCHANGED'=>0];$audit=[];
        $fingerprint=$request->session()->get('osl_bulk_preview_fingerprint');
        DB::transaction(function()use($rows,$fingerprint,&$counts,&$audit){
            // Retry-safe accumulator; revalidate all rows under transaction lock.
            $counts=['CREATE'=>0,'UPDATE'=>0,'UNCHANGED'=>0];$audit=[];
            $plan=$this->planBulk($rows,true);
            if($this->bulkFingerprint($plan)!==$fingerprint)
                throw \Illuminate\Validation\ValidationException::withMessages(['csv_file'=>'Master records changed after preview. Preview the file again.']);
            foreach($plan as $p){
                $action=$p['action'];$counts[$action]++;
                if($action==='UNCHANGED')continue;
                $fields=$p['fields']+['updated_at'=>now()];
                if($action==='CREATE'){
                    $code='OSL-Q-'.strtoupper(substr(str_replace('-','',(string)Str::uuid()),0,14));
                    $id=DB::table('workshop_osl_master')->insertGetId($fields+['osl_code'=>$code,'created_at'=>now()]);
                    $before=null;
                }else{
                    $id=(int)$p['row']->id;$code=$p['row']->osl_code;$before=(array)$p['row'];
                    DB::table('workshop_osl_master')->where('id',$id)->update($fields);
                }
                $audit[]=['master_id'=>$id,'code'=>$code,'action'=>$action,'before'=>$before,'after'=>$p['fields']];
            }
        },3);
        Log::info('AM_OSL_MASTER_BULK_CASE_V1_APPLY',['actor_id'=>(int)$actor->id,'reason'=>$data['reason'],
            'file_sha256'=>$hash,'counts'=>$counts,'changes'=>$audit]);
        $request->session()->forget(['osl_bulk_preview_hash','osl_bulk_preview_fingerprint']);
        return redirect()->route('erp.osl-masters.index')->with('success',
            'Bulk OSL Master saved: '.$counts['CREATE'].' created, '.$counts['UPDATE'].' updated, '.$counts['UNCHANGED'].' unchanged.');
    }

    public function store(Request $request): JsonResponse""")
j=once(src[jc],"$name=mb_strtoupper(trim((string)$d['description']));","// AM_OSL_MASTER_BULK_CASE_V1: preserve typed service case.\n              $name=trim((string)$d['description']);")
r=once(src[routes],"    // AM233_OSL_MASTER_REGISTER: reusable OSL service register.",r"""    // AM_OSL_MASTER_BULK_CASE_V1: Admin authorization also enforced in controller.
    \Illuminate\Support\Facades\Route::get('/osl-masters/export-csv',[\App\Http\Controllers\Web\AdminOslQuickMasterController::class,'exportCsv'])->name('erp.osl-masters.export-csv');
    \Illuminate\Support\Facades\Route::post('/osl-masters/bulk-csv',[\App\Http\Controllers\Web\AdminOslQuickMasterController::class,'bulkCsv'])->name('erp.osl-masters.bulk-csv');
    // AM233_OSL_MASTER_REGISTER: reusable OSL service register.""")
v=once(src[view],'<div class="am233-wrap">',r"""{{-- AM_OSL_MASTER_BULK_CASE_V1 --}}
<style>
.am233-wrap input[name="name"],.am233-wrap input[name="category"]{text-transform:none!important}
.am233-bulk{display:flex;align-items:end;gap:9px;flex-wrap:wrap}
.am233-bulk label{display:flex;flex-direction:column;gap:4px;font-size:12px}
.am233-bulk input,.am233-bulk select{max-width:100%;padding:6px;border:1px solid #a9c6dd;border-radius:5px}
.am233-bulk-preview{max-height:260px;overflow:auto}
</style>
<div class="am233-wrap">""")
v=once(v,'  <div class="am233-card">\n    <form method="get"',r"""  <div class="am233-card">
    <div class="am233-header"><div><h2 style="font-size:17px;margin:0">Bulk Upload / Update OSL Master</h2><p>Excel-compatible UTF-8 CSV. Existing OSL Code updates the same master; blank code creates a new service. Up to 1,000 rows.</p></div>
      <div><a class="btn" href="{{ route('erp.osl-masters.export-csv',['template'=>1]) }}">Download Template</a>
      <a class="btn" href="{{ route('erp.osl-masters.export-csv') }}">Export All Items</a></div>
    </div>
    <form method="post" enctype="multipart/form-data" action="{{ route('erp.osl-masters.bulk-csv') }}" class="am233-bulk">
      @csrf
      <label>CSV File<input type="file" name="csv_file" accept=".csv,text/csv" required></label>
      <label>Action<select name="mode" id="am233-bulk-mode"><option value="preview">Preview / Validate</option><option value="apply">Apply Previewed File</option></select></label>
      <label>Audit Reason<input name="reason" required minlength="4" maxlength="250" placeholder="Bulk correction reason" value="{{ old('reason') }}"></label>
      <label style="flex-direction:row;align-items:center"><input type="checkbox" name="confirm" value="1">Confirm Apply</label>
      <button type="submit" class="btn primary">Process CSV</button>
    </form>
    <p class="am233-note">Preview first. Re-select the same file to Apply. Any invalid row rejects the entire file. Name case is preserved; duplicate names are matched without case sensitivity. Existing JC/invoice/purchase rows are unchanged. In Excel, keep SAC as text (six digits).</p>
    @if(session('osl_bulk_preview'))
      @php($preview=collect(session('osl_bulk_preview')))
      <p><strong>Preview:</strong> {{ $preview->where('action','CREATE')->count() }} create · {{ $preview->where('action','UPDATE')->count() }} update · {{ $preview->where('action','UNCHANGED')->count() }} unchanged. No records saved yet.</p>
      <div class="am233-bulk-preview"><table class="am233-table" style="min-width:450px"><thead><tr><th>CSV row</th><th>Action</th><th>OSL Code</th><th>Service Name</th></tr></thead><tbody>
      @foreach($preview as $item)<tr><td>{{ $item['row'] }}</td><td>{{ $item['action'] }}</td><td>{{ $item['code'] }}</td><td>{{ $item['name'] }}</td></tr>@endforeach
      </tbody></table></div>
    @endif
  </div>
  <div class="am233-card">
    <form method="get" """.rstrip()+" ")
candidate={ctl:s,jc:j,routes:r,view:v}
with tempfile.TemporaryDirectory() as d:
 for p,data in candidate.items():
  t=Path(d)/p.name;t.write_bytes(data.encode('utf8','surrogateescape'))
  if p==view:
   compiled=Path(d)/'compiled.php'
   script=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',script,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('OSL_MASTER_BULK_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/mark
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
print('OSL_MASTER_BULK_PATCH_APPLIED_NO_DATA_WRITES')

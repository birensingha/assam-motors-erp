#!/usr/bin/env python3
"""AM285 auto-generate editable valuation narratives, staging only."""
from pathlib import Path
import os,shutil,subprocess,sys,tempfile,hashlib

if len(sys.argv)!=3 or sys.argv[1] not in ("check","apply"):
    raise SystemExit("Usage: python3 apply_auto_narratives.py check|apply STAGING_ROOT")
mode=sys.argv[1];root=Path(sys.argv[2]).expanduser().resolve()
view=root/"resources/views/buyer-pdi/report.blade.php"
backup=root/"storage/app/am-backups/AM285_AUTO_NARRATIVES_V1"
marker="AM285_AUTO_NARRATIVES_V1"
start_marker=" {{-- AM285_AUTO_APPROVED_RANGE_V1 --}}"
end_marker=" </script>\n</div>\n@endsection"
new_block=r''' {{-- AM285_AUTO_APPROVED_RANGE_V1 --}}
 {{-- AM285_AUTO_NARRATIVES_V1: default editable buyer advisory text from report data. --}}
 <script>
 (() => {
   const form=document.querySelector('form[action*="/buyer-pdi/save"]');
   if(!form)return;
   const marketLow=form.querySelector('[name="market_low"]');
   const marketHigh=form.querySelector('[name="market_high"]');
   const repairs=form.querySelector('[name="repair_estimate"]');
   const approvedLow=form.querySelector('[name="approved_low"]');
   const approvedHigh=form.querySelector('[name="approved_high"]');
   const verdict=form.querySelector('[name="buyer_verdict"]');
   const fields={
     basis:form.querySelector('[name="valuation_basis"]'),
     summary:form.querySelector('[name="buyer_summary"]'),
     findings:form.querySelector('[name="critical_findings"]'),
     reason:form.querySelector('[name="valuation_reason"]')
   };
   if(!marketLow||!marketHigh||!repairs||!approvedLow||!approvedHigh)return;
   const inspectionRows=@json($rows);
   const vehicle=@json(trim(($card->vehicle_make??'').' '.($card->vehicle_model??'')));
   const year=@json((string)($card->vehicle_year??''));
   const money=(value)=>new Intl.NumberFormat('en-IN',{
     style:'currency',currency:'INR',maximumFractionDigits:0
   }).format(Number(value)||0);
   const amount=(value)=>{
     const n=Number(value);
     if(!Number.isFinite(n))return '';
     return Number.isInteger(n)?String(n):n.toFixed(2);
   };
   const date=new Date().toLocaleDateString('en-GB',{timeZone:'Asia/Kolkata'}).replaceAll('/','-');
   const prefixes={
     basis:'Compared with similar ',
     summary:'Vehicle may be considered ',
     findings:'Inspection findings requiring attention:',
     reason:'Comparable market range '
   };
   Object.entries(fields).forEach(([key,field])=>{
     if(!field)return;
     if(field.value.trim()===''||field.value.trim().startsWith(prefixes[key]))field.dataset.am285Auto='1';
     field.addEventListener('input',()=>{field.dataset.am285Auto='0'});
   });
   const write=(field,text)=>{
     if(field&&(field.value.trim()===''||field.dataset.am285Auto==='1')){
       field.value=text;field.dataset.am285Auto='1';
     }
   };
   const recalculate=()=>{
     if(marketLow.value!==''&&repairs.value!==''){
       approvedLow.value=amount(Math.max(0,Number(marketLow.value)-Number(repairs.value)));
     }
     if(marketHigh.value!==''&&repairs.value!==''){
       approvedHigh.value=amount(Math.max(0,Number(marketHigh.value)-Number(repairs.value)));
     }
   };
   const generate=()=>{
     recalculate();
     if(marketLow.value===''||marketHigh.value===''||repairs.value==='')return;
     const vehicleText=(vehicle||'same make/model')+(year?' ('+year+')':'');
     const range=money(approvedLow.value)+'–'+money(approvedHigh.value);
     const attention=(Array.isArray(inspectionRows)?inspectionRows:[])
       .filter(row=>['fair','poor'].includes(String(row.status||'').toLowerCase()))
       .map(row=>{
         const condition=String(row.status||'').toUpperCase();
         const remark=String(row.remarks||'').trim();
         return String(row.item||'Inspection item')+' ('+condition+')'+(remark?': '+remark:'');
       });
     const findings=attention.length
       ? 'Inspection findings requiring attention: '+attention.join('; ')+'.'
       : 'Inspection findings requiring attention: No Fair/Poor checklist findings are currently recorded.';
     write(fields.basis,'Compared with similar '+vehicleText+' vehicles available in Guwahati market on '+date+'. Observed comparable market range: '+money(marketLow.value)+'–'+money(marketHigh.value)+'.');
     write(fields.summary,'Vehicle may be considered after completing the recommended repairs, document verification and satisfactory road test. Recommended buying range: '+range+'.');
     write(fields.findings,findings+' Estimated repairs: '+money(repairs.value)+'. Accident/structural condition, flood history, odometer authenticity and documents must be separately verified wherever marked Not Tested/Not Verified.');
     write(fields.reason,'Comparable market range '+money(marketLow.value)+'–'+money(marketHigh.value)+' less estimated repairs of '+money(repairs.value)+'. Therefore, the calculated approved valuation range is '+range+'. Admin may override this range after final inspection and market review.');
   };
   [marketLow,marketHigh,repairs].forEach(input=>input.addEventListener('input',generate));
   if(verdict)verdict.addEventListener('change',generate);
   generate();
 })();
 </script>'''

def run(cmd,timeout=180):
    p=subprocess.run(cmd,cwd=root,capture_output=True,text=True,timeout=timeout)
    if p.returncode:raise RuntimeError("COMMAND_FAILED "+repr(cmd[:3])+"\n"+(p.stdout+p.stderr)[-1400:])
    return p.stdout
def atomic(path,content):
    fd,tmp=tempfile.mkstemp(prefix=".am285_narrative_",dir=path.parent)
    try:
        with os.fdopen(fd,"w",encoding="utf-8",errors="surrogateescape") as f:f.write(content)
        os.chmod(tmp,path.stat().st_mode&0o777);os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
def compile_blade(content):
    with tempfile.TemporaryDirectory(prefix="am285_narrative_compile_") as td:
        td=Path(td);src=td/"report.blade.php";out=td/"compiled.php";helper=td/"compile.php"
        src.write_text(content,encoding="utf-8",errors="surrogateescape")
        helper.write_text("""<?php
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
file_put_contents($argv[3],$app->make('blade.compiler')->compileString(file_get_contents($argv[2])));
""",encoding="utf-8")
        run(["php",str(helper),str(root),str(src),str(out)]);run(["php","-l",str(out)])

if root.name!="assam-erp-staging" or not (root/"artisan").is_file():
    raise SystemExit("AM285_NARRATIVE_STOP_NOT_STAGING")
if not view.is_file():raise SystemExit("AM285_NARRATIVE_STOP_VIEW_MISSING")
old=view.read_text("utf-8",errors="surrogateescape")
if marker in old:
    if old.count(marker)!=1:raise SystemExit("AM285_NARRATIVE_STOP_DUPLICATE")
    compile_blade(old);print("AM285_AUTO_NARRATIVES_ALREADY_INSTALLED");sys.exit(0)
start=old.find(start_marker);end=old.find(end_marker,start)
if start<0 or end<0:raise SystemExit("AM285_NARRATIVE_STOP_SCRIPT_ANCHOR_CHANGED")
new=old[:start]+new_block+old[end+len(" </script>"):]
if new.count(marker)!=1 or new.count("AM285_AUTO_APPROVED_RANGE_V1")!=1:
    raise SystemExit("AM285_NARRATIVE_STOP_INTEGRITY")
compile_blade(new);print("AM285_AUTO_NARRATIVES_PREFLIGHT_PASS")
if mode=="check":sys.exit(0)
if backup.exists():raise SystemExit("AM285_NARRATIVE_STOP_BACKUP_COLLISION")
backup.mkdir(parents=True,mode=0o700);dst=backup/"report.before.blade.php";shutil.copy2(view,dst);os.chmod(dst,0o600)
(backup/"before.sha256").write_text(hashlib.sha256(old.encode()).hexdigest()+"\n",encoding="ascii")
try:
    atomic(view,new);run(["php","artisan","view:clear"]);run(["php","artisan","view:cache"])
    if view.read_text("utf-8",errors="surrogateescape").count(marker)!=1:raise RuntimeError("POSTWRITE_VERIFY")
except BaseException:
    atomic(view,old);subprocess.run(["php","artisan","view:clear"],cwd=root,capture_output=True);subprocess.run(["php","artisan","view:cache"],cwd=root,capture_output=True)
    print("AM285_NARRATIVE_VIEW_RESTORED_AFTER_FAILURE");raise
print("AM285_AUTO_NARRATIVES_STAGING_APPLIED")
print("AM285_DYNAMIC_VALUES=VEHICLE_YEAR_CITY_DATE_MARKET_REPAIRS_RANGE_FINDINGS")
print("AM285_MANUAL_EDIT_PRESERVED=YES")
print("AM285_DB_WRITES=NONE")

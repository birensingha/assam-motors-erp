#!/usr/bin/env python3
"""AM285 auto-fill approved valuation range, staging only.

Usage: python3 apply_auto_range.py check|apply STAGING_ROOT
No historical report rows are modified by deployment.
"""
from pathlib import Path
import os, shutil, subprocess, sys, tempfile, hashlib

if len(sys.argv)!=3 or sys.argv[1] not in ("check","apply"):
    raise SystemExit("Usage: python3 apply_auto_range.py check|apply STAGING_ROOT")
mode=sys.argv[1]; root=Path(sys.argv[2]).expanduser().resolve()
controller=root/"app/Http/Controllers/Web/AdminBuyerPdiReportController.php"
view=root/"resources/views/buyer-pdi/report.blade.php"
backup=root/"storage/app/am-backups/AM285_AUTO_APPROVED_RANGE_V1"
marker="AM285_AUTO_APPROVED_RANGE_V1"

calc_old="""            $marketLow=isset($input['market_low']) ? (float)$input['market_low'] : null;
            $marketHigh=isset($input['market_high']) ? (float)$input['market_high'] : null;
            $repair=isset($input['repair_estimate']) ? (float)$input['repair_estimate'] : null;
            $fields=["""
calc_new="""            $marketLow=isset($input['market_low']) ? (float)$input['market_low'] : null;
            $marketHigh=isset($input['market_high']) ? (float)$input['market_high'] : null;
            $repair=isset($input['repair_estimate']) ? (float)$input['repair_estimate'] : null;
            // AM285_AUTO_APPROVED_RANGE_V1: default final range to comparable
            // market range less estimated repairs; Admin may still override it.
            $indicativeLow=is_null($marketLow)||is_null($repair) ? null : max(0,$marketLow-$repair);
            $indicativeHigh=is_null($marketHigh)||is_null($repair) ? null : max(0,$marketHigh-$repair);
            $approvedLow=isset($input['approved_low']) ? (float)$input['approved_low'] : $indicativeLow;
            $approvedHigh=isset($input['approved_high']) ? (float)$input['approved_high'] : $indicativeHigh;
            $fields=["""
fields_old="""                'indicative_low'=>is_null($marketLow)||is_null($repair) ? null : max(0,$marketLow-$repair),
                'indicative_high'=>is_null($marketHigh)||is_null($repair) ? null : max(0,$marketHigh-$repair),
                'approved_low'=>$input['approved_low']??null,
                'approved_high'=>$input['approved_high']??null,"""
fields_new="""                'indicative_low'=>$indicativeLow,
                'indicative_high'=>$indicativeHigh,
                'approved_low'=>$approvedLow,
                'approved_high'=>$approvedHigh,"""
tip_old="""   @endforeach
   <label class="am285-field">Inspecting Expert"""
tip_new="""   @endforeach
   <p class="am285-tip am285-field wide" style="margin:0">Approved Min/Max automatically fills as Comparable Market Low/High minus Estimated Repairs. Admin may edit the final range.</p>
   <label class="am285-field">Inspecting Expert"""
end_old=""" @endif
</div>
@endsection"""
end_new=""" @endif
 {{-- AM285_AUTO_APPROVED_RANGE_V1 --}}
 <script>
 (() => {
   const form=document.querySelector('form[action*="/buyer-pdi/save"]');
   if(!form)return;
   const marketLow=form.querySelector('[name="market_low"]');
   const marketHigh=form.querySelector('[name="market_high"]');
   const repairs=form.querySelector('[name="repair_estimate"]');
   const approvedLow=form.querySelector('[name="approved_low"]');
   const approvedHigh=form.querySelector('[name="approved_high"]');
   if(!marketLow||!marketHigh||!repairs||!approvedLow||!approvedHigh)return;
   const amount=(value)=>{
     const n=Number(value);
     if(!Number.isFinite(n))return '';
     return Number.isInteger(n)?String(n):n.toFixed(2);
   };
   const recalculate=(overwrite)=>{
     if(marketLow.value!==''&&repairs.value!==''&&(overwrite||approvedLow.value==='')){
       approvedLow.value=amount(Math.max(0,Number(marketLow.value)-Number(repairs.value)));
     }
     if(marketHigh.value!==''&&repairs.value!==''&&(overwrite||approvedHigh.value==='')){
       approvedHigh.value=amount(Math.max(0,Number(marketHigh.value)-Number(repairs.value)));
     }
   };
   [marketLow,marketHigh,repairs].forEach(input=>input.addEventListener('input',()=>recalculate(true)));
   recalculate(false);
 })();
 </script>
</div>
@endsection"""

def run(cmd,timeout=180):
    p=subprocess.run(cmd,cwd=root,capture_output=True,text=True,timeout=timeout)
    if p.returncode: raise RuntimeError("COMMAND_FAILED "+repr(cmd[:3])+"\n"+(p.stdout+p.stderr)[-1400:])
    return p.stdout
def atomic(path,content):
    fd,tmp=tempfile.mkstemp(prefix=".am285_auto_range_",dir=path.parent)
    try:
        with os.fdopen(fd,"w",encoding="utf-8",errors="surrogateescape") as f:f.write(content)
        os.chmod(tmp,path.stat().st_mode&0o777);os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
def compile_blade(content):
    with tempfile.TemporaryDirectory(prefix="am285_auto_compile_") as td:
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
    raise SystemExit("AM285_AUTO_STOP_NOT_STAGING")
if not controller.is_file() or not view.is_file():
    raise SystemExit("AM285_AUTO_STOP_TARGET_MISSING")
oldc=controller.read_text("utf-8",errors="surrogateescape")
oldv=view.read_text("utf-8",errors="surrogateescape")
if marker in oldc or marker in oldv:
    if oldc.count(marker)!=1 or oldv.count(marker)!=1:
        raise SystemExit("AM285_AUTO_STOP_PARTIAL_INSTALL")
    run(["php","-l",str(controller)]);compile_blade(oldv)
    print("AM285_AUTO_APPROVED_RANGE_ALREADY_INSTALLED");sys.exit(0)
newc=oldc
for a,b in [(calc_old,calc_new),(fields_old,fields_new)]:
    if newc.count(a)!=1:raise SystemExit("AM285_AUTO_STOP_CONTROLLER_ANCHOR")
    newc=newc.replace(a,b,1)
newv=oldv
for name,a,b in [("TIP",tip_old,tip_new),("SCRIPT",end_old,end_new)]:
    if newv.count(a)!=1:raise SystemExit("AM285_AUTO_STOP_VIEW_"+name+"_ANCHOR count="+str(newv.count(a)))
    newv=newv.replace(a,b,1)
if newc.count(marker)!=1 or newv.count(marker)!=1:raise SystemExit("AM285_AUTO_STOP_INTEGRITY")
with tempfile.TemporaryDirectory(prefix="am285_auto_php_") as td:
    f=Path(td)/"Controller.php";f.write_text(newc,encoding="utf-8",errors="surrogateescape");run(["php","-l",str(f)])
compile_blade(newv)
print("AM285_AUTO_APPROVED_RANGE_PREFLIGHT_PASS")
if mode=="check":sys.exit(0)
if backup.exists():raise SystemExit("AM285_AUTO_STOP_BACKUP_COLLISION")
backup.mkdir(parents=True,mode=0o700)
for src,name in [(controller,"controller.before.php"),(view,"report.before.blade.php")]:
    dst=backup/name;shutil.copy2(src,dst);os.chmod(dst,0o600)
(backup/"before.sha256").write_text(hashlib.sha256(oldc.encode()).hexdigest()+" controller\n"+hashlib.sha256(oldv.encode()).hexdigest()+" view\n",encoding="ascii")
try:
    atomic(controller,newc);atomic(view,newv)
    run(["php","artisan","view:clear"]);run(["php","artisan","view:cache"])
    if controller.read_text("utf-8",errors="surrogateescape").count(marker)!=1:raise RuntimeError("CONTROLLER_VERIFY")
    if view.read_text("utf-8",errors="surrogateescape").count(marker)!=1:raise RuntimeError("VIEW_VERIFY")
except BaseException:
    atomic(controller,oldc);atomic(view,oldv)
    subprocess.run(["php","artisan","view:clear"],cwd=root,capture_output=True)
    subprocess.run(["php","artisan","view:cache"],cwd=root,capture_output=True)
    print("AM285_AUTO_RANGE_RESTORED_AFTER_FAILURE");raise
print("AM285_AUTO_APPROVED_RANGE_STAGING_APPLIED")
print("AM285_FORMULA=MARKET_RANGE_MINUS_REPAIRS")
print("AM285_ADMIN_OVERRIDE=YES")
print("AM285_EXISTING_REPORT_ROWS_CHANGED=NO")

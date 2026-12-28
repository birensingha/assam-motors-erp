#!/usr/bin/env python3
"""AM285 vehicle health vector + presentation-only generated narratives."""
from pathlib import Path
import os,shutil,subprocess,sys,tempfile,hashlib

if len(sys.argv)!=3 or sys.argv[1] not in ("check","apply"):
    raise SystemExit("Usage: python3 apply_vehicle_visual_storage.py check|apply STAGING_ROOT")
mode=sys.argv[1];root=Path(sys.argv[2]).expanduser().resolve()
view=root/"resources/views/buyer-pdi/report.blade.php"
backup=root/"storage/app/am-backups/AM285_VEHICLE_VISUAL_STORAGE_V1"
visual_marker="AM285_VEHICLE_HEALTH_VISUAL_V1";storage_marker="AM285_DYNAMIC_NARRATIVES_NO_DB_V1"
css_anchor="@media(max-width:680px){"
css=r'''/* AM285_VEHICLE_HEALTH_VISUAL_V1 */
.am285-vehicle-health{--health:#657b8d;--health-soft:#edf2f6;display:grid;grid-template-columns:minmax(0,1fr) 190px;gap:18px;align-items:center;background:linear-gradient(135deg,#f8fbfd,var(--health-soft));border:1px solid #d6e3ec;border-left:6px solid var(--health);border-radius:11px;padding:15px 18px;margin:8px 0 12px}
.am285-vehicle-health.good{--health:#11845e;--health-soft:#e8f7f1}.am285-vehicle-health.fair{--health:#b87908;--health-soft:#fff5dd}.am285-vehicle-health.poor{--health:#c83a3a;--health-soft:#fff0f0}
.am285-car-visual{min-width:0;color:var(--health)}.am285-car-visual svg{display:block;width:100%;height:auto;max-height:165px}.am285-car-label{font-size:11px;color:#536d80;font-weight:750;text-align:center;margin-top:3px}
.am285-health-summary{text-align:center}.am285-health-ring{width:112px;height:112px;margin:auto;border-radius:50%;display:grid;place-items:center;background:conic-gradient(var(--health) calc(var(--score)*1%),#dce6ed 0);position:relative}
.am285-health-ring:before{content:"";position:absolute;inset:10px;border-radius:50%;background:#fff}.am285-health-ring strong{position:relative;z-index:1;font-size:27px;color:var(--health);line-height:1}
.am285-health-caption{font-size:10px;font-weight:850;color:#526c80;text-transform:uppercase;letter-spacing:.06em;margin-top:7px}.am285-health-legend{display:flex;justify-content:center;gap:9px;flex-wrap:wrap;margin-top:9px;font-size:9px;font-weight:800;color:#536a7d}
.am285-health-legend span{display:inline-flex;align-items:center;gap:4px}.am285-health-legend i{width:8px;height:8px;border-radius:50%;display:inline-block}.am285-health-legend .g{background:#11845e}.am285-health-legend .a{background:#b87908}.am285-health-legend .r{background:#c83a3a}
.am285-score.good{color:#11845e}.am285-score.fair{color:#b87908}.am285-score.poor{color:#c83a3a}.am285-bar.good>i{background:#11845e}.am285-bar.fair>i{background:#b87908}.am285-bar.poor>i{background:#c83a3a}
@media(max-width:680px){.am285-vehicle-health{grid-template-columns:1fr}.am285-health-summary{display:grid;place-items:center}.am285-health-ring{width:102px;height:102px}}
@media(max-width:680px){'''
heading='''  <div class="am285-section">Condition at a Glance</div>
  <div class="am285-grid">'''
visual=r'''  <div class="am285-section">Condition at a Glance</div>
  @php
   $am285Score=$stats['score'];
   $am285Tone=$am285Score===null?'neutral':($am285Score>=80?'good':($am285Score>=60?'fair':'poor'));
  @endphp
  {{-- AM285_VEHICLE_HEALTH_VISUAL_V1: print-safe vector; not a vehicle photograph. --}}
  <div class="am285-vehicle-health {{ $am285Tone }}">
   <div class="am285-car-visual">
    <svg viewBox="0 0 720 250" role="img" aria-label="Vehicle condition vector">
     <path d="M79 164c13-35 37-53 78-60l94-16 75-62c15-12 32-17 51-17h103c24 0 44 8 61 25l55 55 57 14c29 7 47 29 47 58v18H79z" fill="currentColor" opacity=".18"/>
     <path d="M82 164c12-34 38-52 78-59l91-15 76-63c14-12 31-17 50-17h103c25 0 43 8 61 25l55 55 55 13c30 7 48 28 48 58v18H81" fill="none" stroke="currentColor" stroke-width="9" stroke-linejoin="round"/>
     <path d="M271 87l69-55c10-8 23-12 37-12h43v67zM441 20h36c19 0 32 6 45 19l46 48H441z" fill="#fff" stroke="currentColor" stroke-width="6" opacity=".92"/>
     <path d="M422 21v67M255 90h335M116 151h65M605 133h47" fill="none" stroke="currentColor" stroke-width="6" stroke-linecap="round"/>
     <circle cx="205" cy="177" r="43" fill="#203446" stroke="#fff" stroke-width="8"/><circle cx="205" cy="177" r="17" fill="#b9c9d5"/>
     <circle cx="570" cy="177" r="43" fill="#203446" stroke="#fff" stroke-width="8"/><circle cx="570" cy="177" r="17" fill="#b9c9d5"/>
     <path d="M53 222h620" stroke="#b7c8d5" stroke-width="5" stroke-linecap="round"/>
    </svg>
    <div class="am285-car-label">{{ trim(($card->vehicle_make??'').' '.($card->vehicle_model??'')) ?: 'Inspected Vehicle' }} · {{ $card->vehicle_reg_no ?: 'Registration not recorded' }}</div>
   </div>
   <div class="am285-health-summary">
    <div class="am285-health-ring" style="--score:{{ $am285Score??0 }}"><strong>{{ $am285Score===null?'—':$am285Score.'%' }}</strong></div>
    <div class="am285-health-caption">Observed Vehicle Health</div>
    <div class="am285-health-legend"><span><i class="g"></i>80–100 Green</span><span><i class="a"></i>60–79 Amber</span><span><i class="r"></i>Below 60 Red</span></div>
   </div>
  </div>
  <div class="am285-grid">'''
valuation_anchor='''  <div class="am285-section">Valuation & Buyer Advisory</div>'''
fallback=r'''  @php
   // AM285_DYNAMIC_NARRATIVES_NO_DB_V1: generated defaults remain presentation-only.
   $am285Money=fn($value)=>'₹'.number_format((float)$value,0);
   $am285Vehicle=trim(($card->vehicle_make??'').' '.($card->vehicle_model??''));
   $am285Vehicle.=!empty($card->vehicle_year)?' ('.$card->vehicle_year.')':'';
   $am285MarketLow=$report->market_low??null;$am285MarketHigh=$report->market_high??null;
   $am285Repair=$report->repair_estimate??null;
   $am285ApprovedLow=$report->approved_low??$report->indicative_low??null;
   $am285ApprovedHigh=$report->approved_high??$report->indicative_high??null;
   $am285Date=$report&&$report->updated_at?date('d-m-Y',strtotime($report->updated_at)):date('d-m-Y');
   $am285Attention=collect($rows)->filter(fn($row)=>in_array(strtolower((string)($row['status']??'')),['fair','poor'],true))->map(function($row){
     $text=(string)($row['item']??'Inspection item').' ('.strtoupper((string)($row['status']??'')).')';
     return trim((string)($row['remarks']??''))!==''?$text.': '.trim((string)$row['remarks']):$text;
   })->values()->all();
   $am285AutoBasis=$am285MarketLow!==null&&$am285MarketHigh!==null?'Compared with similar '.($am285Vehicle?:'same make/model').' vehicles available in Guwahati market on '.$am285Date.'. Observed comparable market range: '.$am285Money($am285MarketLow).'–'.$am285Money($am285MarketHigh).'.':'Market comparison pending.';
   $am285Range=$am285ApprovedLow!==null&&$am285ApprovedHigh!==null?$am285Money($am285ApprovedLow).'–'.$am285Money($am285ApprovedHigh):'pending final valuation';
   $am285AutoSummary='Vehicle may be considered after completing the recommended repairs, document verification and satisfactory road test. Recommended buying range: '.$am285Range.'.';
   $am285AutoFindings='Inspection findings requiring attention: '.($am285Attention?implode('; ',$am285Attention):'No Fair/Poor checklist findings are currently recorded').'.'.($am285Repair!==null?' Estimated repairs: '.$am285Money($am285Repair).'.':'').' Accident/structural condition, flood history, odometer authenticity and documents must be separately verified wherever marked Not Tested/Not Verified.';
   $am285AutoReason=$am285MarketLow!==null&&$am285MarketHigh!==null&&$am285Repair!==null?'Comparable market range '.$am285Money($am285MarketLow).'–'.$am285Money($am285MarketHigh).' less estimated repairs of '.$am285Money($am285Repair).'. Therefore, the calculated approved valuation range is '.$am285Range.'. Admin may override this range after final inspection and market review.':'Valuation calculation pending.';
  @endphp
  <div class="am285-section">Valuation & Buyer Advisory</div>'''
display_old='''  <p class="am285-tip"><strong>Market Basis:</strong> {{ $report->valuation_basis??'Not yet entered' }}.
   <strong>Expected Repair Cost:</strong>
   {{ $report && $report->repair_estimate!==null?'₹'.number_format((float)$report->repair_estimate,0):'Not provided' }}.
   <strong>Valuation review:</strong> {{ $report->valuation_reason??'Pending' }}.</p>
  <p style="line-height:1.55"><strong>Independent Buyer Summary:</strong> {{ $report->buyer_summary??'Not yet assessed.' }}</p>
  <p style="line-height:1.55"><strong>Critical Findings / Purchase Risks:</strong> {{ $report->critical_findings??'Not yet assessed.' }}</p>'''
display_new='''  <p class="am285-tip"><strong>Market Basis:</strong> {{ $report->valuation_basis??$am285AutoBasis }}.
   <strong>Expected Repair Cost:</strong>
   {{ $report && $report->repair_estimate!==null?'₹'.number_format((float)$report->repair_estimate,0):'Not provided' }}.
   <strong>Valuation review:</strong> {{ $report->valuation_reason??$am285AutoReason }}.</p>
  <p style="line-height:1.55"><strong>Independent Buyer Summary:</strong> {{ $report->buyer_summary??$am285AutoSummary }}</p>
  <p style="line-height:1.55"><strong>Critical Findings / Purchase Risks:</strong> {{ $report->critical_findings??$am285AutoFindings }}</p>'''
submit_old='''   [marketLow,marketHigh,repairs].forEach(input=>input.addEventListener('input',generate));
   if(verdict)verdict.addEventListener('change',generate);
   generate();'''
submit_new='''   [marketLow,marketHigh,repairs].forEach(input=>input.addEventListener('input',generate));
   if(verdict)verdict.addEventListener('change',generate);
   // Auto-generated prose is presentation-only; only manual overrides submit.
   form.addEventListener('submit',()=>{
     Object.values(fields).forEach(field=>{
       if(field&&field.dataset.am285Auto==='1')field.value='';
     });
   });
   generate();'''

def run(cmd,timeout=180):
    p=subprocess.run(cmd,cwd=root,capture_output=True,text=True,timeout=timeout)
    if p.returncode:raise RuntimeError("COMMAND_FAILED "+repr(cmd[:3])+"\n"+(p.stdout+p.stderr)[-1400:])
    return p.stdout
def atomic(path,content):
    fd,tmp=tempfile.mkstemp(prefix=".am285_visual_storage_",dir=path.parent)
    try:
        with os.fdopen(fd,"w",encoding="utf-8",errors="surrogateescape") as f:f.write(content)
        os.chmod(tmp,path.stat().st_mode&0o777);os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
def compile_blade(content):
    with tempfile.TemporaryDirectory(prefix="am285_visual_compile_") as td:
        td=Path(td);src=td/"report.blade.php";out=td/"compiled.php";helper=td/"compile.php"
        src.write_text(content,encoding="utf-8",errors="surrogateescape")
        helper.write_text("""<?php
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
file_put_contents($argv[3],$app->make('blade.compiler')->compileString(file_get_contents($argv[2])));
""",encoding="utf-8")
        run(["php",str(helper),str(root),str(src),str(out)]);run(["php","-l",str(out)])

if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("AM285_VISUAL_STOP_NOT_STAGING")
if not view.is_file():raise SystemExit("AM285_VISUAL_STOP_VIEW_MISSING")
old=view.read_text("utf-8",errors="surrogateescape")
has_visual=visual_marker in old;has_storage=storage_marker in old
if has_visual or has_storage:
    if not(has_visual and has_storage) or old.count(visual_marker)!=2 or old.count(storage_marker)!=1:raise SystemExit("AM285_VISUAL_STOP_PARTIAL_INSTALL")
    compile_blade(old);print("AM285_VEHICLE_VISUAL_STORAGE_ALREADY_INSTALLED");sys.exit(0)
new=old
for name,a,b in [("CSS",css_anchor,css),("HEADING",heading,visual),("VALUATION",valuation_anchor,fallback),("DISPLAY",display_old,display_new),("SUBMIT",submit_old,submit_new)]:
    if new.count(a)!=1:raise SystemExit("AM285_VISUAL_STOP_"+name+"_ANCHOR count="+str(new.count(a)))
    new=new.replace(a,b,1)
oldscore='''<div class="am285-score">{{ $stats['score'] }}<span style="font-size:17px">%</span></div>'''
newscore='''<div class="am285-score {{ $am285Tone }}">{{ $stats['score'] }}<span style="font-size:17px">%</span></div>'''
oldbar='''<div class="am285-bar"><i style="width:{{ $stats['score'] }}%"></i></div>'''
newbar='''<div class="am285-bar {{ $am285Tone }}"><i style="width:{{ $stats['score'] }}%"></i></div>'''
if new.count(oldscore)==1:new=new.replace(oldscore,newscore,1)
if new.count(oldbar)==1:new=new.replace(oldbar,newbar,1)
if new.count(visual_marker)!=2 or new.count(storage_marker)!=1:raise SystemExit("AM285_VISUAL_STOP_INTEGRITY")
compile_blade(new);print("AM285_VEHICLE_VISUAL_STORAGE_PREFLIGHT_PASS")
if mode=="check":sys.exit(0)
if backup.exists():raise SystemExit("AM285_VISUAL_STOP_BACKUP_COLLISION")
backup.mkdir(parents=True,mode=0o700);dst=backup/"report.before.blade.php";shutil.copy2(view,dst);os.chmod(dst,0o600);(backup/"before.sha256").write_text(hashlib.sha256(old.encode()).hexdigest()+"\n",encoding="ascii")
try:
    atomic(view,new);run(["php","artisan","view:clear"]);run(["php","artisan","view:cache"])
    applied=view.read_text("utf-8",errors="surrogateescape")
    if applied.count(visual_marker)!=2 or applied.count(storage_marker)!=1:raise RuntimeError("POSTWRITE_VERIFY")
except BaseException:
    atomic(view,old);subprocess.run(["php","artisan","view:clear"],cwd=root,capture_output=True);subprocess.run(["php","artisan","view:cache"],cwd=root,capture_output=True);print("AM285_VISUAL_STORAGE_RESTORED_AFTER_FAILURE");raise
print("AM285_VEHICLE_HEALTH_VISUAL_STAGING_APPLIED")
print("AM285_HEALTH_COLOURS=GREEN_AMBER_RED")
print("AM285_AUTO_NARRATIVES_SAVED_TO_DB=NO")
print("AM285_MANUAL_OVERRIDES_SAVED=YES")

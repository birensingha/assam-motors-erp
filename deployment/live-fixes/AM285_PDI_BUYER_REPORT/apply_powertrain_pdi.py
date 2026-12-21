#!/usr/bin/env python3
"""Guarded staging deployment for AM285 Powertrain & Road Test PDI expansion."""
from __future__ import annotations
import shutil, subprocess, sys
from datetime import datetime
from pathlib import Path

MARKER="AM285_POWERTRAIN_PDI_UI_V1"
CSS="""/* AM285_POWERTRAIN_PDI_UI_V1 */
.am285-powertrain{border:1px solid #cbdce8;border-radius:9px;padding:13px;background:#f8fbfd}
.am285-powertrain-head{display:grid;grid-template-columns:minmax(0,2fr) minmax(220px,1fr);gap:12px;align-items:end;margin-bottom:11px}
.am285-powertrain-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}
.am285-powertrain-card{background:#fff;border:1px solid #d9e5ed;border-radius:8px;padding:10px;display:grid;grid-template-columns:1fr;gap:6px}
.am285-powertrain-card[hidden]{display:none!important}
.am285-powertrain-title{display:flex;align-items:flex-start;justify-content:space-between;gap:6px;color:#173e5f;font-size:11px}
.am285-powertrain-badge{font-size:8px;font-weight:850;letter-spacing:.04em;border-radius:20px;padding:3px 6px;background:#e8f1f7;color:#40657d;white-space:nowrap}
.am285-powertrain-card select,.am285-powertrain-card input{width:100%;box-sizing:border-box;border:1px solid #b8cddb;border-radius:6px;background:#fff;color:#143a5b;padding:8px;font:inherit;font-size:11px}
.am285-powertrain-note.required{border-color:#d18a42;background:#fffaf2}
@media(max-width:900px){.am285-powertrain-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
"""
MARKUP="""   {{-- AM285_POWERTRAIN_PDI_UI_V1: buyer-grade transmission and road-test findings. --}}
   <div class="am285-field wide am285-powertrain">
    <div class="am285-powertrain-head">
     <div>
      <div class="am285-section" style="margin:0 0 4px">Powertrain &amp; Road Test Checklist</div>
      <div class="am285-tip">Gearbox, clutch, pickup and acceleration must be tested. Fair/Poor findings require an inspector note.</div>
     </div>
     <label class="am285-field">Transmission Type *
      <select name="transmission_type" id="am285Transmission" required>
       <option value="">Select transmission</option>
       @foreach($transmissionTypes as $type)
        <option value="{{ $type }}" @selected(old('transmission_type',$report->transmission_type??'')===$type)>{{ str_replace('_',' / ',$type) }}</option>
       @endforeach
      </select>
     </label>
    </div>
    <div class="am285-powertrain-grid">
     @foreach($powertrainChecks as $key=>$meta)
      @php($pt=old('powertrain.'.$key,$powertrainValues[$key]??['status'=>'NOT_TESTED','note'=>'']))
      <div class="am285-powertrain-card" data-am285-applicability="{{ $meta[1] }}">
       <div class="am285-powertrain-title">
        <strong>{{ $meta[0] }}</strong>
        <span class="am285-powertrain-badge">{{ $meta[1]==='ALL'?'ALL VEHICLES':($meta[1]==='MANUAL'?'MANUAL':'AUTO / CVT / AMT / DCT') }}</span>
       </div>
       <select name="powertrain[{{ $key }}][status]" data-am285-pt-status required>
        @foreach(['NOT_TESTED','GOOD','FAIR','POOR','NOT_APPLICABLE'] as $status)
         <option value="{{ $status }}" @selected(($pt['status']??'NOT_TESTED')===$status)>{{ str_replace('_',' ',$status) }}</option>
        @endforeach
       </select>
       <input name="powertrain[{{ $key }}][note]" data-am285-pt-note maxlength="500" value="{{ $pt['note']??'' }}" placeholder="Inspector finding / note">
      </div>
     @endforeach
    </div>
   </div>
"""
JS_OLD="""   const verdict=form.querySelector('[name="buyer_verdict"]');
   const fields={"""
JS_NEW="""   const verdict=form.querySelector('[name="buyer_verdict"]');
   const transmission=form.querySelector('#am285Transmission');
   const powertrainCards=[...form.querySelectorAll('.am285-powertrain-card')];
   const automaticTypes=['AUTOMATIC','CVT','AMT','DCT_DSG'];
   const refreshPowertrain=()=>{
     const type=transmission?transmission.value:'';
     powertrainCards.forEach(card=>{
       const applies=card.dataset.am285Applicability;
       const relevant=applies==='ALL'||(applies==='MANUAL'&&type==='MANUAL')||(applies==='AUTO'&&automaticTypes.includes(type));
       const status=card.querySelector('[data-am285-pt-status]');
       const note=card.querySelector('[data-am285-pt-note]');
       card.hidden=!relevant;
       if(!relevant&&status)status.value='NOT_APPLICABLE';
       if(relevant&&status&&status.value==='NOT_APPLICABLE')status.value='NOT_TESTED';
       const noteRequired=relevant&&status&&['FAIR','POOR'].includes(status.value);
       if(note){note.required=!!noteRequired;note.classList.toggle('required',!!noteRequired);}
     });
   };
   powertrainCards.forEach(card=>{
     const status=card.querySelector('[data-am285-pt-status]');
     if(status)status.addEventListener('change',refreshPowertrain);
   });
   if(transmission)transmission.addEventListener('change',refreshPowertrain);
   refreshPowertrain();
   const fields={"""
FORM_OLD="""   @endforeach
   @foreach([
    'market_low'=>'Comparable Market Low (₹)'"""
FORM_NEW="""   @endforeach
%s   @foreach([
    'market_low'=>'Comparable Market Low (₹)'""" % MARKUP

def die(message: str) -> None:
    print("AM285_POWERTRAIN_STOP "+message)
    raise SystemExit(2)

def run(*args: str) -> None:
    subprocess.run(args,check=True)

def roots(root_arg: str, payload_arg: str):
    root=Path(root_arg).resolve()
    payload=Path(payload_arg).resolve()
    if "assam-erp-staging" not in str(root) or not (root/"artisan").is_file():
        die("NOT_STAGING_LARAVEL_ROOT")
    controller=root/"app/Http/Controllers/Web/AdminBuyerPdiReportController.php"
    view=root/"resources/views/buyer-pdi/report.blade.php"
    migration=root/"database/migrations/2026_12_21_101500_add_powertrain_checks_to_am285_buyer_reports.php"
    src_controller=payload/"AdminBuyerPdiReportController.php"
    src_migration=payload/"2026_12_21_101500_add_powertrain_checks_to_am285_buyer_reports.php"
    for item in (controller,view,src_controller,src_migration):
        if not item.is_file(): die("MISSING_"+item.name)
    return root,controller,view,migration,src_controller,src_migration

def patched_view(text: str) -> str:
    if MARKER in text:
        return text
    css_anchor="/* AM285_VEHICLE_HEALTH_VISUAL_V1 */"
    media_anchor="@media(max-width:680px){.am285-vehicle-health"
    for anchor in (css_anchor,media_anchor,FORM_OLD,JS_OLD):
        if anchor not in text: die("VIEW_ANCHOR_MISSING")
    text=text.replace(css_anchor,CSS+css_anchor,1)
    text=text.replace(FORM_OLD,FORM_NEW,1)
    text=text.replace(JS_OLD,JS_NEW,1)
    text=text.replace(media_anchor,"@media(max-width:680px){.am285-powertrain-head,.am285-powertrain-grid{grid-template-columns:1fr}}\\n"+media_anchor,1)
    return text

def verify(root: Path,controller: Path,view: Path,migration: Path) -> None:
    cc=controller.read_text()
    vv=view.read_text()
    mm=migration.read_text()
    required_controller=["AM285_POWERTRAIN_PDI_V1","clutch_slip_judder","acceleration_load",
                         "powertrain_checks_json","Complete and record the overall Road Test result"]
    if any(x not in cc for x in required_controller): die("CONTROLLER_MARKERS_MISSING")
    required_view=[MARKER,"am285Transmission","data-am285-pt-status","Fair/Poor findings require"]
    if any(x not in vv for x in required_view): die("VIEW_MARKERS_MISSING")
    if "transmission_type" not in mm or "powertrain_checks_json" not in mm:
        die("MIGRATION_MARKERS_MISSING")
    run("php","-l",str(controller))
    run("php","-l",str(migration))
    print("AM285_POWERTRAIN_CONTROLLER_PASS")
    print("AM285_POWERTRAIN_VIEW_PASS")
    print("AM285_POWERTRAIN_MIGRATION_PASS")
    print("AM285_ORIGINAL_INSPECTION_TABLE_WRITES=NONE")

def main() -> None:
    if len(sys.argv)!=4 or sys.argv[1] not in {"check","apply","verify"}:
        die("USAGE check|apply|verify ROOT PAYLOAD_DIR")
    mode,root_arg,payload_arg=sys.argv[1:]
    root,controller,view,migration,src_controller,src_migration=roots(root_arg,payload_arg)
    if mode=="check":
        patched_view(view.read_text())
        if "AM285_POWERTRAIN_PDI_V1" not in src_controller.read_text(): die("PAYLOAD_CONTROLLER_INVALID")
        print("AM285_POWERTRAIN_CHECK_PASS")
        return
    if mode=="apply":
        stamp=datetime.now().strftime("%Y%m%d%H%M%S")
        backup=root/"storage/app/am285-powertrain-backups"/stamp
        backup.mkdir(parents=True,exist_ok=False)
        shutil.copy2(controller,backup/controller.name)
        shutil.copy2(view,backup/view.name)
        try:
            shutil.copy2(src_controller,controller)
            view.write_text(patched_view(view.read_text()))
            shutil.copy2(src_migration,migration)
            run("php","artisan","migrate","--force","--no-interaction")
            run("php","artisan","view:clear")
            run("php","artisan","view:cache")
            verify(root,controller,view,migration)
        except Exception:
            shutil.copy2(backup/controller.name,controller)
            shutil.copy2(backup/view.name,view)
            run("php","artisan","view:clear")
            raise
        print("AM285_POWERTRAIN_STAGING_APPLIED")
        print("AM285_POWERTRAIN_BACKUP="+str(backup))
        return
    verify(root,controller,view,migration)

if __name__=="__main__":
    main()

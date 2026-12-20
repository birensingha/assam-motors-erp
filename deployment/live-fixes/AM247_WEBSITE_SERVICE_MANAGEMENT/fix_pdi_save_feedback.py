#!/usr/bin/env python3
"""Guarded PDI settings UI correction on staging ERP (no rate or DB writes).
Replaces misleading staging link with live assammotors.com and adds save/unsaved feedback.
Usage: python3 fix_pdi_save_feedback.py check|apply|verify STAGING_ERP_ROOT
"""
from pathlib import Path
import datetime,os,subprocess,sys,tempfile
if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','verify'):
    raise SystemExit('AM247_PDI_UI_USAGE check|apply|verify STAGING_ROOT')
action=sys.argv[1];root=Path(sys.argv[2]).expanduser().resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM247_PDI_UI_STOP_NOT_STAGING_ERP')
view=root/'resources/views/dashboard/website-pdi-pricing.blade.php'
if view.is_symlink() or not view.is_file():raise SystemExit('AM247_PDI_UI_STOP_VIEW_NOT_FOUND')
marker='AM247_PDI_LIVE_SAVE_FEEDBACK_V1'
oldlink='<a href="{{ url(\'/legacy/index.html?book=pdi\') }}" target="_blank" rel="noopener">Open website PDI booking ↗</a>'
newlink='<a href="https://assammotors.com/?book=pdi" target="_blank" rel="noopener">Open LIVE Website PDI Booking ↗</a>'
before='<div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><button class="btn btn-primary" type="submit">Save Website Pricing</button>'
after='''<div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><button class="btn btn-primary" type="submit" id="amPdiSaveButton">Save Website Pricing</button>'''
foot='''<small style="display:block;color:#5b6575;margin-top:12px">Website booking price is the final customer amount, not the ERP ROT/Labour Master base rate. Existing booking values and GST settings are not modified.</small>'''
foot2='''<p id="amPdiSaveState" role="status" aria-live="polite" style="font-size:13px;margin:12px 0 0;color:#17603a">Current saved PDI rate is shown above. To update the live site, change the fields and click Save Website Pricing.</p>
<small style="display:block;color:#5b6575;margin-top:12px">Website booking price is the final customer amount, not the ERP ROT/Labour Master base rate. Existing booking values and GST settings are not modified.</small>'''
script_anchor="f.addEventListener('input',update);update();})();"
script_replacement="""const state=document.getElementById('amPdiSaveState');
const btn=document.getElementById('amPdiSaveButton');
const saved={r:document.getElementById('pdiRegular').value,d:document.getElementById('pdiDiscount').value,o:document.getElementById('pdiOffer').value};
const mark=()=>{
 const changed=Number(saved.r)!==Number(document.getElementById('pdiRegular').value) ||
  Number(saved.d)!==Number(document.getElementById('pdiDiscount').value) ||
  saved.o!==document.getElementById('pdiOffer').value;
 if(state) {state.textContent=changed?'UNSAVED PREVIEW — Click Save Website Pricing to update assammotors.com.':'Current saved rate. Change the fields and press Save Website Pricing to update the live website.';state.style.color=changed?'#aa4c00':'#17603a';}
};
f.addEventListener('input',()=>{update();mark();});
f.addEventListener('change',()=>{update();mark();});
f.addEventListener('submit',()=>{if(btn){btn.disabled=true;btn.textContent='Saving pricing…';}if(state)state.textContent='Submitting new PDI price to ERP…';});
update();mark();})();"""
def once(s,a,b,label):
    if s.count(a)!=1:raise RuntimeError('AM247_PDI_UI_STOP_DRIFT_'+label+'_'+str(s.count(a)))
    return s.replace(a,b,1)
def build(s):
    s=once(s,oldlink,newlink,'PUBLIC_LINK')
    s=once(s,before,after,'SAVE_BUTTON')
    s=once(s,foot,foot2,'FOOTER')
    s=once(s,script_anchor,script_replacement,'SAVE_FEEDBACK')
    s=once(s,"<h2 style=\"font-size:18px;margin-top:0\">Pre-Delivery Inspection (PDI)</h2>",
            "<h2 style=\"font-size:18px;margin-top:0\">Pre-Delivery Inspection (PDI)</h2>\n{{-- "+marker+" --}}",'MARKER')
    return s
def verify():
    s=view.read_text()
    if marker not in s or newlink not in s or 'UNSAVED PREVIEW' not in s:
        raise RuntimeError('AM247_PDI_UI_STOP_VERIFY_VIEW')
    p=subprocess.run(['php','artisan','view:cache'],cwd=root,capture_output=True,text=True,timeout=70)
    if p.returncode:raise RuntimeError('AM247_PDI_UI_STOP_BLADE_COMPILE '+p.stderr[-250:])
    subprocess.run(['php','artisan','view:clear'],cwd=root,capture_output=True,text=True,timeout=30)
    print('AM247_PDI_UI_STAGING_VERIFY_PASS',flush=True)
if action=='verify':verify();sys.exit(0)
s=view.read_text()
if marker in s:raise SystemExit('AM247_PDI_UI_ALREADY_APPLIED')
out=build(s)
print('AM247_PDI_UI_PREFLIGHT_PASS',flush=True)
if action=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/('am247-pdi-ui-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
backup.mkdir(parents=True,exist_ok=False);os.chmod(backup,0o700)
orig=view.read_bytes();p=backup/'original-website-pdi-pricing.blade.php';p.write_bytes(orig);os.chmod(p,0o600)
def put(data):
    with tempfile.NamedTemporaryFile('wb',dir=view.parent,delete=False) as fp:
        fp.write(data);temporary=Path(fp.name)
    os.chmod(temporary,view.stat().st_mode&0o777)
    os.replace(temporary,view)
try:
    if view.read_bytes()!=orig:raise RuntimeError('AM247_PDI_UI_STOP_CONCURRENT_EDIT')
    put(out.encode())
    verify()
except BaseException:
    put(orig)
    subprocess.run(['php','artisan','view:clear'],cwd=root,capture_output=True,timeout=30)
    print('AM247_PDI_UI_ROLLED_BACK',flush=True)
    raise
print('AM247_PDI_UI_STAGING_DEPLOY_SUCCESS',flush=True)

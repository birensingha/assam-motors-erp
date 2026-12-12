#!/usr/bin/env python3
"""STAGING only: align OSL master search, new SAC and create button. CSS only."""
import argparse,pathlib,subprocess,tempfile,os,shutil
p=argparse.ArgumentParser();p.add_argument("root",type=pathlib.Path);p.add_argument("--apply",action="store_true");a=p.parse_args()
root=a.root.resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP wrong root")
v=root/"resources/views/job-cards/show.blade.php"
original=v.read_bytes()
marker=b'AM_OSL_MASTER_SAC_SINGLE_ROW_20261212'
anchor=b'<script id="am146-osl-calculations">'
for token in (b'am146-master-row',b'am242-combo',b'am242-label',b'am242-search',b'am261-osl-sac',b'am146-new-master',b'masterRow.append(combo,oldLabel,sacLabel,add,feedback);'):
    if token not in original:raise SystemExit("STOP missing expected UI anchor: "+token.decode())
css=r"""<style id="AM_OSL_MASTER_SAC_SINGLE_ROW_20261212">
/* Job Card OSL billing only. Keep the existing master selector, SAC and actions. */
dialog.am91-osl-dialog form.am91-osl-form .am146-master-row {
  display:grid!important;grid-template-columns:minmax(0,1.8fr) minmax(0,1.1fr) max-content!important;
  align-items:start!important;gap:6px 9px!important;box-sizing:border-box!important;
}
dialog.am91-osl-dialog .am146-master-row > .am242-combo {
  grid-column:1;grid-row:1;min-width:0!important;width:100%!important;margin:0!important;
}
dialog.am91-osl-dialog .am146-master-row > .am261-osl-sac {
  grid-column:2;grid-row:1;min-width:0!important;width:100%!important;margin:0!important;
}
dialog.am91-osl-dialog .am146-master-row .am242-label,
dialog.am91-osl-dialog .am146-master-row > .am261-osl-sac {
  display:flex!important;flex-direction:column!important;align-items:stretch!important;
  gap:4px!important;font-size:12px!important;font-weight:600!important;line-height:16px!important;
  min-width:0!important;padding:0!important;margin:0!important;white-space:nowrap!important;
}
dialog.am91-osl-dialog .am146-master-row .am242-search,
dialog.am91-osl-dialog .am146-master-row .am261-osl-sac > input {
  display:block!important;width:100%!important;min-width:0!important;box-sizing:border-box!important;
  height:36px!important;min-height:36px!important;max-height:36px!important;
  margin:0!important;padding:6px 9px!important;font-size:12px!important;line-height:18px!important;
  border:1px solid #9cb7cd!important;border-radius:6px!important;
}
dialog.am91-osl-dialog .am146-master-row > .am146-new-master {
  grid-column:3;grid-row:1;align-self:start!important;justify-self:stretch!important;
  box-sizing:border-box!important;height:36px!important;min-height:36px!important;
  margin:20px 0 0!important;padding:0 10px!important;white-space:nowrap!important;
  font-size:12px!important;line-height:18px!important;display:inline-flex!important;
  align-items:center!important;justify-content:center!important;border-radius:6px!important;
}
dialog.am91-osl-dialog .am146-master-row > label[hidden] {display:none!important}
dialog.am91-osl-dialog .am146-master-row > .am146-hint {
  grid-column:1/-1;min-width:0!important;margin:0!important;
}
dialog.am91-osl-dialog .am146-master-row > .am146-hint:empty {display:none!important}
dialog.am91-osl-dialog .am146-master-row .am242-help {
  white-space:normal!important;overflow-wrap:anywhere;line-height:14px!important;margin-top:4px!important;
}
/* On genuinely small phones wrap rather than clip labels or buttons. */
@media(max-width:520px){
  dialog.am91-osl-dialog form.am91-osl-form .am146-master-row {
    grid-template-columns:minmax(0,1fr) max-content!important;
  }
  dialog.am91-osl-dialog .am146-master-row > .am242-combo {grid-column:1/-1;grid-row:1}
  dialog.am91-osl-dialog .am146-master-row > .am261-osl-sac {grid-column:1;grid-row:2}
  dialog.am91-osl-dialog .am146-master-row > .am146-new-master {grid-column:2;grid-row:2}
}
</style>
"""
if marker in original:
    if original.count(marker)!=1:raise SystemExit("STOP duplicate marker")
    updated=original
else:
    if original.count(anchor)!=1:raise SystemExit("STOP unique script anchor missing")
    updated=original.replace(anchor,css.encode("utf8")+anchor,1)
    if updated.replace(css.encode("utf8"),b"",1)!=original:raise SystemExit("STOP unexpected changes")
def run(args):
    r=subprocess.run(args,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=120)
    if r.returncode:raise RuntimeError("Command failed: "+args[0]+" exit="+str(r.returncode))
    return r.stdout
def validate(path):
    with tempfile.TemporaryDirectory() as td:
        compiled=pathlib.Path(td)/"compiled.php"
        php=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],\Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1])));"""
        run(["php","-r",php,str(path),str(compiled)])
        run(["php","-l",str(compiled)])
def install(data):
    fd,n=tempfile.mkstemp(dir=v.parent)
    try:
        with os.fdopen(fd,"wb") as out:out.write(data)
        shutil.copymode(v,n);os.replace(n,v)
    finally:
        if os.path.exists(n):os.unlink(n)
with tempfile.TemporaryDirectory() as td:
    candidate=pathlib.Path(td)/v.name;candidate.write_bytes(updated)
    validate(candidate)
print("OSL_SAC_ALIGNMENT_PREFLIGHT_PASS: exact CSS-only change; Blade compile and PHP lint",flush=True)
if not a.apply:raise SystemExit(0)
if v.read_bytes()!=original:raise SystemExit("STOP concurrent edit")
if updated==original:
    print("OSL_SAC_ALIGNMENT_ALREADY_INSTALLED",flush=True);raise SystemExit(0)
backup=pathlib.Path(tempfile.mkdtemp(prefix="osl-sac-layout-",dir=root/"storage/app"));shutil.copy2(v,backup/v.name)
try:
    install(updated);run(["php","artisan","view:clear"])
    validate(v)
    if v.read_bytes()!=updated:raise RuntimeError("Post-deploy hash mismatch")
except BaseException:
    install(original);subprocess.run(["php","artisan","view:clear"],cwd=root);print("ROLLBACK_RESTORED",flush=True);raise
print("OSL_SAC_ALIGNMENT_STAGING_PASS; CSS_ONLY; NO_DATABASE_WRITES; BACKUP="+str(backup),flush=True)

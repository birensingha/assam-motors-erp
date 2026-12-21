#!/usr/bin/env python3
"""AM285 Buyer PDI branded print controls, staging only.

Usage: python3 apply_print_ui.py check|apply STAGING_ROOT
No database writes. Existing approved snapshots remain unchanged.
"""
from pathlib import Path
import hashlib
import os
import shutil
import subprocess
import sys
import tempfile

if len(sys.argv) != 3 or sys.argv[1] not in ("check", "apply"):
    raise SystemExit("Usage: python3 apply_print_ui.py check|apply STAGING_ROOT")
mode = sys.argv[1]
root = Path(sys.argv[2]).expanduser().resolve()
controller = root / "app/Http/Controllers/Web/AdminBuyerPdiReportController.php"
view = root / "resources/views/buyer-pdi/report.blade.php"
backup = root / "storage/app/am-backups/AM285_PRINT_UI_V2"
marker = "AM285_PRINT_UI_V2"

ctrl_old = """        $q=DB::table('am285_buyer_reports')->where('job_card_id',$job)
            ->where('status','APPROVED');
        if($revision!==null)$q->where('revision',(int)$revision);
        $report=$q->orderByDesc('revision')->first();
        abort_unless($report,404,'No approved Buyer PDI report for this job.');
"""
ctrl_new = """        // AM285_PRINT_UI_V2: Admin may print a clearly watermarked draft preview;
        // only APPROVED revisions are customer-ready and remain locked snapshots.
        $q=DB::table('am285_buyer_reports')->where('job_card_id',$job);
        if($revision!==null)$q->where('revision',(int)$revision);
        $report=$q->orderByDesc('revision')->first();
        abort_unless($report,404,'Save the Buyer PDI valuation draft before printing.');
"""

actions_old = """  <div class="am285-actions">
   <a class="am285-btn" href="{{ route('erp.job-cards.inspection-report',$card->id) }}">← Original Inspection Report</a>
   @if($approved)
    <a class="am285-btn primary" href="{{ route('erp.buyer-pdi.print',['job'=>$card->id,'revision'=>$report->revision]) }}" target="_blank" rel="noopener">Print / Save PDF</a>
   @endif
  </div>"""
actions_new = """  <div class="am285-actions">
   {{-- AM285_PRINT_UI_V2: branded report preview and direct browser print. --}}
   @if($print)
    <button type="button" class="am285-btn primary" onclick="window.print()">🖨 Print Now / Save PDF</button>
    <a class="am285-btn" href="{{ route('erp.buyer-pdi.show',$card->id) }}">← Back to Buyer PDI</a>
   @else
    <a class="am285-btn" href="{{ route('erp.job-cards.inspection-report',$card->id) }}">← Original Inspection Report</a>
    @if($report)
     <a class="am285-btn primary" href="{{ route('erp.buyer-pdi.print',['job'=>$card->id,'revision'=>$report->revision]) }}" target="_blank" rel="noopener">🖨 Print / Save PDF</a>
    @else
     <button type="button" class="am285-btn" disabled>Save Draft Before Printing</button>
    @endif
   @endif
  </div>"""

brand_old = """   <div>
    <div class="am285-logo">ASSAM MOTORS</div>
    <small>Bishnu Rabha Path, Hockey Stadium Rd, Sawkuchi, Guwahati - 781040, Assam</small>
    <small>GSTIN: 18CAHPS7155P1ZQ · 9864043620 · service@assammotors.com</small>
    <small>Independent Vehicle Inspection & Buyer Advisory</small>
   </div>"""
brand_new = """   <div style="display:flex;align-items:flex-start;gap:11px">
    <img src="{{ asset('legacy/images/logo.png') }}" alt="Assam Motors" style="width:58px;height:58px;object-fit:contain;flex:0 0 58px">
    <div>
     <div class="am285-logo">ASSAM MOTORS</div>
     <small>Bishnu Rabha Path, Hockey Stadium Rd, Sawkuchi, Guwahati - 781040, Assam</small>
     <small>GSTIN: 18CAHPS7155P1ZQ · MSME: UDYAM-AS-03-0045843</small>
     <small>Phone: 9864043620 · Email: service@assammotors.com</small>
     <small>Independent Vehicle Inspection & Buyer Advisory</small>
    </div>
   </div>"""

foot_old = """  <div class="am285-foot">ASSAM MOTORS · Guwahati · 9864043620 · service@assammotors.com
  — End of independent Buyer PDI Report —</div>"""
foot_new = """  <div class="am285-foot"><strong>ASSAM MOTORS</strong> · Bishnu Rabha Path, Hockey Stadium Rd, Sawkuchi, Guwahati - 781040, Assam<br>
  GSTIN 18CAHPS7155P1ZQ · UDYAM-AS-03-0045843 · 9864043620 · service@assammotors.com
  — End of Independent Buyer PDI &amp; Valuation Report —</div>"""

def run(cmd, timeout=180):
    p = subprocess.run(cmd, cwd=root, capture_output=True, text=True, timeout=timeout)
    if p.returncode:
        raise RuntimeError("COMMAND_FAILED " + repr(cmd[:3]) + "\n" + (p.stdout + p.stderr)[-1400:])
    return p.stdout

def atomic(path, content):
    fd, tmp = tempfile.mkstemp(prefix=".am285_print_", dir=path.parent)
    try:
        with os.fdopen(fd, "w", encoding="utf-8", errors="surrogateescape") as f:
            f.write(content)
        os.chmod(tmp, path.stat().st_mode & 0o777)
        os.replace(tmp, path)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def compile_blade(content):
    with tempfile.TemporaryDirectory(prefix="am285_print_compile_") as td:
        td = Path(td)
        src = td / "report.blade.php"
        out = td / "compiled.php"
        helper = td / "compile.php"
        src.write_text(content, encoding="utf-8", errors="surrogateescape")
        helper.write_text("""<?php
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
file_put_contents($argv[3],$app->make('blade.compiler')->compileString(file_get_contents($argv[2])));
""", encoding="utf-8")
        run(["php", str(helper), str(root), str(src), str(out)])
        run(["php", "-l", str(out)])

if root.name != "assam-erp-staging" or not (root / "artisan").is_file():
    raise SystemExit("AM285_PRINT_STOP_NOT_STAGING_ROOT")
if not controller.is_file() or not view.is_file():
    raise SystemExit("AM285_PRINT_STOP_TARGET_MISSING")
routes = run(["php", "artisan", "route:list", "--path=buyer-pdi"])
if "erp.buyer-pdi.print" not in routes:
    raise SystemExit("AM285_PRINT_STOP_ROUTE_MISSING")

oldc = controller.read_text("utf-8", errors="surrogateescape")
oldv = view.read_text("utf-8", errors="surrogateescape")
if marker in oldc or marker in oldv:
    if oldc.count(marker) != 1 or oldv.count(marker) != 1:
        raise SystemExit("AM285_PRINT_STOP_PARTIAL_OR_DUPLICATE_INSTALL")
    run(["php", "-l", str(controller)])
    compile_blade(oldv)
    print("AM285_PRINT_UI_V2_ALREADY_INSTALLED")
    sys.exit(0)

pairs = [(ctrl_old, ctrl_new)]
newc = oldc
for a, b in pairs:
    if newc.count(a) != 1:
        raise SystemExit("AM285_PRINT_STOP_CONTROLLER_ANCHOR_CHANGED")
    newc = newc.replace(a, b, 1)
newv = oldv
for name, a, b in [
    ("actions", actions_old, actions_new),
    ("brand", brand_old, brand_new),
    ("footer", foot_old, foot_new),
]:
    if newv.count(a) != 1:
        raise SystemExit("AM285_PRINT_STOP_VIEW_" + name.upper() + "_ANCHOR_CHANGED count=" + str(newv.count(a)))
    newv = newv.replace(a, b, 1)
if newc.count(marker) != 1 or newv.count(marker) != 1:
    raise SystemExit("AM285_PRINT_STOP_PROSPECTIVE_INTEGRITY")

with tempfile.TemporaryDirectory(prefix="am285_print_php_") as td:
    f = Path(td) / "AdminBuyerPdiReportController.php"
    f.write_text(newc, encoding="utf-8", errors="surrogateescape")
    run(["php", "-l", str(f)])
compile_blade(newv)
print("AM285_PRINT_UI_V2_PREFLIGHT_PASS")
if mode == "check":
    sys.exit(0)

if backup.exists():
    raise SystemExit("AM285_PRINT_STOP_BACKUP_COLLISION")
backup.mkdir(parents=True, mode=0o700)
for src, name in [(controller, "controller.before.php"), (view, "report.before.blade.php")]:
    dst = backup / name
    shutil.copy2(src, dst)
    os.chmod(dst, 0o600)
(backup / "before.sha256").write_text(
    hashlib.sha256(oldc.encode("utf-8", errors="surrogateescape")).hexdigest() + " controller\n" +
    hashlib.sha256(oldv.encode("utf-8", errors="surrogateescape")).hexdigest() + " view\n",
    encoding="ascii",
)
os.chmod(backup / "before.sha256", 0o600)

try:
    atomic(controller, newc)
    atomic(view, newv)
    run(["php", "artisan", "view:clear"])
    run(["php", "artisan", "view:cache"])
    if controller.read_text("utf-8", errors="surrogateescape").count(marker) != 1:
        raise RuntimeError("AM285_PRINT_CONTROLLER_POSTWRITE_FAILED")
    if view.read_text("utf-8", errors="surrogateescape").count(marker) != 1:
        raise RuntimeError("AM285_PRINT_VIEW_POSTWRITE_FAILED")
except BaseException:
    atomic(controller, oldc)
    atomic(view, oldv)
    subprocess.run(["php", "artisan", "view:clear"], cwd=root, capture_output=True)
    subprocess.run(["php", "artisan", "view:cache"], cwd=root, capture_output=True)
    print("AM285_PRINT_TARGETS_RESTORED_AFTER_FAILURE")
    raise

print("AM285_PRINT_UI_V2_STAGING_APPLIED")
print("AM285_PRINT_BUTTON=DRAFT_AND_APPROVED")
print("AM285_ASSAM_MOTORS_BRANDING=YES")
print("AM285_DB_WRITES=NONE")

#!/usr/bin/env python3
"""AM285: lock Buyer PDI workspace and customer print to the light Assam Motors theme.

Usage: python3 apply_light_theme.py check|apply STAGING_ROOT
Staging-only CSS patch. No database or report data writes.
"""
from pathlib import Path
import hashlib
import os
import shutil
import subprocess
import sys
import tempfile

if len(sys.argv) != 3 or sys.argv[1] not in ("check", "apply"):
    raise SystemExit("Usage: python3 apply_light_theme.py check|apply STAGING_ROOT")

mode = sys.argv[1]
root = Path(sys.argv[2]).expanduser().resolve()
view = root / "resources/views/buyer-pdi/report.blade.php"
marker = "AM285_LIGHT_ONLY_THEME"
backup = root / "storage/app/am-backups/AM285_LIGHT_ONLY_THEME"
anchor = "<style>\n"
css = """<style>
/* AM285_LIGHT_ONLY_THEME: prevent incomplete browser/OS auto-dark conversion. */
:root,html,body{color-scheme:only light!important}
body{background:#eef3f7!important;color:#18334e!important}
.am285,.am285 *{color-scheme:only light!important}
.am285{background:#eef3f7!important;padding:1px 0 24px}
.am285-card{background:#fff!important;color:#173954!important}
.am285-report{background:#fff!important;color:#173954!important}
.am285-banner{background:#f3f8fc!important;color:#18334e!important}
.am285-warning{background:#fff9eb!important;color:#815922!important}
.am285-metric{background:#f5f9fc!important;color:#173954!important}
.am285-valuation>div{background:#f4f9fc!important;color:#173954!important}
.am285-table{background:#fff!important;color:#173954!important}
.am285-table th{background:#edf4f9!important;color:#30556f!important}
.am285-table td{background:#fff!important;color:#173954!important}
.am285-field{color:#49657a!important}
.am285-field input,.am285-field select,.am285-field textarea{
 color:#143a5b!important;background:#fff!important;border-color:#b8cddb!important;
 -webkit-text-fill-color:#143a5b!important
}
.am285-field input::placeholder,.am285-field textarea::placeholder{color:#70879a!important;opacity:1}
@media(prefers-color-scheme:dark){
 html,body,.am285{background:#eef3f7!important;color:#18334e!important}
 .am285-card,.am285-report,.am285-table,.am285-table td{background:#fff!important;color:#173954!important}
}
"""

def run(cmd, timeout=160):
    p = subprocess.run(cmd, cwd=root, capture_output=True, text=True, timeout=timeout)
    if p.returncode:
        raise RuntimeError("COMMAND_FAILED " + repr(cmd[:3]) + "\n" + (p.stdout + p.stderr)[-1200:])
    return p.stdout

def atomic_write(path, content):
    fd, tmp = tempfile.mkstemp(prefix=".am285_light_", dir=path.parent)
    try:
        with os.fdopen(fd, "w", encoding="utf-8", errors="surrogateescape") as f:
            f.write(content)
        os.chmod(tmp, path.stat().st_mode & 0o777)
        os.replace(tmp, path)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def compile_blade(content):
    with tempfile.TemporaryDirectory(prefix="am285_light_compile_") as td:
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
    raise SystemExit("AM285_STOP_NOT_EXPECTED_STAGING_ROOT")
if not view.is_file():
    raise SystemExit("AM285_STOP_BUYER_PDI_VIEW_MISSING")
routes = run(["php", "artisan", "route:list", "--path=buyer-pdi"])
if "erp.buyer-pdi.show" not in routes or "erp.buyer-pdi.print" not in routes:
    raise SystemExit("AM285_STOP_BUYER_PDI_ROUTES_NOT_REGISTERED")

old = view.read_text("utf-8", errors="surrogateescape")
if marker in old:
    if old.count(marker) != 1 or "color-scheme:only light!important" not in old:
        raise SystemExit("AM285_STOP_LIGHT_THEME_INTEGRITY")
    compile_blade(old)
    print("AM285_LIGHT_ONLY_THEME_ALREADY_INSTALLED")
    sys.exit(0)

if old.count(anchor) != 1:
    raise SystemExit("AM285_STOP_STYLE_ANCHOR_CHANGED count=" + str(old.count(anchor)))
new = old.replace(anchor, css, 1)
if new.count(marker) != 1 or new.count("<style>") != old.count("<style>"):
    raise SystemExit("AM285_STOP_PROSPECTIVE_LIGHT_THEME_INTEGRITY")
compile_blade(new)
print("AM285_LIGHT_ONLY_THEME_PREFLIGHT_PASS")
if mode == "check":
    sys.exit(0)

if backup.exists():
    raise SystemExit("AM285_STOP_LIGHT_THEME_BACKUP_COLLISION")
backup.mkdir(parents=True, mode=0o700)
backup_file = backup / "report.before.blade.php"
shutil.copy2(view, backup_file)
os.chmod(backup_file, 0o600)
(backup / "before.sha256").write_text(
    hashlib.sha256(old.encode("utf-8", errors="surrogateescape")).hexdigest() + "\n",
    encoding="ascii",
)
os.chmod(backup / "before.sha256", 0o600)

try:
    atomic_write(view, new)
    run(["php", "artisan", "view:clear"])
    run(["php", "artisan", "view:cache"])
    applied = view.read_text("utf-8", errors="surrogateescape")
    if applied.count(marker) != 1 or "color-scheme:only light!important" not in applied:
        raise RuntimeError("AM285_LIGHT_THEME_POSTWRITE_VERIFY_FAILED")
except BaseException:
    atomic_write(view, old)
    subprocess.run(["php", "artisan", "view:clear"], cwd=root, capture_output=True)
    subprocess.run(["php", "artisan", "view:cache"], cwd=root, capture_output=True)
    print("AM285_BUYER_PDI_VIEW_RESTORED_AFTER_LIGHT_THEME_FAILURE")
    raise

print("AM285_LIGHT_ONLY_THEME_STAGING_APPLIED")
print("AM285_SCREEN_AND_PRINT=LIGHT")
print("AM285_DB_WRITES=NONE")

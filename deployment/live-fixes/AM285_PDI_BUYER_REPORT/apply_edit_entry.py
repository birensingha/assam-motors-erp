#!/usr/bin/env python3
"""AM285: add Buyer PDI & Valuation entry to the existing inspection edit page.

Usage: python3 apply_edit_entry.py check|apply STAGING_ROOT
Staging-only, UI-only patch. Does not write inspection or valuation records.
"""
from pathlib import Path
import os
import shutil
import subprocess
import sys
import tempfile
import hashlib

if len(sys.argv) != 3 or sys.argv[1] not in ("check", "apply"):
    raise SystemExit("Usage: python3 apply_edit_entry.py check|apply STAGING_ROOT")

mode = sys.argv[1]
root = Path(sys.argv[2]).expanduser().resolve()
view = root / "resources/views/job-cards/inspection-wip-edit.blade.php"
marker = "AM285_BUYER_PDI_EDIT_ENTRY"
backup = root / "storage/app/am-backups/AM285_BUYER_PDI_EDIT_ENTRY"
anchor = '''<a class="btn small" href="{{ route('erp.job-cards.show',$card->id) }}#am-optional-inspection">← Back to Job Card</a>'''
insertion = '''{{-- AM285_BUYER_PDI_EDIT_ENTRY: direct Owner/Admin access from inspection editor. --}}
 <a class="btn small primary" href="{{ route('erp.buyer-pdi.show',$card->id) }}">Buyer PDI &amp; Valuation</a>
 <a class="btn small" href="{{ route('erp.job-cards.show',$card->id) }}#am-optional-inspection">← Back to Job Card</a>'''

def run(cmd, timeout=120):
    p = subprocess.run(cmd, cwd=root, capture_output=True, text=True, timeout=timeout)
    if p.returncode:
        raise RuntimeError("COMMAND_FAILED " + repr(cmd[:3]) + "\n" + (p.stdout + p.stderr)[-1200:])
    return p.stdout

def atomic_write(path, content):
    fd, tmp = tempfile.mkstemp(prefix=".am285_edit_", dir=path.parent)
    try:
        with os.fdopen(fd, "w", encoding="utf-8", errors="surrogateescape") as f:
            f.write(content)
        os.chmod(tmp, path.stat().st_mode & 0o777)
        os.replace(tmp, path)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def compile_blade(content):
    with tempfile.TemporaryDirectory(prefix="am285_edit_compile_") as td:
        td = Path(td)
        src = td / "inspection-wip-edit.blade.php"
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
    raise SystemExit("AM285_STOP_INSPECTION_EDIT_VIEW_MISSING")

routes = run(["php", "artisan", "route:list", "--path=buyer-pdi"])
if "erp.buyer-pdi.show" not in routes:
    raise SystemExit("AM285_STOP_BUYER_PDI_ROUTE_NOT_REGISTERED")

old = view.read_text("utf-8", errors="surrogateescape")
if marker in old:
    if old.count(marker) != 1 or old.count("route('erp.buyer-pdi.show',$card->id)") != 1:
        raise SystemExit("AM285_STOP_EXISTING_EDIT_ENTRY_INTEGRITY")
    compile_blade(old)
    print("AM285_BUYER_PDI_EDIT_ENTRY_ALREADY_INSTALLED")
    sys.exit(0)

if old.count(anchor) != 1:
    raise SystemExit("AM285_STOP_INSPECTION_EDIT_ANCHOR_CHANGED count=" + str(old.count(anchor)))
new = old.replace(anchor, insertion, 1)
if new.count(marker) != 1 or new.count(anchor) != 1:
    raise SystemExit("AM285_STOP_PROSPECTIVE_EDIT_ENTRY_INTEGRITY")
compile_blade(new)
print("AM285_BUYER_PDI_EDIT_ENTRY_PREFLIGHT_PASS")

if mode == "check":
    sys.exit(0)

if backup.exists():
    raise SystemExit("AM285_STOP_BACKUP_COLLISION")
backup.mkdir(parents=True, mode=0o700)
backup_file = backup / "inspection-wip-edit.before.blade.php"
shutil.copy2(view, backup_file)
os.chmod(backup_file, 0o600)
(backup / "before.sha256").write_text(hashlib.sha256(old.encode("utf-8", errors="surrogateescape")).hexdigest() + "\n", encoding="ascii")
os.chmod(backup / "before.sha256", 0o600)

try:
    atomic_write(view, new)
    run(["php", "artisan", "view:clear"])
    run(["php", "artisan", "view:cache"], timeout=180)
    applied = view.read_text("utf-8", errors="surrogateescape")
    if applied.count(marker) != 1 or applied.count("route('erp.buyer-pdi.show',$card->id)") != 1:
        raise RuntimeError("AM285_EDIT_ENTRY_POSTWRITE_VERIFY_FAILED")
    routes = run(["php", "artisan", "route:list", "--path=buyer-pdi"])
    if "erp.buyer-pdi.show" not in routes:
        raise RuntimeError("AM285_BUYER_PDI_ROUTE_DISAPPEARED")
except BaseException:
    atomic_write(view, old)
    subprocess.run(["php", "artisan", "view:clear"], cwd=root, capture_output=True)
    subprocess.run(["php", "artisan", "view:cache"], cwd=root, capture_output=True)
    print("AM285_INSPECTION_EDIT_VIEW_RESTORED_AFTER_FAILURE")
    raise

print("AM285_BUYER_PDI_EDIT_ENTRY_STAGING_APPLIED")
print("AM285_LOCATION=Edit Inspection Report header")
print("AM285_DB_WRITES=NONE")

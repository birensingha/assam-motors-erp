#!/usr/bin/env python3
"""Lock the complete Workshop ERP layout to its original light theme.

Usage: python3 apply_erp_light_lock.py check|apply STAGING_ROOT
Staging-only layout patch; no database writes.
"""
from pathlib import Path
import hashlib
import os
import shutil
import subprocess
import sys
import tempfile

if len(sys.argv) != 3 or sys.argv[1] not in ("check", "apply"):
    raise SystemExit("Usage: python3 apply_erp_light_lock.py check|apply STAGING_ROOT")

mode = sys.argv[1]
root = Path(sys.argv[2]).expanduser().resolve()
view = root / "resources/views/layouts/erp.blade.php"
marker = "AM_ERP_LIGHT_ONLY_LOCK_V1"
backup = root / "storage/app/am-backups/AM_ERP_LIGHT_ONLY_LOCK_V1"
anchor = "</head>"
payload = """    {{-- AM_ERP_LIGHT_ONLY_LOCK_V1: owner requires Workshop ERP without dark mode. --}}
    <meta name="color-scheme" content="only light">
    <meta name="darkreader-lock">
    <style id="am-erp-light-only-lock">
        :root, html, body { color-scheme: only light !important; }
    </style>
</head>"""

def run(cmd, timeout=180):
    p = subprocess.run(cmd, cwd=root, capture_output=True, text=True, timeout=timeout)
    if p.returncode:
        raise RuntimeError("COMMAND_FAILED " + repr(cmd[:3]) + "\n" + (p.stdout + p.stderr)[-1400:])
    return p.stdout

def atomic_write(path, content):
    fd, tmp = tempfile.mkstemp(prefix=".am_erp_light_", dir=path.parent)
    try:
        with os.fdopen(fd, "w", encoding="utf-8", errors="surrogateescape") as f:
            f.write(content)
        os.chmod(tmp, path.stat().st_mode & 0o777)
        os.replace(tmp, path)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def compile_blade(content):
    with tempfile.TemporaryDirectory(prefix="am_erp_light_compile_") as td:
        td = Path(td)
        src = td / "erp.blade.php"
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
    raise SystemExit("AM_LIGHT_STOP_NOT_EXPECTED_STAGING_ROOT")
if not view.is_file():
    raise SystemExit("AM_LIGHT_STOP_ERP_LAYOUT_MISSING")

old = view.read_text("utf-8", errors="surrogateescape")
if marker in old:
    required = ['name="color-scheme" content="only light"', 'name="darkreader-lock"', "color-scheme: only light !important"]
    if old.count(marker) != 1 or not all(x in old for x in required):
        raise SystemExit("AM_LIGHT_STOP_EXISTING_LOCK_INTEGRITY")
    compile_blade(old)
    print("AM_ERP_LIGHT_ONLY_LOCK_ALREADY_INSTALLED")
    sys.exit(0)

if old.lower().count(anchor) != 1:
    raise SystemExit("AM_LIGHT_STOP_HEAD_ANCHOR_CHANGED count=" + str(old.lower().count(anchor)))
# Preserve original case/content and replace the single actual closing head tag.
pos = old.lower().index(anchor)
new = old[:pos] + payload + old[pos + len(anchor):]
if new.count(marker) != 1 or new.lower().count(anchor) != 1:
    raise SystemExit("AM_LIGHT_STOP_PROSPECTIVE_LOCK_INTEGRITY")
compile_blade(new)
print("AM_ERP_LIGHT_ONLY_LOCK_PREFLIGHT_PASS")
if mode == "check":
    sys.exit(0)

if backup.exists():
    raise SystemExit("AM_LIGHT_STOP_BACKUP_COLLISION")
backup.mkdir(parents=True, mode=0o700)
backup_file = backup / "erp.before.blade.php"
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
    if applied.count(marker) != 1 or 'name="darkreader-lock"' not in applied:
        raise RuntimeError("AM_ERP_LIGHT_LOCK_POSTWRITE_VERIFY_FAILED")
except BaseException:
    atomic_write(view, old)
    subprocess.run(["php", "artisan", "view:clear"], cwd=root, capture_output=True)
    subprocess.run(["php", "artisan", "view:cache"], cwd=root, capture_output=True)
    print("AM_ERP_LAYOUT_RESTORED_AFTER_LIGHT_LOCK_FAILURE")
    raise

print("AM_ERP_LIGHT_ONLY_LOCK_STAGING_APPLIED")
print("AM_ERP_DARK_READER_LOCK=YES")
print("AM_ERP_DB_WRITES=NONE")

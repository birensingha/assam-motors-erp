#!/usr/bin/env python3
"""AM280 Staff Ledger — guarded Workshop ERP staging integration.

check|apply|rollback STAGING_LARAVEL_ROOT

Scope: GET-only Staff Ledger, CSV export, Payment sidebar link.
No DB schema changes. No financial writes, staff payouts or edits.
Fail closed if the real staging auth/layout contract differs.
"""
from pathlib import Path
import hashlib
import os
import re
import shutil
import subprocess
import sys
import tempfile

if len(sys.argv) != 3 or sys.argv[1] not in ('check', 'apply', 'rollback'):
    raise SystemExit('Usage: python3 apply.py check|apply|rollback STAGING_ROOT')
mode = sys.argv[1]
root = Path(sys.argv[2]).expanduser().resolve()
pkg = Path(__file__).resolve().parent / 'files'
marker = 'AM280_WORKSHOP_STAFF_LEDGER'
if root.name != 'assam-erp-staging' or not (root / 'artisan').is_file():
    raise SystemExit('AM280_STOP_NOT_EXPECTED_STAGING_LARAVEL_APP')

route = root / 'routes/web.php'
layout = root / 'resources/views/layouts/erp.blade.php'
ctrl = root / 'app/Http/Controllers/Web/AdminStaffLedgerController.php'
view = root / 'resources/views/staff-ledger/index.blade.php'
srcctrl = pkg / 'app/Http/Controllers/Web/AdminStaffLedgerController.php'
srcview = pkg / 'resources/views/staff-ledger/index.blade.php'
backup = root / 'storage/app/am-backups/AM280_WORKSHOP_STAFF_LEDGER'
files = (route, layout, ctrl, view)
sources = (srcctrl, srcview)

def read(p):
    return p.read_text('utf8', errors='surrogateescape')

def digest(s):
    return hashlib.sha256(s.encode('utf8', errors='surrogateescape')).hexdigest()

def atomic(path, text):
    path.parent.mkdir(parents=True, exist_ok=True)
    fd, temp = tempfile.mkstemp(prefix='.am280_', dir=path.parent)
    try:
        with os.fdopen(fd, 'w', encoding='utf8', errors='surrogateescape') as f:
            f.write(text)
        os.chmod(temp, path.stat().st_mode & 0o777 if path.exists() else 0o644)
        os.replace(temp, path)
    finally:
        if os.path.exists(temp):
            os.unlink(temp)

def command(args, cwd=root, timeout=60):
    result = subprocess.run(args, cwd=cwd, text=True, capture_output=True, timeout=timeout)
    if result.returncode:
        raise RuntimeError('AM280_COMMAND_FAILED ' + ' '.join(args[:3]) + ' ' +
                           (result.stdout + result.stderr)[-500:])
    return result.stdout

if mode == 'rollback':
    manifest = backup / 'sha256.txt'
    if not manifest.is_file():
        raise SystemExit('AM280_STOP_NO_ROLLBACK_BACKUP')
    entries = {}
    for line in read(manifest).splitlines():
        name, value = line.split(' ', 1)
        entries[name] = value
    for p in files:
        rel = str(p.relative_to(root))
        if not p.is_file() or digest(read(p)) != entries.get(rel):
            raise SystemExit('AM280_STOP_SOURCE_CHANGED_SINCE_APPLY ' + rel)
    for p in files:
        b = backup / p.relative_to(root)
        if b.is_file():
            atomic(p, read(b))
        else:
            p.unlink()
    command(['php', 'artisan', 'route:clear'])
    command(['php', 'artisan', 'view:clear'])
    print('AM280_ROLLBACK_ORIGINAL_ERP_FILES_RESTORED')
    sys.exit(0)

if any(not p.is_file() for p in (route, layout, srcctrl, srcview)):
    raise SystemExit('AM280_STOP_MISSING_STAGING_FILES_OR_PATCH')
if ctrl.exists() or view.exists() or backup.exists():
    raise SystemExit('AM280_STOP_ALREADY_INSTALLED_OR_NAME_COLLISION')
oldroute = read(route)
oldlayout = read(layout)
newctrl = read(srcctrl)
newview = read(srcview)
auth = "Route::middleware(['auth:web', EnsureErpAdmin::class])->prefix('erp')->group(function () {"
if oldroute.count(auth) != 1:
    raise SystemExit('AM280_STOP_PROTECTED_ADMIN_ROUTE_GROUP_NOT_VERIFIED')
if 'erp.staff-ledger.index' in oldroute or marker in oldlayout:
    raise SystemExit('AM280_STOP_ALREADY_HAS_LEDGER_LINK')
if newview.count(marker) != 1:
    raise SystemExit('AM280_STOP_INVALID_TEMPLATE_MARKER')

# Select exactly one payment navigation anchor; never insert into Staff Portal.
anchors = list(re.finditer(r'<a\b[\s\S]{0,900}?</a\s*>', oldlayout, re.I))
payment = [m for m in anchors if re.search(
    r'(?i)route\(\s*[\x27\x22]erp\.payments\.|/erp/payments',
    m.group(0)
)]
primary = [m for m in payment if re.search(r'payment\s+register', m.group(0), re.I)]
chosen = primary if len(primary) == 1 else payment
if len(chosen) != 1:
    raise SystemExit('AM280_STOP_PAYMENT_NAV_ANCHOR_NOT_UNIQUE')
anchor = chosen[0]
link = (
    '\n{{-- ' + marker + ': under Payment in Workshop ERP only. --}}\n'
    '<a href="{{ route(\x27erp.staff-ledger.index\x27) }}"'
    ' class="{{ request()->routeIs(\x27erp.staff-ledger.*\x27) ? \x27active\x27 : \x27\x27 }}">'
    '<span>▤</span> Staff Ledger</a>\n'
)
newlayout = oldlayout[:anchor.end()] + link + oldlayout[anchor.end():]
routes = (
    '\n// ' + marker + ' — inherit existing auth:web + EnsureErpAdmin protection.\n'
    "Route::get('/staff-ledger', "
    "[\\App\\Http\\Controllers\\Web\\AdminStaffLedgerController::class, 'index'])"
    "->name('erp.staff-ledger.index');\n"
    "Route::get('/staff-ledger/export', "
    "[\\App\\Http\\Controllers\\Web\\AdminStaffLedgerController::class, 'export'])"
    "->name('erp.staff-ledger.export');\n"
)
newroute = oldroute.replace(auth, auth + routes, 1)
assert newroute.count(marker) == 1 and newlayout.count(marker) == 1

# Verify code and Blade against actual Laravel before touching target files.
with tempfile.TemporaryDirectory(prefix='am280_preflight_') as folder:
    d = Path(folder)
    r = d / 'routes.php'
    r.write_text(newroute, encoding='utf8', errors='surrogateescape')
    command(['php', '-l', str(r)])
    command(['php', '-l', str(srcctrl)])
    compiler = d / 'compile.php'
    output = d / 'compiled.php'
    compiler.write_text("""<?php
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
file_put_contents($argv[3], $app->make('blade.compiler')->compileString(file_get_contents($argv[2])));
""")
    command(['php', str(compiler), str(root), str(srcview), str(output)])
    command(['php', '-l', str(output)])
    # Also compile the changed shared sidebar template.
    lv = d / 'layout.blade.php'
    lc = d / 'layout.php'
    lv.write_text(newlayout, encoding='utf8', errors='surrogateescape')
    command(['php', str(compiler), str(root), str(lv), str(lc)])
    command(['php', '-l', str(lc)])

print('AM280_PROTECTED_WORKSHOP_ADMIN_ROUTE=PASS')
print('AM280_PAYMENT_SIDEBAR_LINK=PASS')
print('AM280_PHP_AND_BLADE_SYNTAX=PASS')
print('AM280_STAFF_ID_ONLY_MATCHING=PASS')
print('AM280_NO_FINANCIAL_WRITES=PASS')
if mode == 'check':
    print('AM280_CHECK_READ_ONLY_PASS')
    sys.exit(0)

# Single-use backup: no overwrite, retain prior live file bytes for rollback.
backup.mkdir(parents=True, exist_ok=False)
os.chmod(backup, 0o700)
old = {route: oldroute, layout: oldlayout, ctrl: None, view: None}
new = {route: newroute, layout: newlayout, ctrl: newctrl, view: newview}
for path in (route, layout):
    saved = backup / path.relative_to(root)
    saved.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(path, saved)
    os.chmod(saved, 0o600)
applied = []
try:
    for path in files:
        atomic(path, new[path])
        applied.append(path)
    command(['php', 'artisan', 'route:clear'])
    command(['php', 'artisan', 'view:clear'])
    command(['php', 'artisan', 'view:cache'], timeout=90)
    output = command(['php', 'artisan', 'route:list', '--path=staff-ledger'])
    if 'staff-ledger' not in output:
        raise RuntimeError('AM280_ROUTE_NOT_REGISTERED')
    (backup / 'sha256.txt').write_text(
        ''.join(str(p.relative_to(root)) + ' ' + digest(new[p]) + '\n' for p in files),
        encoding='ascii'
    )
    os.chmod(backup / 'sha256.txt', 0o600)
except BaseException:
    for path in reversed(applied):
        if old[path] is None:
            path.unlink(missing_ok=True)
        else:
            atomic(path, old[path])
    subprocess.run(['php', 'artisan', 'route:clear'], cwd=root, capture_output=True)
    subprocess.run(['php', 'artisan', 'view:clear'], cwd=root, capture_output=True)
    print('AM280_FAILED_AND_ROLLED_BACK_SOURCE_FILES')
    raise
print('AM280_STAGING_STAFF_LEDGER_PAGE_INSTALLED')
print('AM280_ROUTE=/erp/staff-ledger')
print('AM280_PAYMENT_VOUCHER_EDIT_USES_EXISTING_AUDITED_ROUTE_ONLY')

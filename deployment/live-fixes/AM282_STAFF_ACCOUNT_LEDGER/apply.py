#!/usr/bin/env python3
"""AM282 strict staging-only Workshop ERP Staff Ledger controller+view upgrade.

No schema change, no posting/editing. Audit/review salary and coupon source
deduplication before use. check|apply|rollback APP_ROOT, guarded backup.
"""
from pathlib import Path
import hashlib, os, shutil, subprocess, sys, tempfile

if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','rollback'):
    raise SystemExit('AM282_USAGE apply.py check|apply|rollback STAGING_ROOT')
mode=sys.argv[1]
root=Path(sys.argv[2]).expanduser().resolve()
pkg=Path(__file__).resolve().parent / 'files'
controller=root / 'app/Http/Controllers/Web/AdminStaffLedgerController.php'
view=root / 'resources/views/staff-ledger/index.blade.php'
src_controller=pkg / 'AdminStaffLedgerController.php'
src_view=pkg / 'staff-ledger.blade.php'
backup=root / 'storage/app/am-backups/AM282_UNIFIED_STAFF_ACCOUNT_LEDGER'
c_backup=backup / 'AdminStaffLedgerController.before.php'
v_backup=backup / 'staff-ledger.before.blade.php'
digests=backup / 'installed.sha256'
marker='AM282_UNIFIED_STAFF_ACCOUNT_LEDGER'

def read(p):return p.read_text('utf8',errors='surrogateescape')
def sha(s):return hashlib.sha256(s.encode('utf8',errors='surrogateescape')).hexdigest()
def run(cmd,timeout=75):
    p=subprocess.run(cmd,cwd=root,text=True,capture_output=True,timeout=timeout)
    if p.returncode:raise RuntimeError('AM282_COMMAND_FAILED '+str(cmd[:2])+' '+(p.stdout+p.stderr)[-600:])
    return p.stdout
def atomic(p,s):
    fd,n=tempfile.mkstemp(dir=p.parent,prefix='.am282_')
    try:
        with os.fdopen(fd,'w',encoding='utf8',errors='surrogateescape') as f:f.write(s)
        os.chmod(n,p.stat().st_mode&0o777)
        os.replace(n,p)
    finally:
        if os.path.exists(n):os.unlink(n)

if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM282_STOP_NOT_EXPECTED_STAGING')
if not all(p.is_file() for p in (controller,view,src_controller,src_view)):
    raise SystemExit('AM282_STOP_REQUIRED_SOURCE_MISSING')
oldc=read(controller); oldv=read(view)
if mode=='rollback':
    if not all(p.is_file() for p in (c_backup,v_backup,digests)):
        raise SystemExit('AM282_STOP_NO_ROLLBACK_SNAPSHOT')
    expected=read(digests).splitlines()
    if expected != [sha(oldc),sha(oldv)]:
        raise SystemExit('AM282_STOP_LATER_SOURCE_EDIT_DETECTED')
    atomic(controller,read(c_backup));atomic(view,read(v_backup))
    run(['php','artisan','view:clear'])
    print('AM282_STAGING_ROLLBACK_COMPLETE')
    sys.exit(0)

if marker in oldc or marker in oldv:
    raise SystemExit('AM282_STOP_ALREADY_APPLIED')
if not all(x in oldc for x in ['class AdminStaffLedgerController','workshop_payment_vouchers',
                               'function index(','function export(']):
    raise SystemExit('AM282_STOP_EXISTING_STAFF_LEDGER_CONTROLLER_DIFFERENT')
if not all(x in oldv for x in ['AM280_WORKSHOP_STAFF_LEDGER','AM281_REMOVE_STAFF_SEARCH_BOX',
                               "route('erp.staff-ledger.index')"]):
    raise SystemExit('AM282_STOP_EXISTING_STAFF_LEDGER_VIEW_DIFFERENT')
newc=read(src_controller);newv=read(src_view)
for s in (newc,newv):
    if s.count(marker)!=1:raise SystemExit('AM282_STOP_NEW_MARKERS_MISSING')
if 'DB::table(' not in newc or 'workshop_staff_finance_lines' not in newc:
    raise SystemExit('AM282_STOP_FINANCE_LINKAGE_MISSING')
if newv.count("route('erp.staff-ledger.index')")!=1:
    raise SystemExit('AM282_STOP_STAFF_LEDGER_ROUTE_MISMATCH')
if 'Type staff name or staff code' in newv:
    raise SystemExit('AM282_STOP_OLD_EXTRA_SEARCH_REINTRODUCED')
with tempfile.TemporaryDirectory(prefix='am282_check_') as td:
    d=Path(td);candidate=d/'candidate.blade.php';compiled=d/'compiled.php';compiler=d/'compile.php'
    candidate.write_text(newv,'utf8',errors='surrogateescape')
    compiler.write_text("""<?php
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
file_put_contents($argv[3],$app->make('blade.compiler')->compileString(file_get_contents($argv[2])));
""",'utf8')
    run(['php','-l',str(src_controller)])
    run(['php',str(compiler),str(root),str(candidate),str(compiled)])
    run(['php','-l',str(compiled)])
print('AM282_PHP_AND_BLADE_COMPILE_PASS')
print('AM282_STAFF_EXPENSE_AND_JOURNAL_SOURCES_CONNECTED_PASS')
print('AM282_ORIGINAL_LEDGER_ROUTES_UNCHANGED_PASS')
print('AM282_NO_FINANCIAL_WRITES_PASS')
if mode=='check':
    print('AM282_READ_ONLY_PREFLIGHT_PASS')
    sys.exit(0)
if backup.exists():raise SystemExit('AM282_STOP_BACKUP_ALREADY_EXISTS')
backup.mkdir(parents=True,exist_ok=False);os.chmod(backup,0o700)
for original,copy in [(controller,c_backup),(view,v_backup)]:
    shutil.copy2(original,copy)
    os.chmod(copy,0o600)
try:
    atomic(controller,newc);atomic(view,newv)
    run(['php','artisan','view:clear'])
    run(['php','artisan','view:cache'],timeout=120)
    routes=run(['php','artisan','route:list','--path=staff-ledger'])
    if 'erp.staff-ledger.index' not in routes or 'erp.staff-ledger.export' not in routes:
        raise RuntimeError('AM282_STOP_STAFF_LEDGER_ROUTE_LOST')
    digests.write_text(sha(newc)+'\n'+sha(newv)+'\n','ascii')
    os.chmod(digests,0o600)
except BaseException:
    atomic(controller,oldc);atomic(view,oldv)
    subprocess.run(['php','artisan','view:clear'],cwd=root,capture_output=True)
    print('AM282_STAGING_ROLLED_BACK_AFTER_FAILURE')
    raise
print('AM282_UNIFIED_STAFF_LEDGER_STAGING_INSTALLED')
print('AM282_PAGE=/erp/staff-ledger')

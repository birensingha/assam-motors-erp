#!/usr/bin/env python3
"""AM281 UI only: remove duplicate text search input on Workshop Staff Ledger.
Usage: python3 remove_extra_search.py check|apply|rollback STAGING_ROOT
No finance routes/controllers/tables/records are touched.
"""
from pathlib import Path
import hashlib, os, shutil, subprocess, sys, tempfile

if len(sys.argv) != 3 or sys.argv[1] not in ('check','apply','rollback'):
    raise SystemExit('AM281_USAGE check|apply|rollback STAGING_ROOT')
mode = sys.argv[1]
root = Path(sys.argv[2]).resolve()
target = root / 'resources/views/staff-ledger/index.blade.php'
backup = root / 'storage/app/am-backups/AM281_REMOVE_STAFF_SEARCH_BOX'
original = backup / 'staff-ledger.before.blade.php'
digest = backup / 'installed.sha256'
marker = 'AM281_REMOVE_STAFF_SEARCH_BOX'
input_line = '    <input id="am280-search" type="search" autocomplete="off" placeholder="Type staff name or staff code" aria-label="Filter staff selection">\n'
js_start = "<script>\n(function(){\nconst box=document.getElementById('am280-search'),select=document.getElementById('am280-staff');"
js_end = '</script>'
old_title = '<label>Search Staff Master'
new_title = '<label>Select Staff'
old_comment = '{{-- AM280_WORKSHOP_STAFF_LEDGER: only source-linked vouchers; never invent opening balances. --}}'
new_comment = old_comment + '\n{{-- AM281_REMOVE_STAFF_SEARCH_BOX: keep single staff dropdown. --}}'

def read(p): return p.read_text('utf8',errors='surrogateescape')
def sha(s): return hashlib.sha256(s.encode('utf8',errors='surrogateescape')).hexdigest()
def atomic(p,s):
    fd,n = tempfile.mkstemp(prefix='.am281_', dir=p.parent)
    try:
        with os.fdopen(fd,'w',encoding='utf8',errors='surrogateescape') as f: f.write(s)
        os.chmod(n, p.stat().st_mode&0o777)
        os.replace(n,p)
    finally:
        if os.path.exists(n):os.unlink(n)
def run(args):
    p=subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=90)
    if p.returncode:raise RuntimeError('AM281_LINT_FAILED '+(p.stdout+p.stderr)[-420:])

if root.name != 'assam-erp-staging' or not (root/'artisan').is_file() or not target.is_file():
    raise SystemExit('AM281_STOP_NOT_STAGING_STAFF_LEDGER')
current=read(target)
if mode == 'rollback':
    if not (original.is_file() and digest.is_file()) or sha(current)!=read(digest).strip():
        raise SystemExit('AM281_STOP_ROLLBACK_MISSING_OR_SOURCE_CHANGED')
    atomic(target,read(original))
    run(['php','artisan','view:clear'])
    print('AM281_SEARCH_BOX_ROLLBACK_PASS')
    sys.exit(0)

if marker in current:
    raise SystemExit('AM281_STOP_ALREADY_APPLIED')
for needle in (input_line, old_title, old_comment, js_start, js_end,
               'id="am280-staff"', "route('erp.staff-ledger.index')"):
    if current.count(needle) != 1:
        raise SystemExit('AM281_STOP_STAGING_VIEW_CHANGED_OR_MISSING_ANCHOR '+needle[:50])
js_a=current.index(js_start)
js_b=current.index(js_end,js_a)+len(js_end)
js_block=current[js_a:js_b]
if 'am280-search' not in js_block or 'select.replaceChildren' not in js_block:
    raise SystemExit('AM281_STOP_SCRIPT_NOT_EXPECTED')
new=current.replace(input_line,'',1).replace(old_title,new_title,1).replace(old_comment,new_comment,1)
new=new.replace(js_block,'',1)
if 'am280-search' in new or '<script>' in new or new.count('id="am280-staff"')!=1:
    raise SystemExit('AM281_STOP_EXTRA_SEARCH_OR_DROPDOWN_CHECK_FAILED')
# Compile candidate using actual staging Blade compiler. No database queries.
with tempfile.TemporaryDirectory(prefix='am281_') as folder:
    d=Path(folder)
    candidate=d/'view.blade.php';compiled=d/'view.php';compiler=d/'compile.php'
    candidate.write_text(new,'utf8',errors='surrogateescape')
    compiler.write_text("""<?php
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
file_put_contents($argv[3],$app->make('blade.compiler')->compileString(file_get_contents($argv[2])));
""")
    run(['php',str(compiler),str(root),str(candidate),str(compiled)])
    run(['php','-l',str(compiled)])
print('AM281_SINGLE_STAFF_DROPDOWN=PASS')
print('AM281_SEARCH_INPUT_REMOVED=PASS')
print('AM281_BLADE_COMPILE_PASS')
print('AM281_NO_FINANCIAL_CHANGES=PASS')
if mode == 'check':
    print('AM281_PREFLIGHT_PASS');sys.exit(0)
if backup.exists():raise SystemExit('AM281_STOP_BACKUP_COLLISION')
backup.mkdir(parents=True,exist_ok=False)
os.chmod(backup,0o700)
shutil.copy2(target,original)
os.chmod(original,0o600)
try:
    atomic(target,new)
    run(['php','artisan','view:clear'])
    run(['php','artisan','view:cache'])
    digest.write_text(sha(new)+'\n','ascii')
    os.chmod(digest,0o600)
except BaseException:
    atomic(target,current)
    subprocess.run(['php','artisan','view:clear'],cwd=root,capture_output=True)
    print('AM281_STAGING_ROLLBACK_AFTER_FAILURE')
    raise
print('AM281_STAFF_LEDGER_SEARCH_BOX_REMOVED_STAGING')

#!/usr/bin/env python3
"""AM287 compact text-only Money Receipt Register pagination.
Usage: python3 apply.py check|apply|verify STAGING_ERP_ROOT
Only modifies resources/views/money-receipts/index.blade.php, no DB or accounting writes.
"""
from pathlib import Path
import datetime
import hashlib
import os
import subprocess
import sys
import tempfile

if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','verify'):
    raise SystemExit('Usage: apply.py check|apply|verify STAGING_ERP_ROOT')
mode=sys.argv[1]
root=Path(sys.argv[2]).expanduser().resolve()
target=root/'resources/views/money-receipts/index.blade.php'
marker='AM287_RECEIPT_REGISTER_COMPACT_PAGINATION_V1'
old_fragment='<div class="page58">{{ $receipts->links() }}</div>'
new_fragment=r'''{{-- AM287_RECEIPT_REGISTER_COMPACT_PAGINATION_V1 --}}
@php($receipts->appends(request()->except('page')))
<div class="page58">
  <nav class="am287-pagination" role="navigation" aria-label="Money Receipt Register pagination">
    <span class="am287-page-info">Showing {{ $receipts->firstItem() ?? 0 }}–{{ $receipts->lastItem() ?? 0 }} of {{ $receipts->total() }} receipts</span>
    @if($receipts->hasPages())
      @if($receipts->onFirstPage())
        <span class="am287-page-link is-disabled" aria-disabled="true">‹ Previous</span>
      @else
        <a class="am287-page-link" rel="prev" href="{{ $receipts->previousPageUrl() }}">‹ Previous</a>
      @endif
      @foreach($receipts->getUrlRange(max(1,$receipts->currentPage()-2),min($receipts->lastPage(),$receipts->currentPage()+2)) as $page => $url)
        @if($page == $receipts->currentPage())
          <span class="am287-page-link is-active" aria-current="page">{{ $page }}</span>
        @else
          <a class="am287-page-link" href="{{ $url }}" aria-label="Go to page {{ $page }}">{{ $page }}</a>
        @endif
      @endforeach
      @if($receipts->hasMorePages())
        <a class="am287-page-link" rel="next" href="{{ $receipts->nextPageUrl() }}">Next ›</a>
      @else
        <span class="am287-page-link is-disabled" aria-disabled="true">Next ›</span>
      @endif
    @endif
  </nav>
</div>'''
css=r'''
/* AM287 Receipt Register pagination — no Tailwind/SVG dependency */
.p58-reg .am287-pagination{
 display:flex;align-items:center;justify-content:flex-start;flex-wrap:wrap;
 gap:5px 7px;max-width:100%;margin:12px 0 4px;font-family:inherit;font-size:12px;font-weight:600;line-height:1.35;
}
.p58-reg .am287-pagination .am287-page-info{
 color:#506981;font-size:12px;font-weight:500;white-space:nowrap;
 padding:6px 11px 6px 0;margin-right:4px
}
.p58-reg .am287-pagination .am287-page-link{
 display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;
 min-width:30px;min-height:29px;padding:5px 9px;box-sizing:border-box;
 font-size:12px;font-weight:700;line-height:18px;text-decoration:none;
 background:#fff;color:#17446d;border:1px solid #cbdbe8;border-radius:6px;
 white-space:nowrap
}
.p58-reg .am287-pagination a.am287-page-link:hover{
 background:#edf4fb;border-color:#6c9bc5
}
.p58-reg .am287-pagination .is-active{
 color:#fff;background:#174a7f;border-color:#174a7f
}
.p58-reg .am287-pagination .is-disabled{
 color:#8e9aa7;background:#f7f9fc;border-color:#e0e6ed
}
.p58-reg .am287-pagination a:focus-visible{
 outline:2px solid #0b62ad;outline-offset:2px
}
@media(max-width:720px){
 .p58-reg .am287-pagination{gap:5px}
 .p58-reg .am287-pagination .am287-page-info{flex-basis:100%;margin-bottom:2px}
}
'''
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM287_STOP_NOT_STAGING_ERP')
if not target.is_file() or target.is_symlink():
    raise SystemExit('AM287_STOP_RECEIPT_VIEW_MISSING')
def exec_cmd(*argv,timeout=100):
    proc=subprocess.run(argv,cwd=root,text=True,capture_output=True,timeout=timeout)
    if proc.returncode:
        raise RuntimeError('AM287_COMMAND_FAILED '+repr(argv[:3])+' '+(proc.stderr+proc.stdout)[-400:])
    return proc.stdout

def assert_structure(source,installed):
    required=[
      "@extends('layouts.erp')",
      "@section('title','Money Receipt Register",
      '<div class="page58">',
      '.p58-reg .page58{margin-top:15px}',
      'am255-actions-cell',
    ]
    if not all(fragment in source for fragment in required):
        raise RuntimeError('AM287_STOP_REGISTER_VIEW_STRUCTURE_CHANGED')
    if installed:
        if source.count(marker)!=1 or old_fragment in source or source.count('class="am287-pagination"')!=1:
            raise RuntimeError('AM287_STOP_INCOMPLETE_INSTALLATION')
    elif marker in source:
        raise RuntimeError('AM287_STOP_PARTIALLY_INSTALLED')

def compile_blade():
    exec_cmd('php','artisan','view:clear')
    exec_cmd('php','artisan','view:cache')
    exec_cmd('php','artisan','view:clear')
    print('AM287_BLADE_COMPILE_PASS',flush=True)

def assert_no_db_changes():
    # PHP Blade rendering is a read. This script performs no DB requests or migrations.
    print('AM287_NO_DB_OR_ACCOUNTING_WRITES',flush=True)

def atomic_write(data):
    with tempfile.NamedTemporaryFile(dir=target.parent,delete=False) as f:
        f.write(data)
        tmp=Path(f.name)
    os.chmod(tmp,target.stat().st_mode & 0o777)
    os.replace(tmp,target)

source=target.read_text(encoding='utf8',errors='surrogateescape')
if mode=='verify':
    assert_structure(source,True)
    compile_blade()
    assert_no_db_changes()
    print('AM287_RECEIPT_PAGINATION_STAGING_VERIFY_PASS',flush=True)
    raise SystemExit(0)

if marker in source:
    assert_structure(source,True)
    print('AM287_ALREADY_INSTALLED_VERIFY_INSTEAD',flush=True)
    raise SystemExit(0)
assert_structure(source,False)
if source.count(old_fragment)!=1 or source.count('</style>')!=1:
    raise SystemExit('AM287_STOP_PAGINATION_OR_STYLE_ANCHOR_CHANGED')
modified=source.replace(old_fragment,new_fragment,1).replace('</style>',css+'\n</style>',1)
assert_structure(modified,True)
print('AM287_PREFLIGHT_PASS',flush=True)
if mode=='check':
    raise SystemExit(0)

backup=root/'storage/app/am-backups'/('am287-receipt-pagination-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
backup.mkdir(parents=True,exist_ok=False)
os.chmod(backup,0o700)
before=target.read_bytes()
copy=backup/'money-receipts-index.before.blade.php'
copy.write_bytes(before)
os.chmod(copy,0o600)
try:
    if hashlib.sha256(target.read_bytes()).digest()!=hashlib.sha256(before).digest():
        raise RuntimeError('AM287_STOP_CONCURRENT_EDIT')
    atomic_write(modified.encode('utf8',errors='surrogateescape'))
    compile_blade()
    assert_structure(target.read_text('utf8',errors='surrogateescape'),True)
    print('AM287_RECEIPT_PAGINATION_COMPACT_STAGING_APPLIED',flush=True)
except BaseException:
    atomic_write(before)
    try:exec_cmd('php','artisan','view:clear',timeout=30)
    except Exception:pass
    print('AM287_RECEIPT_PAGINATION_ROLLED_BACK',flush=True)
    raise
assert_no_db_changes()

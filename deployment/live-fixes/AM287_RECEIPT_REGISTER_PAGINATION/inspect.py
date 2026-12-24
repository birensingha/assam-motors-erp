#!/usr/bin/env python3
"""AM287: inspect register template / pagination styling, read-only, no personal receipt data."""
from pathlib import Path
import re,sys
if len(sys.argv)!=2:raise SystemExit('Usage: inspect.py STAGING_ERP_ROOT')
root=Path(sys.argv[1]).expanduser().resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM287_STOP_NOT_STAGING_ERP')
view_root=root/'resources/views'
possible=[
    'money-receipts/index.blade.php','money-receipts/register.blade.php',
    'money-receipts/list.blade.php','dashboard/money-receipts.blade.php',
]
for name in possible:
    p=view_root/name
    print('CANDIDATE',name,'PRESENT',p.is_file())
    if not p.is_file():continue
    lines=p.read_text('utf-8','replace').splitlines()
    patterns=r'\blinks\s*\(|pagination|Previous|Next|<svg|</svg|\.register|\.p58|@extends|@section|<style|</style|<nav|</nav'
    hit=[n for n,l in enumerate(lines) if re.search(patterns,l,re.I)]
    print('VIEW_LINE_COUNT',len(lines),'HITS',len(hit))
    for n in hit[:65]:
        l=lines[n].strip()
        if len(l)>320 or re.search(r'password|token|secret|authorization|API_KEY|DB_',l,re.I):continue
        print('VIEW_MATCH',n+1,l[:320])
layouts=[view_root/'layouts/erp.blade.php',view_root/'layouts/app.blade.php']
for layout in layouts:
    print('LAYOUT',layout.relative_to(root),'PRESENT',layout.is_file())
    if not layout.is_file():continue
    lines=layout.read_text('utf-8','replace').splitlines()
    hits=[(n+1,l.strip()[:250]) for n,l in enumerate(lines) if re.search(r'svg|pagination|\.w-5|\.h-5|@vite|bootstrap|tailwind|<style',l,re.I)]
    for n,v in hits[:35]:
        if not re.search(r'password|token|secret|authorization',v,re.I):print('LAYOUT_MATCH',n,v)
for p in sorted((view_root/'vendor/pagination').glob('*.blade.php')) if (view_root/'vendor/pagination').is_dir() else []:
    print('PAGINATION_OVERRIDE',p.name,'SIZE',p.stat().st_size)
print('AM287_PAGINATION_READONLY_INSPECTION_PASS')

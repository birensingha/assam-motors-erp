#!/usr/bin/env python3
"""AM247 read-only service mapping audit. Never prints credentials or customer records."""
from pathlib import Path
import re
import sys
if len(sys.argv) != 2: raise SystemExit("Usage: audit.py STAGING_ERP_ROOT")
root = Path(sys.argv[1]).expanduser().resolve()
if root.name != 'assam-erp-staging' or not (root / 'artisan').is_file():
    raise SystemExit("AM247_STOP_NOT_STAGING")
public = root / 'public/legacy'
served = root.parent / 'public_html/staging/legacy'
redact = re.compile(r'password|secret|bearer|authorization|credentials|token|api.?key|db_|session|csrf', re.I)
terms = re.compile(r'PDI|inspection|service|detail|price|₹|offer|wash|repair|regeneration|diagnos|tyre|battery|air.?cond|button|book', re.I)
for folder in (public, served):
    print("SITE", "APP_LEGACY" if folder == public else "STAGING_WEBROOT")
    for name in ('index.html','script.js','api/get-services.php','api/service-create.php'):
        target = folder / name
        if not target.is_file():
            print("MISSING", name)
            continue
        found = 0
        for n,line in enumerate(target.read_text(errors='replace').splitlines(),1):
            if not terms.search(line) or redact.search(line):
                continue
            if len(line)>320: continue
            clean = re.sub(r'\b[\w.+-]+@[\w.-]+\.\w+\b','[EMAIL]',line.strip())
            print(name, n, clean[:320])
            found += 1
            if found>=25: break
        print("MATCH_COUNT_SHOWN", name, found)
print("AM247_READONLY_MAPPING_COMPLETE")

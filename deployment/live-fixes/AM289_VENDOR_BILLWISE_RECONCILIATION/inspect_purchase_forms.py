#!/usr/bin/env python3
"""Read-only source scan for Parts and OSL Purchase form/controller save hooks."""
from pathlib import Path
import re,sys
root=Path(sys.argv[1]).expanduser().resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit("AM290_STOP_NOT_STAGING")
base=root/'resources/views'
for p in base.rglob('*.blade.php'):
    x=p.relative_to(root).as_posix()
    if not any(t in x.lower() for t in ('purchase','osl','parts')):continue
    s=p.read_text(errors='replace')
    if not re.search('Vendor|Purchase|Supplier|OSL',s,re.I):continue
    lines=s.splitlines()
    print('VIEW',x,'LINES',len(lines))
    pats=r'<form|</form|@csrf|method=|action=|route\(|Save Purchase|Purchase Entry|Add Purchase|Purchase Bill|grand_total|supplier|payment_mode|payment_amount|purchaseItem'
    match=[i for i,l in enumerate(lines) if re.search(pats,l,re.I)]
    for i in match[:35]:
        v=lines[i].strip()
        if len(v)>320: v=v[:320]
        if re.search('token|secret|password',v,re.I):continue
        print(' VIEW_LINE',i+1,v)
base=root/'app/Http/Controllers'
for p in base.rglob('*.php'):
    x=p.relative_to(root).as_posix()
    if not any(t in x.lower() for t in ('purchase','osl','payment','vendor')):continue
    s=p.read_text(errors='replace');lines=s.splitlines()
    pat=r'function (store|save|create|update|index|ledger)|DB::transaction|insertGetId|DB::table|workshop_payment_vouchers|workshop_payment_allocations|create.*purchase|payment_against'
    matches=[i for i,l in enumerate(lines) if re.search(pat,l,re.I)]
    if not matches:continue
    print('CONTROLLER',x,'LINES',len(lines),'HITS',len(matches))
    for i in matches[:55]:
        v=lines[i].strip()
        if len(v)>300:v=v[:300]
        if re.search('secret|password|token',v,re.I):continue
        print(' PHP_LINE',i+1,v)
print('AM290_READ_ONLY_PURCHASE_FORM_SOURCE_INSPECTION_COMPLETE')

#!/usr/bin/env python3
"""Read-only audit of production assammotors.com site files and existing ERP PDI rate.
Prints no credentials, tokens, customer records or unredacted private file contents.
"""
from pathlib import Path
import hashlib, json, re, sys
if len(sys.argv)!=2:raise SystemExit("Usage: production_audit.py STAGING_ROOT")
root=Path(sys.argv[1]).expanduser().resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file(): raise SystemExit("BAD_ERP_ROOT")
domain=root.parent
public=domain/"public_html"
if not public.is_dir():raise SystemExit("NO_PRODUCTION_PUBLIC_DIR")
candidates=[
"index.html","script.js","api/service-create.php","api/pdi-create-booking.php","api/pdi-price.php","api/website-services.php",
"staging/legacy/index.html","staging/legacy/script.js","staging/legacy/api/pdi-price.php",
]
sensitive=re.compile(r"password|passwd|secret|token|api.?key|bearer|auth(orization)?|csrf|session|credential|private.?key|db_|database|key_id|salt|mysqli|PDO",re.I)
for rel in candidates:
 p=public/rel
 if not p.is_file():
  print("FILE",rel,"MISSING");continue
 data=p.read_bytes()
 print("FILE",rel,"SIZE",len(data),"SHA16",hashlib.sha256(data).hexdigest()[:16])
 if rel in ("index.html","script.js","api/service-create.php","api/pdi-create-booking.php"):
  matches=[]
  for n,line in enumerate(data.decode("utf-8","replace").splitlines(),1):
   if re.search(r"pdi|1,125|1125|1,500|1500|book.*service|pdi.*price|create.*booking",line,re.I) and not sensitive.search(line):
    matches.append((n,line.strip()[:260]))
  for n,line in matches[:50]:print("MATCH",rel,n,json.dumps(line,ensure_ascii=False))
  print("TOTAL_MATCHES",rel,len(matches))
setting=root/"storage/app/website-pdi-pricing.json"
if setting.is_file():
 d=json.loads(setting.read_text())
 print("ERP_PDI_SETTINGS",json.dumps({k:d.get(k) for k in ("regular_paise","discount_bps","offer_enabled","payable_paise","revision")},sort_keys=True))
else:print("ERP_PDI_SETTINGS_MISSING")
print("PRODUCTION_PDI_AUDIT_COMPLETE_NO_WRITES")

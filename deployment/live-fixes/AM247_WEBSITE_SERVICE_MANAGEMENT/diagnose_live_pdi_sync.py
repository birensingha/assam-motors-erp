#!/usr/bin/env python3
"""Read-only PDI pricing-source alignment check, never prints secrets/customer data.
Usage: python3 diagnose_live_pdi_sync.py STAGING_ERP_ROOT
"""
from pathlib import Path
import datetime,json,subprocess,sys
if len(sys.argv)!=2:raise SystemExit("Usage: diagnose_live_pdi_sync.py STAGING_ERP_ROOT")
root=Path(sys.argv[1]).expanduser().resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():
    raise SystemExit("PDI_DIAG_STOP_NOT_STAGING_ERP")
domain=root.parent
def values(d):
    if not isinstance(d,dict):return {"error":"not object"}
    return {k:d.get(k) for k in ("regular_paise","discount_bps","offer_enabled","payable_paise","revision","updated_at")}
def rate_at(directory):
    path=directory/"storage/app/website-pdi-pricing.json"
    if not path.is_file():return {"exists":False}
    try:return {"exists":True,**values(json.loads(path.read_text())),"modified_utc":datetime.datetime.fromtimestamp(path.stat().st_mtime,datetime.timezone.utc).isoformat()}
    except Exception as e:return {"exists":True,"error":type(e).__name__}
candidates=[root]
for item in domain.iterdir():
    if item.is_dir() and not item.is_symlink() and item!=root and (item/"artisan").is_file():
        candidates.append(item)
for item in candidates:
    print("ERP_PRICE_SOURCE",item.name,json.dumps(rate_at(item),ensure_ascii=False,sort_keys=True),flush=True)
for url in ("https://assammotors.com/api/pdi-price.php",
            "https://staging.assammotors.com/legacy/api/pdi-price.php",
            "https://assammotors.com/api/website-services.php"):
    p=subprocess.run(["curl","-sSL","--max-time","18","-w","\\n%{http_code}",url],capture_output=True,text=True,timeout=24)
    body,sep,status=p.stdout.rpartition("\n")
    output={"url":url,"http_code":status.strip(),"curl_exit":p.returncode}
    try:
        data=json.loads(body)
        if "services" in data:
            record=next((x for x in data["services"] if x.get("service_key")=="pdi"),{})
            output["pdi_catalog"]=values(record)
        else:output.update(values(data))
    except Exception:output["json_error"]=True
    print("PUBLIC_PDI_ENDPOINT",json.dumps(output,ensure_ascii=False,sort_keys=True),flush=True)
print("READ_ONLY_PDI_SYNC_DIAGNOSTIC_PASS")

#!/usr/bin/env python3
"""AM247: guarded production presentation for published website service cards.
Usage: python3 deploy_production_service_cards.py check|apply|verify STAGING_ERP_ROOT
No changes to bookings, prices, DB, checkout, ERP, PDI.
"""
from pathlib import Path
import datetime,os,subprocess,sys,tempfile
if len(sys.argv)!=3 or sys.argv[1] not in ("check","apply","verify"):
    raise SystemExit("Usage: deploy_production_service_cards.py check|apply|verify STAGING_ROOT")
mode=sys.argv[1];root=Path(sys.argv[2]).expanduser().resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():
    raise SystemExit("AM247_CARDS_STOP_NOT_ERP_ROOT")
public=root.parent/"public_html"
html=public/"index.html";addon=public/"website-services-live.js"
here=Path(__file__).resolve().parent
marker="AM247_PRODUCTION_SERVICE_CARDS_V2"
previous="website-services-live.js?v=am247-production-service-master-v1"
updated="website-services-live.js?v=am247-production-service-master-v2"
def run(args,timeout=30):
    return subprocess.run(args,text=True,capture_output=True,timeout=timeout)
def verify():
    if not addon.is_file() or "function renderPublicCards" not in addon.read_text():
        raise RuntimeError("AM247_CARDS_STOP_SOURCE_NOT_INSTALLED")
    if updated not in html.read_text():
        raise RuntimeError("AM247_CARDS_STOP_HTML_NOT_UPDATED")
    a=run(["curl","-fsSL","--max-time","18","https://assammotors.com/?am247_verify_cards=2"],timeout=23)
    if a.returncode or updated not in a.stdout:
        raise RuntimeError("AM247_CARDS_STOP_HTTP_HOME_NOT_UPDATED")
    b=run(["curl","-fsSL","--max-time","18","https://assammotors.com/"+updated],timeout=23)
    if b.returncode or "function renderPublicCards" not in b.stdout:
        raise RuntimeError("AM247_CARDS_STOP_HTTP_ADDON_NOT_UPDATED")
    print("AM247_PRODUCTION_SERVICE_CARDS_HTTP_PASS",flush=True)
if mode=="verify":
    verify();sys.exit(0)
if any(p.is_symlink() or not p.is_file() for p in (html,addon)):
    raise SystemExit("AM247_CARDS_STOP_MISSING_SOURCE_OR_SYMLINK")
basehtml=html.read_text(encoding="utf8",errors="surrogateescape")
basejs=addon.read_text(encoding="utf8",errors="surrogateescape")
if basehtml.count(previous)!=1 or marker in basehtml or "function renderPublicCards" in basejs:
    raise SystemExit("AM247_CARDS_STOP_CHANGED_SOURCE_REVIEW_REQUIRED")
if "AM247_PRODUCTION_BOOKING_CATALOG_V1" not in basehtml or "AM247_PRODUCTION_BOOKING_CATALOG_V1" not in basejs:
    raise SystemExit("AM247_CARDS_STOP_BOOKING_INTEGRATION_MISSING")
candidate_html=basehtml.replace(previous,updated,1).replace("<!-- AM247_PRODUCTION_BOOKING_CATALOG_V1 -->",
    "<!-- AM247_PRODUCTION_BOOKING_CATALOG_V1 -->\n<!-- "+marker+" -->",1)
candidate_js=(here/"website-services-live.js").read_text()+"\n// AM247_PRODUCTION_BOOKING_CATALOG_V1\n// "+marker+"\n"
with tempfile.TemporaryDirectory(prefix="am247-cards-") as temp:
    p=Path(temp)/"website-services-live.js";p.write_text(candidate_js)
    x=run(["node","--check",str(p)])
    if x.returncode:raise SystemExit("AM247_CARDS_STOP_NODE_LINT "+x.stderr[-220:])
print("AM247_CARDS_PREFLIGHT_PASS",flush=True)
if mode=="check":sys.exit(0)
backup=root/"storage/app/am-backups"/("am247-production-cards-"+datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ"))
backup.mkdir(parents=True,exist_ok=False);os.chmod(backup,0o700)
orig={html:html.read_bytes(),addon:addon.read_bytes()}
for p,data in orig.items():
    target=backup/("original-"+p.name+".bak");target.write_bytes(data);os.chmod(target,0o600)
def put(p,text):
    with tempfile.NamedTemporaryFile("w",dir=p.parent,delete=False,encoding="utf8",errors="surrogateescape") as f:
        f.write(text);temporary=Path(f.name)
    os.chmod(temporary,p.stat().st_mode & 0o777)
    os.replace(temporary,p)
try:
    if html.read_text()!=basehtml or addon.read_text()!=basejs:
        raise RuntimeError("AM247_CARDS_STOP_CONCURRENT_EDIT")
    put(addon,candidate_js)
    put(html,candidate_html)
    verify()
except BaseException:
    for p,data in orig.items():
        with tempfile.NamedTemporaryFile(dir=p.parent,delete=False) as f:
            f.write(data);tmp=Path(f.name)
        os.chmod(tmp,0o644);os.replace(tmp,p)
    print("AM247_CARDS_ROLLBACK",flush=True)
    raise
print("AM247_PRODUCTION_CARDS_DEPLOY_SUCCESS",backup.name,flush=True)

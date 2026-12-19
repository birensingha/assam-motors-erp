#!/usr/bin/env python3
"""AM247 Production PDI only — guarded, reversible update of assammotors.com.
Usage: python3 deploy_production_pdi.py check|apply|verify STAGING_ERP_ROOT
The ERP's existing PDI configuration is the authoritative pricing source.
Never modifies the ERP price, historic bookings, database tables or the staging site.
"""
from pathlib import Path
import datetime,hashlib,json,os,re,shutil,subprocess,sys,tempfile
if len(sys.argv)!=3 or sys.argv[1] not in ("check","apply","verify"):
    raise SystemExit("Usage: deploy_production_pdi.py check|apply|verify STAGING_ERP_ROOT")
mode=sys.argv[1]
root=Path(sys.argv[2]).expanduser().resolve()
here=Path(__file__).resolve().parent
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():
    raise SystemExit("PDI_PROD_STOP_WRONG_ERP_ROOT")
helper=root/"app/Support/WebsitePdiPricing.php"
if not helper.is_file():
    raise SystemExit("PDI_PROD_STOP_ERP_PDI_SOURCE_MISSING")
public=root.parent/"public_html"
if not public.is_dir() or public.is_symlink():
    raise SystemExit("PDI_PROD_STOP_PUBLIC_DIR")
marker="AM_PDI_PRODUCTION_ERP_SYNC_20261220"
targets={
    "index":public/"index.html",
    "script":public/"script.js",
    "service":public/"api/service-create.php",
    "direct":public/"api/pdi-create-booking.php",
    "endpoint":public/"api/pdi-price.php",
}
expect={
    "index":"a04dfc48e6b6d2d3",
    "script":"01f5a137519fd719",
    "service":"65c851fadcfc5c3e",
    "direct":"3d262af475dad76e",
}
def hash16(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()[:16]
def run(args,timeout=40):
    return subprocess.run(args,capture_output=True,text=True,timeout=timeout)
def once(s,needle,replacement,label):
    if s.count(needle)!=1:
        raise RuntimeError("PDI_PROD_STOP_SOURCE_DRIFT "+label+" occurrences="+str(s.count(needle)))
    return s.replace(needle,replacement,1)
def get_original():
    current={}
    for label,target in targets.items():
        if target.is_symlink():raise SystemExit("PDI_PROD_STOP_SYMLINK "+label)
        if label=="endpoint":
            if target.exists():raise SystemExit("PDI_PROD_STOP_EXISTING_ENDPOINT_REVIEW")
            continue
        if not target.is_file():raise SystemExit("PDI_PROD_STOP_MISSING "+label)
        if hash16(target)!=expect[label]:
            raise SystemExit("PDI_PROD_STOP_SOURCE_HASH_CHANGED "+label+" hash="+hash16(target))
        current[label]=target.read_text(encoding="utf8",errors="surrogateescape")
        if marker in current[label]:raise SystemExit("PDI_PROD_STOP_PARTIAL_INSTALL "+label)
    return current
def make_patches():
    cur=get_original()
    files={}
    html=cur["index"]
    html=once(html,"Assam Motors — PDI @ ₹1,125 (25% OFF) |","Assam Motors — PDI |","title")
    html=once(html,"Car Pre-Delivery Inspection (PDI) @ ₹1,125 (25% OFF).",
        "Car Pre-Delivery Inspection (PDI).","description")
    html=once(html,'<span class="pdi-topbar-price">₹1,125 <span class="old">₹1,500</span></span>',
        '<span class="pdi-topbar-price">Loading PDI price…</span>',"topbar")
    html=once(html,'class="pdi-topbar-btn" onclick=','class="pdi-topbar-btn" disabled onclick=',"topbar button")
    html=once(html,'<div class="pdi-banner">','<div class="pdi-banner" data-pdi-offer="0" data-pdi-ribbon="">',"banner")
    html=once(html,'<span class="pdi-price-new">₹1,125</span>',
        '<span class="pdi-price-new">Loading PDI price…</span>',"price new")
    html=once(html,'<span class="pdi-price-old">₹1,500</span>',
        '<span class="pdi-price-old" style="display:none"></span>',"price old")
    html=once(html,'<span class="pdi-price-save">SAVE 25%</span>',
        '<span class="pdi-price-save" style="display:none"></span>',"discount")
    html=once(html,'<span class="pdi-topbar-badge">',
        '<span class="pdi-topbar-badge" style="display:none">',"topbar badge")
    html=once(html,'<button class="pdi-btn" onclick="openPdiModal()">Book PDI @ ₹1,125 →</button>',
        '<button class="pdi-btn" disabled onclick="openPdiModal()">Loading PDI price…</button>',"PDI booking button")
    script_tag=re.search(r'<script\s+src="script\.js\?v=[^"]+"\s+defer></script>',html)
    if not script_tag:raise RuntimeError("PDI_PROD_STOP_SCRIPT_TAG_NOT_FOUND")
    html=once(html,script_tag.group(0),
        '<script src="script.js?v=am247-production-pdi-20261220" defer></script>',"cache bust")
    # Remove any hardcoded 25%-off pseudo-element until the live PDI API returns.
    css="""
.pdi-banner[data-pdi-offer="0"]::before,
.pdi-banner[data-pdi-offer="0"]::after{display:none!important}
.pdi-banner[data-pdi-offer="1"]::before,
.pdi-banner[data-pdi-offer="1"]::after{content:attr(data-pdi-ribbon)!important}
"""
    html=once(html,"</head>",f"<!-- {marker} --><style>{css}</style></head>","HTML marker")
    files["index"]=html

    js=cur["script"]
    client=(here.parent.parent/"WEBSITE_PDI_PRICE/pdi-pricing-client.js")
    if not client.is_file():raise RuntimeError("PDI_PROD_STOP_PDI_CLIENT_SOURCE_MISSING")
    client_text=client.read_text()
    client_text=once(client_text,
        "amPdiRate=rate; PDI_PRICE=rate?rate.payable_paise/100:null;",
        "amPdiRate=rate; PDI_PRICE=rate?rate.payable_paise/100:null; PDI_ORIGINAL=rate?rate.regular_paise/100:null;",
        "dynamic original")
    js=once(js,"const PDI_PRICE = 1125;",client_text,"constant price")
    js=once(js,"const PDI_ORIGINAL = 1500;","let PDI_ORIGINAL = null;","original constant")
    js=once(js,"'150+ point inspection — ₹1,125'",
        "('150+ point inspection — '+amPdiPriceText())","booking subtitle")
    js=once(js,"'<span>Pre-Delivery Inspection (PDI)</span><strong>₹1,125</strong>'",
        "('<span>Pre-Delivery Inspection (PDI)</span><strong>'+amPdiPriceText()+'</strong>')","payment summary")
    js=once(js,"function openPdiModal(){openBookingModal('Pre-Delivery Inspection (PDI)');}",
        "async function openPdiModal(){if(!await amLoadPdiRate())return showToast('PDI price unavailable. Please try again.');openBookingModal('Pre-Delivery Inspection (PDI)');}",
        "openPdiModal")
    if len(re.findall(r'function\s+bookingPayload\s*\(\s*\)\s*\{',js))!=1:
        raise RuntimeError("PDI_PROD_STOP_BOOKING_PAYLOAD_DRIFT")
    js=re.sub(r'function\s+bookingPayload\s*\(\s*\)\s*\{','function amOriginalBookingPayload(){',js,count=1)
    js+="\n// "+marker+"\nfunction bookingPayload(){const v=amOriginalBookingPayload();if(isPdiSelected()&&amPdiRate)v.pdi_quote_paise=amPdiRate.payable_paise;return v;}\n"
    if len(re.findall(r'async\s+function\s+createUnifiedServiceBooking\s*\(\s*\)\s*\{',js))!=1:
        raise RuntimeError("PDI_PROD_STOP_CREATE_BOOKING_DRIFT")
    js=re.sub(r'async\s+function\s+createUnifiedServiceBooking\s*\(\s*\)\s*\{',
      """async function createUnifiedServiceBooking(){
      if(isPdiSelected()){
        const previous=amPdiRate?.payable_paise;
        const latest=await amLoadPdiRate();
        if(!latest)return showToast('PDI price unavailable. Please try again.');
        if(previous!==latest.payable_paise)return showToast('PDI price updated. Please review the amount and continue.');
      }""",js,count=1)
    files["script"]=js

    required='require_once '+json.dumps(str(helper))+"; // "+marker
    service=cur["service"]
    service=once(service,"require_once __DIR__ . '/service-session.php';",
        "require_once __DIR__ . '/service-session.php';\n"+required,"service helper")
    service=once(service,"$amount=$isPdi?1125.00:0.00;",r"""$amount=0.00;
if($isPdi){
  $quote=filter_var($i['pdi_quote_paise']??null,FILTER_VALIDATE_INT);
  if($quote===false||$quote<1)sendJson(['error'=>'Please refresh the booking page to confirm the current PDI price.'],409);
  try{$amount=\App\Support\WebsitePdiPricing::forApp()->bookingAmount((int)$quote);}
  catch(\DomainException $e){sendJson(['error'=>$e->getMessage()],409);}
  catch(\Throwable $e){sendJson(['error'=>'PDI pricing is temporarily unavailable. Please try again.'],503);}
}""","unified amount")
    files["service"]=service
    direct=cur["direct"]
    direct=once(direct,"require_once 'config.php';",
        "require_once 'config.php';\n"+required,"direct helper")
    direct=once(direct,"1125.00",r"\App\Support\WebsitePdiPricing::forApp()->bookingAmount()","direct amount")
    files["direct"]=direct
    files["endpoint"]=r"""<?php
declare(strict_types=1);
"""+required+r"""
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){
    http_response_code(405);echo '{"error":"Method not allowed"}';exit;
}
try{echo json_encode(\App\Support\WebsitePdiPricing::forApp()->publicRate(),JSON_THROW_ON_ERROR);}
catch(\Throwable $e){error_log('AM247 PDI production price error: '.get_class($e));
    http_response_code(503);echo '{"error":"PDI price unavailable"}';}
"""
    with tempfile.TemporaryDirectory(prefix="am247-prod-pdi-") as d:
        for label,txt in files.items():
            t=Path(d)/(label+(".js" if label=="script" else ".html" if label=="index" else ".php"))
            t.write_text(txt,encoding="utf8",errors="surrogateescape")
            if label=="script" and shutil.which("node"):
                proc=run(["node","--check",str(t)])
                if proc.returncode:raise RuntimeError("PDI_PROD_STOP_JS_LINT_FAILED "+proc.stderr[-400:])
            if label in ("service","direct","endpoint"):
                proc=run(["php","-l",str(t)])
                if proc.returncode:raise RuntimeError("PDI_PROD_STOP_PHP_LINT_FAILED "+label+" "+proc.stderr[-400:])
    return files

def verify():
    for label,target in targets.items():
        if not target.is_file() or marker not in target.read_text(errors="replace"):
            raise RuntimeError("PDI_PROD_STOP_VERIFY_MARKER "+label)
    s=targets["service"].read_text()
    if "$amount=$isPdi?1125.00:0.00" in s:
        raise RuntimeError("PDI_PROD_STOP_OLD_UNIFIED_BOOKING_PRICE")
    if "1125.00" in targets["direct"].read_text():
        raise RuntimeError("PDI_PROD_STOP_OLD_DIRECT_BOOKING_PRICE")
    probe=run(["php",str(targets["endpoint"])],timeout=20)
    if probe.returncode:raise RuntimeError("PDI_PROD_STOP_ENDPOINT_PHP_FAILED")
    rate=json.loads(probe.stdout)
    if not all(type(rate.get(k)) is int for k in ("regular_paise","discount_bps","payable_paise")):
        raise RuntimeError("PDI_PROD_STOP_ENDPOINT_INVALID_JSON")
    print("PDI_PRODUCTION_CLI_ENDPOINT_PASS",rate["regular_paise"],rate["discount_bps"],rate["payable_paise"],flush=True)
    # Request the actual public host when DNS/network permits.
    probe=run(["curl","-fsSL","--max-time","18","-H","Cache-Control: no-cache",
                "https://assammotors.com/api/pdi-price.php"],timeout=24)
    if probe.returncode:
        raise RuntimeError("PDI_PROD_STOP_PUBLIC_HTTP_ENDPOINT_NOT_VERIFIED "+probe.stderr[-120:])
    served=json.loads(probe.stdout)
    if served.get("payable_paise")!=rate["payable_paise"]:
        raise RuntimeError("PDI_PROD_STOP_PUBLIC_HTTP_RATE_MISMATCH")
    print("PDI_PRODUCTION_PUBLIC_HTTP_ENDPOINT_PASS",served["payable_paise"],flush=True)
    return rate

if mode=="verify":
    verify();print("PDI_PRODUCTION_VERIFIED_NO_BOOKING_CREATED");sys.exit(0)
patches=make_patches()
print("PDI_PRODUCTION_PREFLIGHT_PASS","EXPECTED_AMOUNT",json.loads((root/"storage/app/website-pdi-pricing.json").read_text()).get("payable_paise"),flush=True)
if mode=="check":sys.exit(0)
backup=root/"storage/app/am-backups"/("am247-production-pdi-"+datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ"))
backup.mkdir(parents=True,exist_ok=False);os.chmod(backup,0o700)
old={label:(target.read_bytes() if target.exists() else None) for label,target in targets.items()}
for label,data in old.items():
    if data is not None:
        f=backup/("original-"+label+".bak")
        f.write_bytes(data);os.chmod(f,0o600)
def write(target,data):
    with tempfile.NamedTemporaryFile("w",dir=target.parent,encoding="utf8",errors="surrogateescape",delete=False) as f:
        f.write(data); temp=Path(f.name)
    os.chmod(temp,(target.stat().st_mode&0o777) if target.exists() else 0o644)
    os.replace(temp,target)
try:
    # Endpoint, backend quote verification and front-end: never publish visible price
    # without first having the authoritative backend in place.
    for label in ("endpoint","service","direct","script","index"):
        if old[label] is not None and hashlib.sha256(targets[label].read_bytes()).digest()!=hashlib.sha256(old[label]).digest():
            raise RuntimeError("PDI_PROD_STOP_CONCURRENT_CHANGE "+label)
        write(targets[label],patches[label])
    verify()
except BaseException:
    for label,target in targets.items():
        if old[label] is None:target.unlink(missing_ok=True)
        else:
            with tempfile.NamedTemporaryFile(dir=target.parent,delete=False) as f:
                f.write(old[label]);tmp=f.name
            os.chmod(tmp,0o644);os.replace(tmp,target)
    print("PDI_PRODUCTION_ROLLED_BACK",flush=True)
    raise
print("PDI_PRODUCTION_DEPLOY_SUCCESS_BACKUP",backup.name,flush=True)

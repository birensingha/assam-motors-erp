#!/usr/bin/env python3
"""Guarded production API for ERP-managed public website services.
Usage: python3 deploy_production_catalog_api.py check|apply|verify STAGING_ERP_ROOT
No customer, order, payment or database writes. Does not change homepage.
"""
from pathlib import Path
import json,os,subprocess,sys,tempfile
if len(sys.argv)!=3 or sys.argv[1] not in ("check","apply","verify"):
    raise SystemExit("Usage: deploy_production_catalog_api.py check|apply|verify STAGING_ROOT")
mode=sys.argv[1];root=Path(sys.argv[2]).expanduser().resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():
    raise SystemExit("AM247_STOP_NOT_STAGING_ERP")
if not all((root/p).is_file() for p in ("app/Support/WebsiteServiceCatalog.php","app/Support/WebsitePdiPricing.php")):
    raise SystemExit("AM247_STOP_ERP_CATALOG_MISSING")
public=root.parent/"public_html"
if not public.is_dir():raise SystemExit("AM247_STOP_PUBLIC_ROOT_MISSING")
target=public/"api/website-services.php"
marker="AM247_PRODUCTION_WEBSITE_SERVICE_CATALOG_V1"
src=r"""<?php
// AM247_PRODUCTION_WEBSITE_SERVICE_CATALOG_V1
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo '{"error":"Method not allowed"}';
    exit;
}
$root = """+json.dumps(str(root))+r""";
try {
    require $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    echo json_encode(['version'=>1,
        'services'=>\App\Support\WebsiteServiceCatalog::publicServices()], JSON_THROW_ON_ERROR);
} catch (\Throwable $e) {
    error_log('AM247 production public catalog error: '.get_class($e));
    http_response_code(503);
    echo '{"error":"Service price temporarily unavailable"}';
}
"""
def run(args, timeout=30):
    return subprocess.run(args,text=True,capture_output=True,timeout=timeout)
def verify():
    if not target.is_file() or marker not in target.read_text():
        raise RuntimeError("AM247_STOP_API_NOT_INSTALLED")
    a=run(["php",str(target)])
    if a.returncode:raise RuntimeError("AM247_STOP_PHP_API_FAILED")
    b=run(["curl","-fsSL","--max-time","18","-H","Cache-Control: no-cache",
           "https://assammotors.com/api/website-services.php"],timeout=23)
    if b.returncode:raise RuntimeError("AM247_STOP_PRODUCTION_HTTP_CATALOG_FAILED "+b.stderr[-160:])
    for label,data in [("cli",a.stdout),("public_http",b.stdout)]:
        parsed=json.loads(data)
        if not isinstance(parsed.get("services"),list) or not any(s.get("service_key")=="pdi" for s in parsed["services"]):
            raise RuntimeError("AM247_STOP_PDI_BRIDGE_MISSING "+label)
        if any("admin_id" in s or "history" in s for s in parsed["services"]):
            raise RuntimeError("AM247_STOP_PRIVATE_DATA_EXPOSED "+label)
        print("AM247_PRODUCTION_API_PASS",label,len(parsed["services"]),
              next(s["payable_paise"] for s in parsed["services"] if s["service_key"]=="pdi"),flush=True)
if mode=="verify":
    verify();sys.exit(0)
if target.is_symlink():raise SystemExit("AM247_STOP_TARGET_SYMLINK")
if target.exists():raise SystemExit("AM247_STOP_CATALOG_TARGET_ALREADY_PRESENT_REVIEW_REQUIRED")
with tempfile.TemporaryDirectory(prefix="am247-prod-catalog-") as d:
    candidate=Path(d)/"website-services.php";candidate.write_text(src)
    result=run(["php","-l",str(candidate)])
    if result.returncode:raise SystemExit("AM247_STOP_PHP_LINT "+result.stderr[-250:])
print("AM247_PRODUCTION_API_PREFLIGHT_PASS")
if mode=="check":sys.exit(0)
with tempfile.NamedTemporaryFile("w",dir=target.parent,delete=False) as f:
    f.write(src);tmp=Path(f.name)
os.chmod(tmp,0o644)
try:
    os.replace(tmp,target)
    verify()
except BaseException:
    target.unlink(missing_ok=True)
    print("AM247_PRODUCTION_API_ROLLBACK",flush=True)
    raise
print("AM247_PRODUCTION_API_DEPLOY_SUCCESS")

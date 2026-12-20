#!/usr/bin/env python3
"""AM247 homepage service buttons: staging ERP migration + catalog + admin page + import.
Usage: python3 upgrade_services_banner_v3.py check|apply|verify STAGING_ERP_ROOT
No production HTML/JS writes; public website reads ERP-managed catalog.
"""
from pathlib import Path
import datetime,json,os,shutil,subprocess,sys,tempfile,hashlib
if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','verify'):
    raise SystemExit('Usage: upgrade_services_banner_v3.py check|apply|verify STAGING_ERP_ROOT')
mode=sys.argv[1]
root=Path(sys.argv[2]).expanduser().resolve()
here=Path(__file__).resolve().parent
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM247_BANNER_STOP_NOT_STAGING_ERP')
files=[
    ('files/app/Support/WebsiteServiceCatalog.php','app/Support/WebsiteServiceCatalog.php'),
    ('files/app/Http/Controllers/Web/AdminWebsiteServiceController.php','app/Http/Controllers/Web/AdminWebsiteServiceController.php'),
    ('files/resources/views/dashboard/website-services.blade.php','resources/views/dashboard/website-services.blade.php')
]
migration='database/migrations/2026_12_20_030000_add_website_service_homepage_banner_flag.php'
importer=here/'import_workshop_banner.php'
def run(args,timeout=90):
    return subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=timeout)
def schema_check():
    query="require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();if(!\\Illuminate\\Support\\Facades\\Schema::hasColumn('website_services','show_in_banner'))exit(8);echo 'BANNER_SCHEMA_OK';"
    r=run(['php','-r',query])
    return r.returncode==0 and 'BANNER_SCHEMA_OK' in r.stdout
def verify():
    if not schema_check():raise RuntimeError('AM247_BANNER_STOP_SCHEMA_MISSING')
    for _,dest in files:
        target=root/dest
        if not target.is_file() or 'show_in_banner' not in target.read_text():
            raise RuntimeError('AM247_BANNER_STOP_TARGET_NOT_UPDATED '+dest)
    q="require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();$s=\\App\\Support\\WebsiteServiceCatalog::publicServices();$keys=[];foreach($s as $x){if(!empty($x['show_in_banner']))$keys[]=$x['service_key'];}sort($keys);$want=['ac-service','diagnostics','general-service','repair-replacement','wheel-alignment'];sort($want);if($keys!==$want)exit(9);echo 'AM247_BANNER_FIVE_API_KEYS_PASS';"
    r=run(['php','-r',q],timeout=60)
    if r.returncode or 'AM247_BANNER_FIVE_API_KEYS_PASS' not in r.stdout:
        raise RuntimeError('AM247_BANNER_STOP_PUBLIC_API_CONTENT '+r.stderr[-250:]+r.stdout[-250:])
    print('AM247_BANNER_ERP_SCHEMA_AND_FIVE_FEATURED_SERVICES_PASS',flush=True)
if mode=='verify':verify();sys.exit(0)
for src,dest in files:
    local=here/src
    target=root/dest
    if not local.is_file() or not target.is_file() or target.is_symlink():
        raise SystemExit('AM247_BANNER_STOP_MISSING_PACKAGE_OR_TARGET '+dest)
    existing=target.read_text()
    if 'show_in_banner' in existing or 'WebsiteServiceCatalog' not in existing and dest.endswith('WebsiteServiceCatalog.php'):
        raise SystemExit('AM247_BANNER_STOP_UNEXPECTED_OR_ALREADY_INSTALLED '+dest)
if (root/migration).exists():
    raise SystemExit('AM247_BANNER_STOP_MIGRATION_ALREADY_PRESENT_REVIEW')
if not importer.is_file():raise SystemExit('AM247_BANNER_STOP_MISSING_IMPORTER')
with tempfile.TemporaryDirectory(prefix='am247-banner-v3-') as td:
    for src,dest in files+[(('files/'+migration),migration)]:
        test=(here/src)
        target=Path(td)/test.name
        target.write_bytes(test.read_bytes())
        if target.suffix=='.php':
            r=run(['php','-l',str(target)],timeout=25)
            if r.returncode:raise RuntimeError('AM247_BANNER_STOP_BAD_PHP '+test.name+' '+r.stderr[-180:])
    r=run(['php','-l',str(importer)],timeout=25)
    if r.returncode:raise RuntimeError('AM247_BANNER_STOP_IMPORTER_PHP_LINT')
print('AM247_BANNER_V3_PREFLIGHT_PASS',flush=True)
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/('am247-banner-v3-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
backup.mkdir(parents=True,exist_ok=False);os.chmod(backup,0o700)
original={}
for src,dest in files:
    target=root/dest
    original[target]=target.read_bytes()
    p=backup/('original-'+target.name+'.bak')
    p.write_bytes(original[target]);os.chmod(p,0o600)
def put(p,data):
    with tempfile.NamedTemporaryFile(dir=p.parent,delete=False) as f:
        f.write(data);tmp=Path(f.name)
    os.chmod(tmp,p.stat().st_mode&0o777 if p.exists() else 0o644)
    os.replace(tmp,p)
try:
    shutil.copy2(here/'files'/migration,root/migration)
    m=run(['php','artisan','migrate','--path='+migration,'--force'],timeout=100)
    if m.returncode:raise RuntimeError('AM247_BANNER_STOP_MIGRATION_FAILED '+m.stderr[-260:]+m.stdout[-260:])
    for src,dest in files:
        target=root/dest
        if hashlib.sha256(target.read_bytes()).digest()!=hashlib.sha256(original[target]).digest():
            raise RuntimeError('AM247_BANNER_STOP_CONCURRENT_CHANGE '+dest)
        put(target,(here/src).read_bytes())
    for cmd in (['php','artisan','route:clear'],['php','artisan','view:clear']):
        c=run(cmd,timeout=40)
        if c.returncode:raise RuntimeError('AM247_BANNER_STOP_CACHE_FAILURE '+c.stderr[-160:])
    imported=run(['php',str(importer),str(root)],timeout=65)
    if imported.returncode:
        raise RuntimeError('AM247_BANNER_STOP_IMPORT_FAILED '+imported.stderr[-400:]+imported.stdout[-400:])
    print(imported.stdout.strip(),flush=True)
    verify()
except BaseException:
    for target,data in original.items():put(target,data)
    run(['php','artisan','view:clear'],timeout=30)
    print('AM247_BANNER_ERP_SOURCE_ROLLED_BACK_SCHEMA_RETAINED',flush=True)
    raise
print('AM247_BANNER_ERP_V3_INSTALL_SUCCESS',backup.name,flush=True)

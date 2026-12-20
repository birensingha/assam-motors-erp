#!/usr/bin/env python3
"""AM247 V2 Staging ERP upgrade: quote/fixed service type + images/bookability.
Usage: python3 upgrade_services_v2.py check|apply|verify /home/.../assam-erp-staging
No production homepage edits, no live booking or historical record mutation.
"""
from pathlib import Path
import datetime,os,shutil,subprocess,sys,tempfile
if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','verify'):
    raise SystemExit('Usage: upgrade_services_v2.py check|apply|verify STAGING_ROOT')
action=sys.argv[1]
root=Path(sys.argv[2]).expanduser().resolve()
here=Path(__file__).resolve().parent
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM247_V2_STOP_NOT_STAGING_ERP')
pairs=[
    ('files/app/Support/WebsiteServiceCatalog.php','app/Support/WebsiteServiceCatalog.php'),
    ('files/app/Http/Controllers/Web/AdminWebsiteServiceController.php','app/Http/Controllers/Web/AdminWebsiteServiceController.php'),
    ('files/resources/views/dashboard/website-services.blade.php','resources/views/dashboard/website-services.blade.php'),
]
migration='database/migrations/2026_12_20_020000_extend_am247_website_services_controls.php'
migration_src=here/'files'/migration
migration_target=root/migration
def run(args,timeout=90):
    return subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=timeout)
def php(code):
    cmd=["php","-r","require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();"+code]
    return run(cmd,timeout=50)
def verify():
    schema=php("if(!\\Illuminate\\Support\\Facades\\Schema::hasColumn('website_services','price_mode') || !\\Illuminate\\Support\\Facades\\Schema::hasColumn('website_services','booking_enabled') || !\\Illuminate\\Support\\Facades\\Schema::hasColumn('website_services','image_path'))exit(10);echo 'SCHEMA_OK';")
    if schema.returncode or 'SCHEMA_OK' not in schema.stdout:
        raise RuntimeError('AM247_V2_STOP_SCHEMA_NOT_READY '+schema.stderr[-150:])
    routes=run(['php','artisan','route:list','--path=erp/configuration/website-services','-v'])
    if routes.returncode or 'erp.website-services.index' not in routes.stdout:
        raise RuntimeError('AM247_V2_STOP_ADMIN_ROUTES_MISSING')
    probe=php("$items=\\App\\Support\\WebsiteServiceCatalog::publicServices();foreach($items as $item){if(!isset($item['price_mode']))exit(11);}echo 'PUBLIC_CATALOG_V2_OK';")
    if probe.returncode or 'PUBLIC_CATALOG_V2_OK' not in probe.stdout:
        raise RuntimeError('AM247_V2_STOP_CATALOG_ERROR '+probe.stderr[-220:])
    for _,target in pairs:
        if not (root/target).is_file():raise RuntimeError('AM247_V2_STOP_MISSING_FILE '+target)
    print('AM247_V2_STAGING_SCHEMA_AND_CATALOG_PASS',flush=True)
if action=='verify':verify();sys.exit(0)
for source,target in pairs:
    old=root/target
    new=here/source
    if not old.is_file() or not new.is_file() or old.is_symlink():
        raise SystemExit('AM247_V2_STOP_SOURCE_MISSING_OR_SYMLINK '+target)
    a=old.read_text()
    if source.endswith('WebsiteServiceCatalog.php'):
        if 'class WebsiteServiceCatalog' not in a or "'price_mode' => 'fixed'" in a:
            raise SystemExit('AM247_V2_STOP_CATALOG_NOT_V1')
    if source.endswith('AdminWebsiteServiceController.php'):
        if 'final class AdminWebsiteServiceController' not in a or 'function imageChanges' in a:
            raise SystemExit('AM247_V2_STOP_CONTROLLER_NOT_V1')
    if target.endswith('website-services.blade.php'):
        if 'Website Service Management' not in a or 'Pricing Method' in a:
            raise SystemExit('AM247_V2_STOP_VIEW_NOT_V1')
if migration_target.exists():raise SystemExit('AM247_V2_STOP_EXISTING_MIGRATION')
with tempfile.TemporaryDirectory(prefix='am247-v2-') as td:
    for src,target in pairs+[('files/'+migration,migration)]:
        data=(here/src).read_text()
        p=Path(td)/Path(target).name
        p.write_text(data)
        if p.suffix=='.php':
            res=run(['php','-l',str(p)])
            if res.returncode:raise RuntimeError('AM247_V2_STOP_PHP_LINT_'+p.name+' '+res.stderr[-200:])
print('AM247_V2_PREFLIGHT_PASS',flush=True)
if action=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/('am247-v2-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
backup.mkdir(parents=True,exist_ok=False);os.chmod(backup,0o700)
original={}
for _,dest in pairs:
    old=root/dest
    original[old]=old.read_bytes()
    f=backup/('original-'+old.name+'.bak')
    f.write_bytes(original[old]);os.chmod(f,0o600)
def replace_atomically(target,source):
    with tempfile.NamedTemporaryFile(dir=target.parent,delete=False) as fp:
        fp.write(source.read_bytes());tmp=Path(fp.name)
    os.chmod(tmp,target.stat().st_mode&0o777 if target.exists() else 0o644)
    os.replace(tmp,target)
try:
    migration_target.parent.mkdir(parents=True,exist_ok=True)
    shutil.copy2(migration_src,migration_target)
    migrate=run(['php','artisan','migrate','--path='+migration,'--force'],timeout=120)
    if migrate.returncode:
        raise RuntimeError('AM247_V2_STOP_MIGRATION_FAILED '+migrate.stderr[-350:]+migrate.stdout[-350:])
    for src,dest in pairs:replace_atomically(root/dest,here/src)
    for cmd in (['php','artisan','route:clear'],['php','artisan','view:clear']):
        rc=run(cmd)
        if rc.returncode:raise RuntimeError('AM247_V2_STOP_CACHE_FAILED')
    verify()
except BaseException:
    for target,content in original.items():
        with tempfile.NamedTemporaryFile(dir=target.parent,delete=False) as fp:
            fp.write(content);tmp=Path(fp.name)
        os.chmod(tmp,0o644);os.replace(tmp,target)
    print('AM247_V2_STAGING_SOURCE_ROLLED_BACK_ADDITIVE_SCHEMA_RETAINED',flush=True)
    raise
print('AM247_V2_STAGING_INSTALL_SUCCESS',backup.name,flush=True)

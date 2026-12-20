#!/usr/bin/env python3
"""AM247: guarded source-only hotfix for 500 after fixed-price save.
Usage: python3 hotfix_price_save_500.py check|apply|verify /.../assam-erp-staging
Never writes DB, changes rates, imports services, deletes files or edits public website.
"""
from pathlib import Path
import datetime,hashlib,os,subprocess,sys,tempfile
if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','verify'):
    raise SystemExit('Usage: hotfix_price_save_500.py check|apply|verify STAGING_ROOT')
mode=sys.argv[1]
root=Path(sys.argv[2]).expanduser().resolve()
here=Path(__file__).resolve().parent
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM247_500_STOP_WRONG_ERP_ROOT')
pairs=[
 ('files/app/Support/WebsiteServiceCatalog.php','app/Support/WebsiteServiceCatalog.php'),
 ('files/app/Http/Controllers/Web/AdminWebsiteServiceController.php','app/Http/Controllers/Web/AdminWebsiteServiceController.php'),
 ('files/resources/views/dashboard/website-services.blade.php','resources/views/dashboard/website-services.blade.php')
]
marker='Enter a regular price above ₹0, then Save Changes.'
def run(args,timeout=90):
    return subprocess.run(args,cwd=root,text=True,capture_output=True,timeout=timeout)
def test():
    for src,dst in pairs:
        if not (root/dst).is_file():raise RuntimeError('AM247_500_STOP_MISSING_DEPLOYED_FILE_'+dst)
    if marker not in (root/pairs[-1][1]).read_text():
        raise RuntimeError('AM247_500_STOP_NEW_FORM_NOT_PRESENT')
    if "exclude_if:price_mode,quote" not in (root/pairs[1][1]).read_text():
        raise RuntimeError('AM247_500_STOP_VALIDATION_NOT_PRESENT')
    if "'fixed' && (int) $row->regular_paise < 100" not in (root/pairs[0][1]).read_text():
        raise RuntimeError('AM247_500_STOP_FAIL_CLOSED_CATALOG_NOT_PRESENT')
    r=run(['php','artisan','view:cache'],timeout=100)
    if r.returncode:raise RuntimeError('AM247_500_BLADE_COMPILE_FAILED_'+r.stderr[-400:]+r.stdout[-400:])
    r=run(['php','artisan','view:clear'],timeout=45)
    if r.returncode:raise RuntimeError('AM247_500_VIEW_CLEAR_FAILED')
    check=run(['php',str(here/'test_fixed_price_validation.php'),str(root)],timeout=45)
    if check.returncode:raise RuntimeError('AM247_500_INPUT_REGRESSION_FAILED '+check.stderr[-450:]+check.stdout[-300:])
    print(check.stdout.strip(),flush=True)
    print('AM247_500_PHP_AND_BLADE_VIEW_PASS',flush=True)
if mode=='verify':
    test();sys.exit(0)
original={}
for src,dst in pairs:
    target=root/dst
    package=here/src
    if not target.is_file() or not package.is_file() or target.is_symlink():
        raise SystemExit('AM247_500_STOP_MISSING_OR_SYMLINK_'+dst)
    old=target.read_text()
    if mode=='apply' and marker in old:
        raise SystemExit('AM247_500_STOP_ALREADY_APPLIED')
    if 'WebsiteServiceCatalog' not in old and dst.endswith('WebsiteServiceCatalog.php'):
        raise SystemExit('AM247_500_STOP_UNEXPECTED_CATALOG')
    if 'show_in_banner' not in old:
        raise SystemExit('AM247_500_STOP_MISSING_PREVIOUS_V3_SCHEMA_UI')
    original[target]=target.read_bytes()
    r=run(['php','-l',str(package)],timeout=30) if package.suffix=='.php' else None
    if r and r.returncode:raise SystemExit('AM247_500_STOP_BAD_PHP_'+r.stderr[-250:])
print('AM247_500_PREFLIGHT_PASS',flush=True)
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/('am247-fixed-price-save-hotfix-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
backup.mkdir(parents=True,exist_ok=False);os.chmod(backup,0o700)
for target,data in original.items():
    path=backup/('original-'+target.name+'.bak')
    path.write_bytes(data)
    os.chmod(path,0o600)
def write(target,data):
    with tempfile.NamedTemporaryFile(dir=target.parent,delete=False) as fp:
        fp.write(data);tmp=Path(fp.name)
    os.chmod(tmp,target.stat().st_mode&0o777)
    os.replace(tmp,target)
try:
    for src,dst in pairs:
        target=root/dst
        if hashlib.sha256(target.read_bytes()).digest()!=hashlib.sha256(original[target]).digest():
            raise RuntimeError('AM247_500_STOP_CONCURRENT_EDIT_'+dst)
        write(target,(here/src).read_bytes())
    test()
    print('AM247_500_STAGING_SOURCE_HOTFIX_DEPLOYED',flush=True)
except BaseException:
    for target,data in original.items():write(target,data)
    run(['php','artisan','view:clear'],timeout=45)
    print('AM247_500_SOURCE_ROLLED_BACK_NO_RATE_CHANGE',flush=True)
    raise

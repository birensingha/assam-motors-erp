#!/usr/bin/env python3
"""Guarded LIVE production website blue-workshop-banner ERP sync.
Usage: python3 deploy_workshop_banner_v3.py check|apply|verify STAGING_ROOT.
Changes only public_html/index.html and public_html/website-services-live.js.
Does not submit bookings, mutate customer data, edit pricing, or alter PDI.
"""
from pathlib import Path
import datetime,hashlib,json,os,subprocess,sys,tempfile
if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','verify'):
    raise SystemExit('AM247_BANNER_PROD_USAGE check|apply|verify STAGING_ROOT')
mode=sys.argv[1]
root=Path(sys.argv[2]).expanduser().resolve()
here=Path(__file__).resolve().parent
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM247_BANNER_PROD_STOP_NOT_ERP_ROOT')
public=root.parent/'public_html'
home=public/'index.html'
js=public/'website-services-live.js'
old_url='website-services-live.js?v=am247-production-service-master-v2'
new_url='website-services-live.js?v=am247-erp-workshop-banner-v3'
marker='AM247_PRODUCTION_WORKSHOP_BANNER_V3'
def cmd(args,timeout=35):
    return subprocess.run(args,text=True,capture_output=True,timeout=timeout)
def api():
    probe=cmd(['curl','-fsSL','--max-time','18','https://assammotors.com/api/website-services.php'],timeout=26)
    if probe.returncode:
        raise RuntimeError('AM247_BANNER_PROD_STOP_PUBLIC_API_OFFLINE '+probe.stderr[-200:])
    data=json.loads(probe.stdout)
    names={s['service_key'] for s in data.get('services',[]) if s.get('show_in_banner')}
    required={'general-service','diagnostics','repair-replacement','ac-service','wheel-alignment'}
    if names!=required:raise RuntimeError('AM247_BANNER_PROD_STOP_FEATURED_SET_MISMATCH '+repr(sorted(names)))
    print('AM247_BANNER_PRODUCTION_FEATURED_API_PASS',len(names),flush=True)
def verify():
    if not js.is_file() or marker not in js.read_text():
        raise RuntimeError('AM247_BANNER_PROD_STOP_JS_NOT_INSTALLED')
    if not home.is_file() or new_url not in home.read_text():
        raise RuntimeError('AM247_BANNER_PROD_STOP_HOME_NOT_INSTALLED')
    api()
    result=cmd(['curl','-fsSL','--max-time','18','https://assammotors.com/?am247_banner_v3=1'],timeout=26)
    if result.returncode or new_url not in result.stdout:
        raise RuntimeError('AM247_BANNER_PROD_STOP_PUBLIC_HOME_NOT_SERVED')
    result=cmd(['curl','-fsSL','--max-time','18','https://assammotors.com/'+new_url],timeout=26)
    if result.returncode or 'function renderWorkshopBanner' not in result.stdout:
        raise RuntimeError('AM247_BANNER_PROD_STOP_PUBLIC_SCRIPT_NOT_SERVED')
    print('AM247_BANNER_PRODUCTION_PUBLIC_HTTP_PASS',flush=True)
if mode=='verify':verify();sys.exit(0)
for file in (home,js):
    if not file.is_file() or file.is_symlink():raise SystemExit('AM247_BANNER_PROD_STOP_SOURCE_MISSING')
h=home.read_text(encoding='utf8',errors='surrogateescape')
j=js.read_text(encoding='utf8',errors='surrogateescape')
if h.count(old_url)!=1 or 'AM247_PRODUCTION_ALL_SERVICES_V2' not in h or marker in h:
    raise SystemExit('AM247_BANNER_PROD_STOP_HOMEPAGE_DRIFT_OR_ALREADY_APPLIED')
if 'AM247_PRODUCTION_ALL_SERVICES_V2' not in j or 'function renderWorkshopBanner' in j:
    raise SystemExit('AM247_BANNER_PROD_STOP_CLIENT_DRIFT_OR_ALREADY_APPLIED')
package=here/'website-services-live.js'
if not package.is_file() or 'function renderWorkshopBanner' not in package.read_text():
    raise SystemExit('AM247_BANNER_PROD_STOP_NEW_CLIENT_MISSING')
api()
new_h=h.replace(old_url,new_url,1).replace('<!-- AM247_PRODUCTION_ALL_SERVICES_V2 -->',
    '<!-- AM247_PRODUCTION_ALL_SERVICES_V2 -->\n<!-- '+marker+' -->',1)
new_j=package.read_text(encoding='utf8')+'\n// AM247_PRODUCTION_BOOKING_CATALOG_V1\n// AM247_PRODUCTION_ALL_SERVICES_V2\n// '+marker+'\n'
print('AM247_BANNER_PRODUCTION_PREFLIGHT_PASS',flush=True)
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/('am247-live-workshop-banner-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
backup.mkdir(parents=True,exist_ok=False)
os.chmod(backup,0o700)
original={home:home.read_bytes(),js:js.read_bytes()}
for target,data in original.items():
    p=backup/('original-'+target.name+'.bak');p.write_bytes(data);os.chmod(p,0o600)
def put(path,text):
    with tempfile.NamedTemporaryFile('w',dir=path.parent,encoding='utf8',errors='surrogateescape',delete=False) as f:
        f.write(text);tmp=Path(f.name)
    os.chmod(tmp,path.stat().st_mode&0o777)
    os.replace(tmp,path)
try:
    for target in (js,home):
        if hashlib.sha256(target.read_bytes()).digest()!=hashlib.sha256(original[target]).digest():
            raise RuntimeError('AM247_BANNER_PROD_STOP_CONCURRENT_EDIT')
        put(target,new_j if target==js else new_h)
    verify()
except BaseException:
    for target,data in original.items():
        with tempfile.NamedTemporaryFile(dir=target.parent,delete=False) as f:
            f.write(data);tmp=Path(f.name)
        os.chmod(tmp,0o644)
        os.replace(tmp,target)
    print('AM247_BANNER_PRODUCTION_ROLLBACK',flush=True)
    raise
print('AM247_BANNER_PRODUCTION_DEPLOY_SUCCESS',backup.name,flush=True)

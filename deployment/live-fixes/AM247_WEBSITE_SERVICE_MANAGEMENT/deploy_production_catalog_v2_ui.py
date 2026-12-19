#!/usr/bin/env python3
"""AM247 production full service catalog UI & quote-mode booking security.
Usage: python3 deploy_production_catalog_v2_ui.py check|apply|verify STAGING_ROOT
Changes only assammotors.com HTML, service browser script and non-PDI booking API.
Backup/rollback, no customer bookings/payments created or edited.
"""
from pathlib import Path
import datetime,os,re,subprocess,sys,tempfile,json,hashlib,shutil
if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','verify'):
    raise SystemExit('Usage: deploy_production_catalog_v2_ui.py check|apply|verify STAGING_ROOT')
mode=sys.argv[1];root=Path(sys.argv[2]).expanduser().resolve()
here=Path(__file__).resolve().parent
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM247_V2_PROD_STOP_NOT_ERP_ROOT')
public=root.parent/'public_html'
targets={
    'homepage':public/'index.html',
    'browser':public/'website-services-live.js',
    'booking':public/'api/service-create.php',
}
marker='AM247_PRODUCTION_ALL_SERVICES_V2'
old_url='website-services-live.js?v=am247-production-service-master-v1'
new_url='website-services-live.js?v=am247-production-service-master-v2'
def run(args,timeout=30):
    return subprocess.run(args,text=True,capture_output=True,timeout=timeout)
def once(content,needle,replace,label):
    if content.count(needle)!=1:raise RuntimeError('AM247_V2_PROD_STOP_SOURCE_CHANGED_'+label)
    return content.replace(needle,replace,1)
def verify():
    for k,p in targets.items():
        if not p.is_file() or marker not in p.read_text(errors='replace'):
            raise RuntimeError('AM247_V2_PROD_STOP_FILE_MISSING_MARKER '+k)
    assert new_url in targets['homepage'].read_text(), 'New browser cache key missing'
    assert 'function renderPublicCards' in targets['browser'].read_text(), 'Service cards missing'
    assert "$am247Match->price_mode === 'quote'" in targets['booking'].read_text(), 'Quote booking missing'
    a=run(['curl','-fsSL','--max-time','18','https://assammotors.com/?am247_v2_probe=1'],timeout=24)
    if a.returncode or new_url not in a.stdout:
        raise RuntimeError('AM247_V2_PROD_STOP_HOMEPAGE_NOT_SERVED')
    b=run(['curl','-fsSL','--max-time','18','https://assammotors.com/'+new_url],timeout=24)
    if b.returncode or 'function renderPublicCards' not in b.stdout or 'Price after inspection' not in b.stdout:
        raise RuntimeError('AM247_V2_PROD_STOP_SCRIPT_NOT_SERVED')
    c=run(['curl','-fsSL','--max-time','18','https://assammotors.com/api/website-services.php'],timeout=24)
    if c.returncode:raise RuntimeError('AM247_V2_PROD_STOP_CATALOG_API_UNAVAILABLE')
    data=json.loads(c.stdout)
    if not isinstance(data.get('services'),list) or not isinstance(data.get('managed_keys'),list):
        raise RuntimeError('AM247_V2_PROD_STOP_API_SHAPE')
    print('AM247_V2_PRODUCTION_PUBLIC_PAGE_SCRIPT_AND_API_PASS',len(data['services']),flush=True)
if mode=='verify':
    verify();sys.exit(0)
for key,path in targets.items():
    if not path.is_file() or path.is_symlink():raise SystemExit('AM247_V2_PROD_STOP_SOURCE_MISSING '+key)
current={k:p.read_text(encoding='utf8',errors='surrogateescape') for k,p in targets.items()}
if any(marker in text for text in current.values()):
    raise SystemExit('AM247_V2_PROD_STOP_ALREADY_INSTALLED_OR_PARTIAL')
if any('AM247_PRODUCTION_BOOKING_CATALOG_V1' not in current[k] for k in targets):
    raise SystemExit('AM247_V2_PROD_STOP_PREVIOUS_BOOKING_INTEGRATION_MISSING')
updated={}
updated['homepage']=once(current['homepage'],old_url,new_url,'HOMEPAGE_SCRIPT_TAG')
updated['homepage']=once(updated['homepage'],'<!-- AM247_PRODUCTION_BOOKING_CATALOG_V1 -->',
    '<!-- AM247_PRODUCTION_BOOKING_CATALOG_V1 -->\n<!-- '+marker+' -->','HOME_MARKER')
client=here/'website-services-live.js'
if not client.is_file():raise SystemExit('AM247_V2_PROD_STOP_MISSING_JS_PACKAGE')
updated['browser']=client.read_text(encoding='utf8')+'\n// AM247_PRODUCTION_BOOKING_CATALOG_V1\n// '+marker+'\n'

booking=current['booking']
# Reject disabled booking, even if a client tries to submit an archived option.
booking=once(booking,"|| $am247Match->is_archived ||",
                   "|| $am247Match->is_archived || !$am247Match->booking_enabled ||",'BOOKABLE_STATUS')
formula="""$paise=\\App\\Support\\WebsiteServiceCatalog::payable(
                (int)$am247Match->regular_paise,(int)$am247Match->discount_bps,(bool)$am247Match->offer_enabled);"""
newformula="""$paise=$am247Match->price_mode === 'quote' ? 0 : \\App\\Support\\WebsiteServiceCatalog::payable(
                (int)$am247Match->regular_paise,(int)$am247Match->discount_bps,(bool)$am247Match->offer_enabled);"""
booking=once(booking,formula,newformula,'QUOTE_AMOUNT')
booking=once(booking,"$am247RegularAmount=number_format((int)$am247Match->regular_paise/100,2,'.','');",
              "$am247RegularAmount=$am247Match->price_mode === 'quote' ? 0 : number_format((int)$am247Match->regular_paise/100,2,'.','');",'REGULAR_AMOUNT')
booking=once(booking,'// AM247_PRODUCTION_BOOKING_CATALOG_V1',
              '// AM247_PRODUCTION_BOOKING_CATALOG_V1\n// '+marker,'BOOKING_MARKER')
updated['booking']=booking
with tempfile.TemporaryDirectory(prefix='am247-all-prods-') as td:
    for k,source in updated.items():
        suffix='.html' if k=='homepage' else '.js' if k=='browser' else '.php'
        path=Path(td)/(k+suffix);path.write_text(source,encoding='utf8',errors='surrogateescape')
        if k=='browser':
            if not shutil.which('node'):
                continue  # GitHub runner already checked the browser JavaScript.
            result=run(['node','--check',str(path)])
        elif k=='booking':
            result=run(['php','-l',str(path)])
        else:continue
        if result.returncode:raise RuntimeError('AM247_V2_PROD_STOP_SYNTAX_'+k+' '+result.stderr[-300:])
print('AM247_V2_PRODUCTION_PREFLIGHT_PASS',flush=True)
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/('am247-full-production-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
backup.mkdir(parents=True,exist_ok=False);os.chmod(backup,0o700)
old={k:p.read_bytes() for k,p in targets.items()}
for k,data in old.items():
    file=backup/('original-'+k+'.bak');file.write_bytes(data);os.chmod(file,0o600)
def put(p,content):
    with tempfile.NamedTemporaryFile('w',dir=p.parent,delete=False,encoding='utf8',errors='surrogateescape') as f:
        f.write(content);temp=Path(f.name)
    os.chmod(temp,p.stat().st_mode&0o777);os.replace(temp,p)
try:
    for k in ('booking','browser','homepage'):
        if hashlib.sha256(targets[k].read_bytes()).digest()!=hashlib.sha256(old[k]).digest():
            raise RuntimeError('AM247_V2_PROD_STOP_CONCURRENT_CHANGE '+k)
        put(targets[k],updated[k])
    verify()
except BaseException:
    for k,p in targets.items():
        with tempfile.NamedTemporaryFile(dir=p.parent,delete=False) as f:
            f.write(old[k]);temp=Path(f.name)
        os.chmod(temp,0o644);os.replace(temp,p)
    print('AM247_V2_PRODUCTION_ROLLBACK',flush=True)
    raise
print('AM247_V2_PRODUCTION_DEPLOY_SUCCESS',backup.name,flush=True)

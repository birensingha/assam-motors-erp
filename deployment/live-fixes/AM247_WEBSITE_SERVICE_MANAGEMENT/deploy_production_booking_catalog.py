#!/usr/bin/env python3
"""Guarded AM247 production booking list+price integration (non-PDI services only).
Usage: python3 deploy_production_booking_catalog.py check|apply|verify STAGING_ERP_ROOT
PDI stays untouched. Existing historical bookings/payments are never modified.
"""
from pathlib import Path
import datetime,hashlib,json,os,re,shutil,subprocess,sys,tempfile
if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','verify'):
    raise SystemExit("Usage: deploy_production_booking_catalog.py check|apply|verify STAGING_ROOT")
mode=sys.argv[1]
root=Path(sys.argv[2]).expanduser().resolve()
here=Path(__file__).resolve().parent
marker='AM247_PRODUCTION_BOOKING_CATALOG_V1'
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM247_STOP_NOT_ERP_ROOT')
if not (root/'app/Support/WebsiteServiceCatalog.php').is_file():
    raise SystemExit('AM247_STOP_ERP_CATALOG_NOT_INSTALLED')
public=root.parent/'public_html'
if not public.is_dir() or public.is_symlink():raise SystemExit('AM247_STOP_PUBLIC_ROOT_NOT_FOUND')
index=public/'index.html'
script=public/'script.js'
backend=public/'api/service-create.php'
catalog=public/'api/website-services.php'
addon=public/'website-services-live.js'
files={'index':index,'script':script,'backend':backend,'catalog':catalog,'addon':addon}
expected={'index':'6ff91bf0e3f8aa36','script':'8f8cb1386bdd6f11','backend':'d58578c3d1b10b0b'}
def h(path):return hashlib.sha256(path.read_bytes()).hexdigest()[:16]
def once(s,needle,replacement,desc):
    if s.count(needle)!=1:raise RuntimeError('AM247_STOP_SOURCE_ANCHOR_'+desc+'_'+str(s.count(needle)))
    return s.replace(needle,replacement,1)
def run(args,timeout=40):
    return subprocess.run(args,text=True,capture_output=True,timeout=timeout)
def verify():
    for label,target in files.items():
        if not target.is_file() or marker not in target.read_text(errors='replace'):
            raise RuntimeError('AM247_STOP_MISSING_INSTALL_MARKER_'+label)
    resp=run(['curl','-fsSL','--max-time','20','https://assammotors.com/api/website-services.php'],timeout=27)
    if resp.returncode:raise RuntimeError('AM247_STOP_LIVE_API_FETCH_FAILED '+resp.stderr[-150:])
    decoded=json.loads(resp.stdout)
    if not isinstance(decoded.get('services'),list) or not isinstance(decoded.get('managed_keys'),list):
        raise RuntimeError('AM247_STOP_PUBLIC_CATALOG_FIELDS')
    assert any(s.get('service_key')=='pdi' for s in decoded['services'])
    client=run(['curl','-fsSL','--max-time','20','https://assammotors.com/website-services-live.js'],timeout=27)
    if client.returncode or marker not in client.stdout:
        raise RuntimeError('AM247_STOP_BROWSER_ADDON_NOT_SERVED')
    print('AM247_PRODUCTION_BOOKING_CATALOG_API_PASS',len(decoded['services']),len(decoded['managed_keys']),flush=True)
    print('AM247_PRODUCTION_BOOKING_BROWSER_ADDON_PASS',flush=True)

if mode=='verify':
    verify();sys.exit(0)
for label,target in files.items():
    if target.is_symlink():raise SystemExit('AM247_STOP_SYMLINK_'+label)
    if label=='addon':
        if target.exists():raise SystemExit('AM247_STOP_ADDON_ALREADY_EXISTS_REVIEW')
    else:
        if not target.is_file():raise SystemExit('AM247_STOP_MISSING_'+label)
        if marker in target.read_text(errors='replace'):
            raise SystemExit('AM247_STOP_ALREADY_INSTALLED_OR_PARTIAL')
for label,want in expected.items():
    if h(files[label])!=want:raise SystemExit('AM247_STOP_SOURCE_CHANGED_'+label+' '+h(files[label]))
if 'AM247_PRODUCTION_WEBSITE_SERVICE_CATALOG_V1' not in catalog.read_text():
    raise SystemExit('AM247_STOP_PUBLIC_CATALOG_NOT_OURS')
current={label:(p.read_text(encoding='utf8',errors='surrogateescape') if p.is_file() else None)
         for label,p in files.items()}
patched={}
patched['index']=once(current['index'],
   '<script src="script.js?v=am247-production-pdi-20261220" defer></script>',
   '<script src="script.js?v=am247-production-pdi-20261220" defer></script>\n'
   '<script src="website-services-live.js?v=am247-production-service-master-v1" defer></script>\n'
   '<!-- '+marker+' -->','HTML_SCRIPT')

addon_source=here/'website-services-live.js'
if not addon_source.is_file():raise SystemExit('AM247_STOP_CLIENT_NOT_PACKAGED')
patched['addon']=addon_source.read_text()+"\n// "+marker+"\n"

# PDI already installed and working; integrate non-PDI quote into the existing wrapper.
js=current['script']
old='function bookingPayload(){const v=amOriginalBookingPayload();if(isPdiSelected()&&amPdiRate)v.pdi_quote_paise=amPdiRate.payable_paise;return v;}'
new='function bookingPayload(){const v=amOriginalBookingPayload();if(isPdiSelected()&&amPdiRate)v.pdi_quote_paise=amPdiRate.payable_paise;if(!isPdiSelected()&&typeof window.am247BookingFields==="function")Object.assign(v,window.am247BookingFields());return v;}'
js=once(js,old,new,'BOOKING_PAYLOAD')
old="'<span>'+v.service+'</span><strong>Estimate after inspection</strong>'"
new="(typeof window.am247BookingSummary==='function'?window.am247BookingSummary(v.service):'<span>'+v.service+'</span><strong>Estimate after inspection</strong>')"
js=once(js,old,new,'BOOKING_PRICE_SUMMARY')
anchor='async function createUnifiedServiceBooking(){\n      if(isPdiSelected()){'
replace='async function createUnifiedServiceBooking(){\n      if(!isPdiSelected()&&typeof window.am247RefreshAndCheck==="function"&&!await window.am247RefreshAndCheck())return;\n      if(isPdiSelected()){'
js=once(js,anchor,replace,'FRESH_PRICE_AT_SUBMISSION')
js+="\n// "+marker+"\n"
patched['script']=js

# Server MUST derive price from ERP, never from client quote alone.
backend_text=current['backend']
php_hook=r"""
// AM247_PRODUCTION_BOOKING_CATALOG_V1
$am247RegularAmount = 0.00;
if (!$isPdi) {
    $am247Key = trim((string)($i['website_service_key'] ?? ''));
    $am247Name = trim((string)($i['service'] ?? ''));
    if ($am247Key !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $am247Key)) {
        sendJson(['error'=>'Invalid website service selection. Refresh and try again.'],409);
    }
    try {
        $am247Root = """+json.dumps(str(root))+r""";
        require_once $am247Root . '/vendor/autoload.php';
        $am247App = require $am247Root . '/bootstrap/app.php';
        $am247App->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $am247Rows = \Illuminate\Support\Facades\DB::table('website_services')->get();
        $am247Match = null;
        foreach ($am247Rows as $row) {
            $sameName = strcasecmp(trim((string)$row->name),$am247Name)===0;
            $sameSlug = strtolower(trim((string)$row->service_key)) ===
                        trim(preg_replace('/^-|-$/','',preg_replace('/[^a-z0-9]+/','-',strtolower($am247Name))));
            if ($am247Key !== '' && $row->service_key === $am247Key) {
                $am247Match = $row;
                break;
            }
            // A catalog-managed service cannot bypass its price by removing the key.
            if ($am247Key === '' && ($sameName || $sameSlug)) {
                sendJson(['error'=>'Please refresh the booking page to confirm service pricing.'],409);
            }
        }
        if ($am247Key !== '') {
            if (!$am247Match || !$am247Match->is_published || !$am247Match->is_visible || $am247Match->is_archived ||
                trim((string)$am247Match->name)!==$am247Name) {
                sendJson(['error'=>'This service is unavailable or its details have changed. Please refresh.'],409);
            }
            $quote=filter_var($i['website_service_quote_paise']??null,FILTER_VALIDATE_INT);
            $paise=\App\Support\WebsiteServiceCatalog::payable(
                (int)$am247Match->regular_paise,(int)$am247Match->discount_bps,(bool)$am247Match->offer_enabled);
            if ($quote===false || $quote!=$paise) {
                sendJson(['error'=>'Service price has changed. Please refresh and review the new amount.'],409);
            }
            $amount=number_format($paise/100,2,'.','');
            $am247RegularAmount=number_format((int)$am247Match->regular_paise/100,2,'.','');
        }
    } catch (\Throwable $e) {
        error_log('AM247 booking pricing error: ' . get_class($e));
        sendJson(['error'=>'Service pricing temporarily unavailable. Please try again.'],503);
    }
}
"""
# The PDI block immediately follows the existing $amount=0.00 marker.
anchor='$amount=0.00;\nif($isPdi){'
if backend_text.count(anchor)!=1:raise SystemExit('AM247_STOP_PDI_BACKEND_ANCHOR_CHANGED')
backend_text=backend_text.replace(anchor,'$amount=0.00;\n'+php_hook+'\nif($isPdi){',1)
backend_text=once(backend_text,"VALUES(?,?,?,?,?,?,?,?,0,0,'confirmed')",
                  "VALUES(?,?,?,?,?,?,?,?,?,?,'confirmed')",'BOOKING_VALUES')
backend_text=once(backend_text,"$i['time'],trim($i['notes']??'')]);$entityId",
                  "$i['time'],trim($i['notes']??''),$amount,$am247RegularAmount]);$entityId",'BOOKING_BINDINGS')
patched['backend']=backend_text

# Public catalog lists keys of all managed services, so unpublished/hidden
# legacy menu options can also be removed from the website.
api=current['catalog']
api=once(api,
  "'services'=>\\App\\Support\\WebsiteServiceCatalog::publicServices()]",
  "'services'=>\\App\\Support\\WebsiteServiceCatalog::publicServices(),\n"
  "        'managed_keys'=>\\Illuminate\\Support\\Facades\\DB::table('website_services')->pluck('service_key')->all()]",
  'MANAGED_KEYS')
api=once(api,
  '// AM247_PRODUCTION_WEBSITE_SERVICE_CATALOG_V1',
  '// AM247_PRODUCTION_WEBSITE_SERVICE_CATALOG_V1\n// '+marker,
  'CATALOG_MARKER')
patched['catalog']=api

# Statically validate all candidate files before changing production.
with tempfile.TemporaryDirectory(prefix='am247-prod-full-') as temp:
    for label,text in patched.items():
        ext='.html' if label=='index' else '.js' if label in ('script','addon') else '.php'
        f=Path(temp)/(label+ext);f.write_text(text,encoding='utf8',errors='surrogateescape')
        if ext=='.js' and shutil.which('node'):
            p=run(['node','--check',str(f)])
            if p.returncode:raise RuntimeError('AM247_STOP_JS_LINT_'+label+' '+p.stderr[-250:])
        if ext=='.php':
            p=run(['php','-l',str(f)])
            if p.returncode:raise RuntimeError('AM247_STOP_PHP_LINT_'+label+' '+p.stderr[-250:])
print('AM247_PRODUCTION_BOOKING_PREFLIGHT_PASS',flush=True)
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/('am247-production-booking-'+datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
backup.mkdir(parents=True,exist_ok=False);os.chmod(backup,0o700)
original_bytes={k:(p.read_bytes() if p.is_file() else None) for k,p in files.items()}
for label,data in original_bytes.items():
    if data is not None:
        f=backup/('original-'+label+'.bak');f.write_bytes(data);os.chmod(f,0o600)
def write(target,text):
    with tempfile.NamedTemporaryFile('w',dir=target.parent,delete=False,encoding='utf8',errors='surrogateescape') as f:
        f.write(text);temporary=Path(f.name)
    os.chmod(temporary,target.stat().st_mode&0o777 if target.exists() else 0o644)
    os.replace(temporary,target)
try:
    # Enable published API first, server price calculation before client price display.
    for label in ('catalog','backend','addon','script','index'):
        target=files[label]
        before=original_bytes[label]
        if before is not None and hashlib.sha256(target.read_bytes()).digest()!=hashlib.sha256(before).digest():
            raise RuntimeError('AM247_STOP_CONCURRENT_CHANGE_'+label)
        write(target,patched[label])
    verify()
except BaseException:
    for label,target in files.items():
        prior=original_bytes[label]
        if prior is None:target.unlink(missing_ok=True)
        else:
            with tempfile.NamedTemporaryFile(dir=target.parent,delete=False) as f:
                f.write(prior);temporary=Path(f.name)
            os.chmod(temporary,0o644);os.replace(temporary,target)
    print('AM247_PRODUCTION_BOOKING_ROLLED_BACK',flush=True)
    raise
print('AM247_PRODUCTION_BOOKING_INTEGRATION_DEPLOY_PASS',backup.name,flush=True)
print('AM247_NOTE_NO_CUSTOMER_BOOKING_OR_PAYMENT_CREATED_FOR_QA',flush=True)

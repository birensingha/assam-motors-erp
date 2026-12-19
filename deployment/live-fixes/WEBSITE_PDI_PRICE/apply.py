#!/usr/bin/env python3
from pathlib import Path
import sys,re,os,tempfile,shutil,subprocess,hashlib,json
root=Path(sys.argv[1]).resolve();here=Path(__file__).resolve().parent
assert root.name=='assam-erp-staging' and (root/'artisan').is_file(), 'STAGING ONLY'
marker='AM_WEBSITE_PDI_PRICING_V1'
routes=root/'routes/web.php'; conf=root/'resources/views/dashboard/configuration.blade.php'
helper=root/'app/Support/WebsitePdiPricing.php'
controller=root/'app/Http/Controllers/Web/AdminWebsitePdiPricingController.php'
view=root/'resources/views/dashboard/website-pdi-pricing.blade.php'
legacy_roots=[]
for p in (root/'public/legacy',root.parent/'public_html/staging/legacy'):
    assert p.is_dir(), f'Missing staging legacy root {p}'
    rp=p.resolve()
    assert rp.is_relative_to(root/'public') or rp.is_relative_to(root.parent/'public_html/staging'), 'Refuse non-staging legacy path'
    if rp not in legacy_roots:legacy_roots.append(rp)
old={};new={}
def read(p):
    if p not in old:old[p]=p.read_text() if p.is_file() else None
    return old[p]
def add(p,s):
    read(p);new[p]=s
def once(s,a,b):
    assert s.count(a)==1,'STOP source drift: '+a[:120]
    return s.replace(a,b,1)
def run(a,timeout=100):
    return subprocess.check_output(a,cwd=root,stderr=subprocess.STDOUT,text=True,timeout=timeout)
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()[:16]
def put(p,s):
    p.parent.mkdir(parents=True,exist_ok=True)
    with tempfile.NamedTemporaryFile(mode='w',dir=p.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
    os.chmod(tmp,p.stat().st_mode&0o777 if p.exists() else 0o644);os.replace(tmp,p)
def verify():
    out=run(['php',str(here/'verify.php'),str(root)]);print(out,flush=True)
    assert 'PDI_PRICING_SYNTHETIC_TESTS_PASS' in out
    listing=run(['php','artisan','route:list','--path=erp/configuration/website-pdi-pricing','-v'])
    assert 'erp.website-pdi-pricing.index' in listing and 'erp.website-pdi-pricing.update' in listing
    assert 'EnsureErpAdmin' in listing and ('auth:web' in listing or 'Authenticate:web' in listing), 'ERP pricing route authorization not verified'
    print('PDI_ADMIN_ROUTES_AUTH_PASS',flush=True)
    for legacy in legacy_roots:
        for f in ('script.js','index.html','api/pdi-price.php','api/service-create.php','api/pdi-create-booking.php'):
            assert marker in (legacy/f).read_text(),f'Missing PDI integration marker: {f}'
        assert '1125.00' not in (legacy/'api/service-create.php').read_text()
        assert '1125.00' not in (legacy/'api/pdi-create-booking.php').read_text()
    result=run(['curl','-fsS','--max-time','15','https://staging.assammotors.com/legacy/api/pdi-price.php'])
    rate=json.loads(result)
    assert type(rate['payable_paise']) is int and rate['payable_paise']>0 and 'history' not in rate
    print('PUBLIC_STAGING_PDI_RATE_ENDPOINT_PASS',rate['payable_paise'],flush=True)
if marker in read(routes):
    assert helper.is_file() and controller.is_file() and view.is_file(),'Partial deployment'
    verify();print('PDI_ALREADY_INSTALLED_VERIFIED',flush=True);sys.exit(0)
assert all(not p.exists() for p in (helper,controller,view)), 'Existing custom pricing module found'
route_anchor="    Route::get('/configuration', [AdminDashboardPageController::class,'configuration'])->name('erp.configuration');"
route_text=r"""
    // AM_WEBSITE_PDI_PRICING_V1
    Route::get('/configuration/website-pdi-pricing', [\App\Http\Controllers\Web\AdminWebsitePdiPricingController::class,'index'])->name('erp.website-pdi-pricing.index');
    Route::post('/configuration/website-pdi-pricing', [\App\Http\Controllers\Web\AdminWebsitePdiPricingController::class,'update'])->name('erp.website-pdi-pricing.update');"""
assert "Route::middleware(['auth:web', EnsureErpAdmin::class])->prefix('erp')->group(function () {" in read(routes)
add(routes,once(read(routes),route_anchor,route_anchor+route_text))
tile='<a class="module-tile" href="{{ route(\'erp.expense-categories.index\') }}">'
tile_new='''{{-- AM_WEBSITE_PDI_PRICING_V1 --}}<a class="module-tile" href="{{ route('erp.website-pdi-pricing.index') }}"><div class="tile-icon">₹</div><h3>Website Service Pricing</h3><p>Manage PDI regular price, discount and booking payable amount.</p></a>'''
add(conf,once(read(conf),tile,tile_new+'\n '+tile))
for p in (helper,controller,view):add(p,(here/p.name).read_text())
inc="require_once "+json.dumps(str(helper))+"; // "+marker
for legacy in legacy_roots:
    html=legacy/'index.html'; js=legacy/'script.js'; api=legacy/'api/service-create.php'; direct=legacy/'api/pdi-create-booking.php'; endpoint=legacy/'api/pdi-price.php'
    expected={html:'8879c724c9975fc1',js:'dd200bfec9e69429',api:'65c851fadcfc5c3e',direct:'3d262af475dad76e'}
    for p,sha in expected.items():assert digest(p)==sha,'STOP changed source: '+str(p)
    assert not endpoint.exists(),'Public endpoint already exists'
    s=read(html)
    s=once(s,'Assam Motors — PDI @ ₹1,125 (25% OFF) |','Assam Motors — PDI |')
    s=once(s,'Car Pre-Delivery Inspection (PDI) @ ₹1,125 (25% OFF).','Car Pre-Delivery Inspection (PDI).')
    s=once(s,'<span class="pdi-topbar-price">₹1,125 <span class="old">₹1,500</span></span>','<span class="pdi-topbar-price">Loading price…</span>')
    s=once(s,'class="pdi-topbar-btn" onclick=','class="pdi-topbar-btn" disabled onclick=')
    s=once(s,'<div class="pdi-banner">','<div class="pdi-banner" data-pdi-offer="0" data-pdi-ribbon="">')
    s=once(s,'<span class="pdi-price-new">₹1,125</span>','<span class="pdi-price-new">Loading price…</span>')
    s=once(s,'<span class="pdi-price-old">₹1,500</span>','<span class="pdi-price-old" style="display:none"></span>')
    s=once(s,'<span class="pdi-price-save">SAVE 25%</span>','<span class="pdi-price-save" style="display:none"></span>')
    s=once(s,'<span class="pdi-topbar-badge">','<span class="pdi-topbar-badge" style="display:none">')
    s=once(s,'<button class="pdi-btn" onclick="openPdiModal()">Book PDI @ ₹1,125 →</button>','<button class="pdi-btn" disabled onclick="openPdiModal()">Loading PDI price…</button>')
    s=once(s,'script.js?v=estimate-approval-lock-fix21-20261007','script.js?v=erp-pdi-pricing-v1')
    # A CSS-generated ribbon is known to be present; override only the selector bearing the exact old PDI ribbon.
    ribbon_selectors=[]
    for css in legacy.glob('*.css'):
        if css.is_symlink() or not css.is_file():continue
        for m in re.finditer(r'([^{}]+)\{([^{}]*content\s*:\s*["\']25% OFF["\'][^{}]*)\}',css.read_text(errors='replace'),re.I):
            selector=m.group(1).strip()
            if 'pdi' in selector.lower() and re.fullmatch(r'\.pdi-banner::?(?:before|after)',selector):
                ribbon_selectors.append(selector)
    overrides=''.join(x+'{content:attr(data-pdi-ribbon)!important}'+re.sub(r'(::?before|::?after)$',r'[data-pdi-offer="0"]\1',x)+'{display:none!important}' for x in sorted(set(ribbon_selectors)))
    # If ribbon is rendered using either pseudo-element, ensure it is hidden before data loads.
    if not ribbon_selectors:
        overrides='.pdi-banner[data-pdi-offer="0"]::before,.pdi-banner[data-pdi-offer="0"]::after{display:none!important}'
    s=once(s,'</head>','<!-- '+marker+' --><style>'+overrides+'</style>\n</head>')
    add(html,s)
    s=read(js)
    s=once(s,'const PDI_PRICE = 1125;',(here/'pdi-pricing-client.js').read_text())
    s=once(s,"'150+ point inspection — ₹1,125'","('150+ point inspection — '+amPdiPriceText())")
    s=once(s,"'<span>Pre-Delivery Inspection (PDI)</span><strong>₹1,125</strong>'","('<span>Pre-Delivery Inspection (PDI)</span><strong>'+amPdiPriceText()+'</strong>')")
    s=once(s,"function openPdiModal(){openBookingModal('Pre-Delivery Inspection (PDI)');}","async function openPdiModal(){if(!await amLoadPdiRate())return showToast('PDI price unavailable. Please try again.');openBookingModal('Pre-Delivery Inspection (PDI)');}")
    # A snapshot quote is appended to the original payload without changing any other booking fields.
    payload_re=r'function\s+bookingPayload\s*\(\s*\)\s*\{'
    assert len(re.findall(payload_re,s))==1,'STOP missing bookingPayload anchor'
    s=re.sub(payload_re,'function amOriginalBookingPayload(){',s,count=1)
    s+='\nfunction bookingPayload(){const v=amOriginalBookingPayload();if(isPdiSelected()&&amPdiRate)v.pdi_quote_paise=amPdiRate.payable_paise;return v;}\n'
    create_re=r'async\s+function\s+createUnifiedServiceBooking\s*\(\s*\)\s*\{'
    assert len(re.findall(create_re,s))==1,'STOP missing unified service-create anchor'
    s=re.sub(create_re,'''async function createUnifiedServiceBooking(){
      if(isPdiSelected()){
        const previous=amPdiRate?.payable_paise;const current=await amLoadPdiRate();
        if(!current)return showToast('PDI price unavailable. Please try again.');
        if(previous!==current.payable_paise)return showToast('PDI price updated. Please review the amount and continue.');
      }''',s,count=1)
    add(js,s)
    s=read(api)
    s=once(s,"require_once __DIR__ . '/service-session.php';","require_once __DIR__ . '/service-session.php';\n"+inc)
    s=once(s,'$amount=$isPdi?1125.00:0.00;',r'''$amount=0.00;
if($isPdi){
  $quote=filter_var($i['pdi_quote_paise']??null,FILTER_VALIDATE_INT);
  if($quote===false||$quote<1)sendJson(['error'=>'Please refresh the booking page to confirm the current PDI price.'],409);
  try{$amount=\App\Support\WebsitePdiPricing::forApp()->bookingAmount((int)$quote);}
  catch(\DomainException $e){sendJson(['error'=>$e->getMessage()],409);}
  catch(\Throwable $e){sendJson(['error'=>'PDI price temporarily unavailable. Please try again.'],503);}
}''')
    add(api,s)
    s=read(direct)
    s=once(s,"require_once 'config.php';","require_once 'config.php';\n"+inc)
    s=once(s,'1125.00',r'\App\Support\WebsitePdiPricing::forApp()->bookingAmount()')
    add(direct,s)
    content=r"""<?php
declare(strict_types=1);
""" + inc + r"""
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);echo '{"error":"Method not allowed"}';exit;}
try{echo json_encode(\App\Support\WebsitePdiPricing::forApp()->publicRate(),JSON_THROW_ON_ERROR);}
catch(\Throwable $e){http_response_code(503);echo '{"error":"PDI price unavailable"}';}
"""
    add(endpoint,content)
# Validate syntax BEFORE any source change.
with tempfile.TemporaryDirectory() as td:
    t=Path(td)
    for i,(p,s) in enumerate(new.items()):
        x=t/(str(i)+p.suffix);x.write_text(s)
        if p.name.endswith('.blade.php'):
            compiled=t/(str(i)+'compiled.php')
            run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(x),str(compiled)])
            x=compiled
        if p.suffix=='.php':run(['php','-l',str(x)])
        if p.suffix=='.js' and shutil.which('node'):run(['node','--check',str(x)])
    print('PDI_SOURCE_PREFLIGHT_PASS',flush=True)
backup=Path(tempfile.mkdtemp(prefix='website-pdi-pricing-',dir=root/'storage/app'))
for p,s in old.items():
    assert (p.read_text() if p.is_file() else None)==s,'Concurrent source edit'
    if p.is_file():
        dest=backup/p.relative_to(root.parent);dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,dest)
try:
    # New helper exists before booking endpoints reference it.
    for p in (helper,controller,view):put(p,new[p])
    for p,s in new.items():
        if p not in (helper,controller,view):put(p,s)
    run(['php','artisan','route:clear']);run(['php','artisan','view:clear'])
    verify()
except BaseException as e:
    if isinstance(e,subprocess.CalledProcessError): print(e.output,flush=True)
    for p,s in old.items():
        if s is None:p.unlink(missing_ok=True)
        else:put(p,s)
    subprocess.run(['php','artisan','route:clear'],cwd=root);subprocess.run(['php','artisan','view:clear'],cwd=root)
    print('PDI_SOURCE_ROLLBACK',flush=True);raise
print('PDI_STAGING_DEPLOY_PASS; NO_EXISTING_BOOKING_OR_PRICE_CHANGE',flush=True)

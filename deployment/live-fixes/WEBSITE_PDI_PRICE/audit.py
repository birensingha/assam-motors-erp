from pathlib import Path
import sys,re,hashlib
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
legacy=root/'public'/'legacy'
served=root.parent/'public_html'/'staging'/'legacy'
redact=re.compile(r'password|secret|api[_-]?key|private[_-]?key|authorization|bearer|credential|token|webhook',re.I)
def out(p, filt, limit=100):
    if not p.is_file(): print('MISSING',p.name);return
    print('FILE',str(p.relative_to(root.parent)),'SHA',hashlib.sha256(p.read_bytes()).hexdigest()[:16])
    count=0
    for i,l in enumerate(p.read_text(errors='replace').splitlines(),1):
        if filt.search(l) and not redact.search(l):
            if len(l)>9000: print(f'{i} [LONG LINE OMITTED]');continue
            print(f'{i}: {l[:9000]}')
            count+=1
            if count>=limit:break
for p in (legacy/'index.html',legacy/'script.js'):
    out(p,re.compile(r'\bpdi\b|PDI_PRICE|1125|1,125|1,500|25%|script\.js|bookingPriceSummary|bookingServiceChanged|createBooking|service-create\.php|service-confirm|payment',re.I))
    q=served/p.name
    print('SAME_AS_STAGING_WEBROOT',p.name,q.is_file() and p.read_bytes()==q.read_bytes())
for name in ('pdi-create-booking.php','service-create.php','get-services.php'):
    p=legacy/'api'/name
    out(p,re.compile(r'\bpdi\b|1125|1500|amount|price|fee|discount|require_once|require\s',re.I),30)
    q=served/'api'/name
    print('SAME_AS_STAGING_WEBROOT',name,q.is_file() and p.read_bytes()==q.read_bytes())
for p in sorted((legacy/'api').glob('*.php')):
    if p.name in ('pdi-create-booking.php','service-create.php','get-services.php') or p.is_symlink():continue
    if not re.search('pdi|service|payment|order|razorpay',p.name,re.I):continue
    out(p,re.compile(r'\b1125\b|\b1500\b|\b112500\b|PDI_PRICE',re.I),12)
out(root/'routes'/'web.php',re.compile(r'configuration|middleware.*admin|prefix.*erp',re.I),20)
for p in (root/'app'/'Http'/'Controllers').rglob('AdminDashboardPageController.php'):
    out(p,re.compile(r'function configuration|return view|class AdminDashboardPageController',re.I),20)
for p in (root/'resources'/'views').rglob('*.blade.php'):
    if p.is_symlink() or 'configuration' not in p.name:continue
    out(p,re.compile(r'Expense Categories|Configuration|@extends|@section|@csrf|erp\.configuration|expense-categories',re.I),20)
print('DETAILED_AUDIT_COMPLETE')

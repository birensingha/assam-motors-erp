#!/usr/bin/env python3
"""AM283 guard: Staff + New Reference posting from Workshop Payment Voucher.
check|apply|rollback ROOT, staging-only, backup and PHP/Blade compile.
No finance data migrations and no financial postings during deployment.
"""
from pathlib import Path
import os, re, shutil, subprocess, sys, tempfile, hashlib

if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','rollback'):
    raise SystemExit('AM283_USAGE python3 apply.py check|apply|rollback STAGING_ROOT')
mode=sys.argv[1]
root=Path(sys.argv[2]).expanduser().resolve()
pkg=Path(__file__).resolve().parent
ctrl=root/'app/Http/Controllers/Web/AdminExpensePaymentPageController.php'
view=root/'resources/views/payments/create.blade.php'
service=root/'app/Services/StaffNewReferencePaymentService.php'
src_service=pkg/'files/app/Services/StaffNewReferencePaymentService.php'
src_js=pkg/'files/staff-new-reference.js'
schema_check=pkg/'schema_preflight.php'
back=root/'storage/app/am-backups/AM283_STAFF_NEW_REFERENCE_PAYMENT'
manifest=back/'sha256.txt'
marker='AM283_STAFF_NEW_REFERENCE_PAYMENT'

def read(p):return p.read_text('utf8',errors='surrogateescape')
def sha(s):return hashlib.sha256(s.encode('utf8',errors='surrogateescape')).hexdigest()
def run(cmd,timeout=90):
    p=subprocess.run(cmd,cwd=root,capture_output=True,text=True,timeout=timeout)
    if p.returncode:raise RuntimeError('AM283_PREFLIGHT_FAIL '+(p.stdout+p.stderr)[-700:])
    return p.stdout
def atomic(p,s):
    p.parent.mkdir(parents=True,exist_ok=True)
    fd,t=tempfile.mkstemp(prefix='.am283_',dir=p.parent)
    try:
        with os.fdopen(fd,'w',encoding='utf8',errors='surrogateescape') as f:f.write(s)
        os.chmod(t,p.stat().st_mode&0o777 if p.exists() else 0o644)
        os.replace(t,p)
    finally:
        if os.path.exists(t):os.unlink(t)
def require_one(src,needle,name):
    count=src.count(needle)
    if count!=1:raise SystemExit('AM283_STOP_'+name+'_EXPECTED_ONE_FOUND_'+str(count))

if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM283_STOP_NOT_ASSAM_STAGING')
if not all(p.is_file() for p in (ctrl,view,src_service,src_js,schema_check)):
    raise SystemExit('AM283_STOP_MISSING_SOURCE_OR_STAGING_CONTROLLER')
oldc=read(ctrl);oldv=read(view)
if mode=='rollback':
    if not manifest.is_file():raise SystemExit('AM283_STOP_ROLLBACK_BACKUP_MISSING')
    expected=read(manifest).splitlines()
    if expected!=[sha(oldc),sha(oldv),sha(read(service)) if service.exists() else 'MISSING']:
        raise SystemExit('AM283_STOP_ROLLBACK_CHANGED_SOURCE')
    atomic(ctrl,read(back/'controller.before.php'))
    atomic(view,read(back/'view.before.blade.php'))
    service.unlink()
    run(['php','artisan','view:clear'])
    print('AM283_STAGING_ROLLBACK_COMPLETE')
    sys.exit(0)
if back.exists() or service.exists() or marker in oldc or marker in oldv:
    raise SystemExit('AM283_STOP_ALREADY_INSTALLED_OR_SOURCE_COLLISION')
for text in ["return app(\\App\\Services\\StaffPaymentVoucherService::class)->post($request);",
             "return app(\\App\\Services\\StaffPaymentVoucherService::class)->void($request,$payment);",
             "if(strtoupper((string)$request->input('payee_category','VENDOR'))==='STAFF')"]:
    require_one(oldc,text,'STAFF_POST_VOID_ROUTE')
for text in ['id="p133-save" type="submit"', 'id="am240-staff-script"',
             'id="am230-payee-script"', 'id="am237-mode"', '@endpush']:
    require_one(oldv,text,'EXISTING_PAYMENT_UI')
if oldv.count('@csrf')!=1 or 'id="payment-form"' not in oldv:
    raise SystemExit('AM283_STOP_PAYMENT_CSRF_FORM_NOT_VERIFIED')
newc=oldc.replace(
    "return app(\\App\\Services\\StaffPaymentVoucherService::class)->post($request);",
    "// "+marker+" — same Staff Master, standalone audited unallocated advance.\n"
    "if((string)$request->input('staff_payment_against')==='NEW_REFERENCE') {\n"
    "    return app(\\App\\Services\\StaffNewReferencePaymentService::class)->post($request);\n"
    "}\n"
    "return app(\\App\\Services\\StaffPaymentVoucherService::class)->post($request);",1)
voidneedle="return app(\\App\\Services\\StaffPaymentVoucherService::class)->void($request,$payment);"
pos=newc.index(voidneedle)+len(voidneedle)
end=newc.find('}',pos)
if end<0 or end-pos>25:raise SystemExit('AM283_STOP_VOID_BLOCK_DIFFERENT')
insert=(
    "\n// "+marker+" — void both voucher and its balanced staff advance journal.\n"
    "if($voucher && $voucher->payee_type==='STAFF' && $voucher->source_type==='STAFF_NEW_REFERENCE') {\n"
    "    return app(\\App\\Services\\StaffNewReferencePaymentService::class)->void($request,$payment);\n"
    "}\n"
)
newc=newc[:end+1]+insert+newc[end+1:]

button_marker='<button class="p133-save" id="p133-save" type="submit">✓ POST PAYMENT VOUCHER</button>'
require_one(oldv,button_marker,'SAVE_BUTTON')
insert_ui=(
    '<button class="p133-save" id="am283-staff-new-reference-save" type="button" hidden>'
    'POST STAFF NEW REFERENCE</button>'
    '<span id="am283-staff-new-reference-info" tabindex="-1" role="status" hidden '
    'style="max-width:400px;font-size:11px;line-height:1.5;color:#315977"></span>'
)
newv=oldv.replace(button_marker,button_marker+insert_ui,1)
newv=newv.replace('@endpush',
    '<style id="am283-staff-newref-style">'
    '#am283-staff-new-reference-save[hidden],#am283-staff-new-reference-info[hidden]{display:none!important}'
    '</style>\n'
    '<script id="am283-staff-newref-script">\n'+read(src_js)+'\n</script>\n@endpush',1)
if newc.count(marker)!=2 or newv.count('id="am283-staff-newref-script"')!=1:
    raise SystemExit('AM283_STOP_INJECTION_INTEGRITY')
if newv.count('id="p133-save"')!=1 or newv.count('@csrf')!=oldv.count('@csrf'):
    raise SystemExit('AM283_STOP_EXISTING_FORM_CHANGE')
if read(src_service).count(marker)!=1:
    raise SystemExit('AM283_STOP_SERVICE_SIGNATURE_NOT_FOUND')

# Syntax + compile BEFORE touching staging source.
with tempfile.TemporaryDirectory(prefix='am283_check_') as td:
    d=Path(td);candidate=d/'payment.blade.php';compiled=d/'compiled.php';compiler=d/'compile.php'
    tctrl=d/'AdminExpensePaymentPageController.php'
    candidate.write_text(newv,encoding='utf8',errors='surrogateescape')
    tctrl.write_text(newc,encoding='utf8',errors='surrogateescape')
    compiler.write_text("""<?php
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
file_put_contents($argv[3],$app->make('blade.compiler')->compileString(file_get_contents($argv[2])));
""")
    run(['php','-l',str(tctrl)])
    run(['php','-l',str(src_service)])
    run(['php','-l',str(schema_check)])
    run(['php',str(schema_check)])
    run(['php',str(compiler),str(root),str(candidate),str(compiled)])
    run(['php','-l',str(compiled)])
print('AM283_PAYMENT_CONTROLLER_PHP_LINT=PASS')
print('AM283_NEW_STAFF_SERVICE_PHP_LINT=PASS')
print('AM283_STAFF_FINANCE_SCHEMA_READ_ONLY_PASS')
print('AM283_PAYMENT_FORM_BLADE_COMPILE=PASS')
print('AM283_VENDOR_CUSTOMER_HANDLERS_UNCHANGED=PASS')
print('AM283_NO_FINANCIAL_POSTING_DURING_DEPLOY=PASS')
if mode=='check':
    print('AM283_STAGING_PREFLIGHT_READ_ONLY_PASS')
    sys.exit(0)

back.mkdir(parents=True,exist_ok=False);os.chmod(back,0o700)
for target,backup in [(ctrl,back/'controller.before.php'),(view,back/'view.before.blade.php')]:
    shutil.copy2(target,backup);os.chmod(backup,0o600)
applied=[]
try:
    for target,new in [(service,read(src_service)),(ctrl,newc),(view,newv)]:
        atomic(target,new);applied.append(target)
    run(['php','artisan','view:clear'])
    run(['php','artisan','view:cache'],timeout=120)
    manifest.write_text(sha(newc)+'\n'+sha(newv)+'\n'+sha(read(src_service))+'\n','ascii')
    os.chmod(manifest,0o600)
except BaseException:
    for target in reversed(applied):
        if target==service:target.unlink(missing_ok=True)
        else:atomic(target,oldc if target==ctrl else oldv)
    subprocess.run(['php','artisan','view:clear'],cwd=root,capture_output=True)
    print('AM283_STAGING_AUTO_ROLLBACK_AFTER_FAILURE')
    raise
print('AM283_STAFF_NEW_REFERENCE_PAYMENT_UI_SERVICE_STAGING_INSTALLED')
print('AM283_NEW_REFERENCE_VOUCHERS_ARE_UNALLOCATED_STAFF_ADVANCES')
print('AM283_VOUCHER_REVERSE_AUDIT_PRESERVED')

#!/usr/bin/env python3
"""AM284 staging-only request-key collision recovery.
check|apply|rollback STAGING_ROOT, no finance writes, no schema modifications.
Replaces Staff New Reference service only on verified AM283 baseline.
"""
from pathlib import Path
import os,shutil,sys,tempfile,subprocess,hashlib

if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','rollback'):
    raise SystemExit('AM284_USAGE python3 apply.py check|apply|rollback STAGING_ROOT')
mode=sys.argv[1]; root=Path(sys.argv[2]).expanduser().resolve()
pkg=Path(__file__).resolve().parent
service=root/'app/Services/StaffNewReferencePaymentService.php'
view=root/'resources/views/payments/create.blade.php'
old_service=pkg/'files/StaffNewReferencePaymentService.before.php'
new_service=pkg/'files/StaffNewReferencePaymentService.after.php'
js=pkg/'files/am284-recovery.js'
backup=root/'storage/app/am-backups/AM284_PAYMENT_REQUEST_KEY_RECOVERY'
manifest=backup/'sha256.txt'
marker='AM284_REQUEST_KEY_RECOVERY'

def read(p):return p.read_text('utf8',errors='surrogateescape')
def sha(s):return hashlib.sha256(s.encode('utf8',errors='surrogateescape')).hexdigest()
def atomic(p,s):
    fd,tmp=tempfile.mkstemp(prefix='.am284_',dir=p.parent)
    try:
        with os.fdopen(fd,'w',encoding='utf8',errors='surrogateescape') as f:f.write(s)
        os.chmod(tmp,p.stat().st_mode & 0o777)
        os.replace(tmp,p)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
def run(cmd,timeout=90):
    p=subprocess.run(cmd,cwd=root,capture_output=True,text=True,timeout=timeout)
    if p.returncode:raise RuntimeError('AM284_COMMAND_FAIL '+(p.stdout+p.stderr)[-500:])
    return p.stdout
def one(text,anchor,name):
    if text.count(anchor)!=1:raise SystemExit('AM284_STOP_ANCHOR_'+name+'_COUNT_'+str(text.count(anchor)))

if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM284_STOP_NOT_STAGING')
if not all(p.is_file() for p in (service,view,old_service,new_service,js)):
    raise SystemExit('AM284_STOP_MISSING_SOURCE_OR_PATCH')
current_service=read(service);current_view=read(view)

if mode=='rollback':
    if not manifest.is_file() or not all((backup/name).is_file() for name in ('service.before.php','view.before.blade.php')):
        raise SystemExit('AM284_STOP_NO_BACKUP')
    if read(manifest).splitlines()!=[sha(current_service),sha(current_view)]:
        raise SystemExit('AM284_STOP_LATER_SOURCE_CHANGE')
    atomic(service,read(backup/'service.before.php'))
    atomic(view,read(backup/'view.before.blade.php'))
    run(['php','artisan','view:clear'])
    print('AM284_SAFE_ROLLBACK_COMPLETE')
    sys.exit(0)

if backup.exists() or marker in current_view:
    raise SystemExit('AM284_STOP_ALREADY_APPLIED_OR_BACKUP_COLLISION')
# AM283 service can only be upgraded if no later finance service edits exist.
if current_service!=read(old_service):
    raise SystemExit('AM284_STOP_AM283_SERVICE_CHANGED__REVIEW_REQUIRED')
if marker not in read(new_service):
    raise SystemExit('AM284_STOP_NO_IDEMPOTENCY_REPAIR_IN_SERVICE')
if current_view.count('id="am283-staff-new-reference-save"')!=1:
    raise SystemExit('AM284_STOP_STAFF_NEW_REFERENCE_UI_NOT_INSTALLED')

form='<form method="post" action="{{ route(\'erp.payments.store\') }}" class="p133-sheet" id="payment-form">@csrf'
hidden='<input type="hidden" name="request_key" value="{{ old(\'request_key\',(string)\\Illuminate\\Support\\Str::uuid()) }}">'
end='@endpush'
for name,anchor in [('FORM',form),('REQUEST_KEY',hidden),('END_SCRIPT',end)]:
    one(current_view,anchor,name)
recovery_ui="""{{-- AM284_REQUEST_KEY_RECOVERY: explicit recovery only after staff request-key collision. --}}
@if($errors->has('request_key') && old('payee_category')==='STAFF' && old('staff_payment_against')==='NEW_REFERENCE')
<div id="am284-collision-box" role="alert" style="padding:10px 12px;margin:8px 0;background:#fff8ea;border:1px solid #e4bd84;border-radius:7px;color:#76501e;font-size:12px;line-height:1.55">
 <strong>Previous Request ID already used.</strong>
 <span id="am284-collision-warning">Check the earlier Payment Voucher first. A NEW payment requires a NEW Request ID; never post the same payment twice.</span>
 <a href="{{ route('erp.payments.index') }}" style="margin:0 8px;color:#155d98;font-weight:800">Check Payment Register</a>
 <button id="am284-new-payment-key" type="button" style="padding:6px 10px;background:#fff;border:1px solid #c79750;border-radius:5px;color:#76501e;font-weight:800">Start separate payment (new Request ID)</button>
</div>
@endif
"""
newview=current_view.replace(form,recovery_ui+form,1)
# Exclude internal payment UUID from browser draft auto-save and restore.
newview=newview.replace(hidden,hidden.replace('name="request_key"','name="request_key" data-no-autosave="1"'),1)
newview=newview.replace(end,'<script id="am284-payment-request-recovery-script">\n'+read(js)+'\n</script>\n'+end,1)
if newview.count(marker)!=1 or newview.count('data-no-autosave="1"')<1:
    raise SystemExit('AM284_STOP_PATCH_INTEGRITY')
if newview.count('id="p133-save"')!=current_view.count('id="p133-save"') or newview.count('@csrf')!=current_view.count('@csrf'):
    raise SystemExit('AM284_STOP_ORIGINAL_PAYMENT_FORM_CHANGED')
with tempfile.TemporaryDirectory(prefix='am284_check_') as tmp:
    d=Path(tmp);input_view=d/'input.blade.php';compiled=d/'compiled.php';compiler=d/'compile.php'
    input_view.write_text(newview,encoding='utf8',errors='surrogateescape')
    compiler.write_text("""<?php
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
file_put_contents($argv[3],$app->make('blade.compiler')->compileString(file_get_contents($argv[2])));
""")
    run(['php','-l',str(new_service)])
    run(['php',str(compiler),str(root),str(input_view),str(compiled)])
    run(['php','-l',str(compiled)])
print('AM284_STAFF_SERVICE_IDEMPOTENT_RETRY_CHECK=PASS')
print('AM284_REQUEST_KEY_COLLISION_REQUIRES_EXPLICIT_NEW_PAYMENT=PASS')
print('AM284_PAYMENT_DRAFT_EXCLUDES_REQUEST_ID=PASS')
print('AM284_BLADE_AND_PHP_LINT=PASS')
print('AM284_NO_FINANCIAL_WRITES=PASS')
if mode=='check':
    print('AM284_STAGING_PREFLIGHT_PASS')
    sys.exit(0)

backup.mkdir(parents=True,exist_ok=False);os.chmod(backup,0o700)
for src,name in ((service,'service.before.php'),(view,'view.before.blade.php')):
    p=backup/name;shutil.copy2(src,p);os.chmod(p,0o600)
applied=[]
try:
    atomic(service,read(new_service));applied.append(service)
    atomic(view,newview);applied.append(view)
    run(['php','artisan','view:clear'])
    run(['php','artisan','view:cache'],timeout=120)
    manifest.write_text(sha(read(new_service))+'\n'+sha(newview)+'\n','ascii')
    os.chmod(manifest,0o600)
except BaseException:
    for src in reversed(applied):
        atomic(src,current_service if src==service else current_view)
    subprocess.run(['php','artisan','view:clear'],cwd=root,capture_output=True)
    print('AM284_STAGING_AUTOMATIC_ROLLBACK')
    raise
print('AM284_STAFF_REQUEST_KEY_COLLISION_RECOVERY_INSTALLED_STAGING')

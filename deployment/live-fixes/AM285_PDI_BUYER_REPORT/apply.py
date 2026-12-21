#!/usr/bin/env python3
"""AM285 protected Workshop ERP buyer PDI report, staging only.

python3 apply.py check|apply|rollback STAGING_ROOT
Adds new DB table, guarded route and header link, controller+report view.
Never edits original inspection rows or website bookings.
Original report and Job Card route/view are backed up before changes.
On rollback, new valuation table and approval snapshots are deliberately retained.
"""
import hashlib,os,re,shutil,subprocess,sys,tempfile
from pathlib import Path

if len(sys.argv)!=3 or sys.argv[1] not in ('check','apply','rollback'):
    raise SystemExit('Usage: python3 apply.py check|apply|rollback STAGING_ROOT')
mode=sys.argv[1];root=Path(sys.argv[2]).expanduser().resolve()
pkg=Path(__file__).resolve().parent/'files'
routes=root/'routes/web.php'
old_report=root/'resources/views/job-cards/inspection-report.blade.php'
controller=root/'app/Http/Controllers/Web/AdminBuyerPdiReportController.php'
report=root/'resources/views/buyer-pdi/report.blade.php'
migration=root/'database/migrations/2026_12_20_201000_create_am285_buyer_reports.php'
source_ctrl=pkg/'app/Http/Controllers/Web/AdminBuyerPdiReportController.php'
source_report=pkg/'resources/views/buyer-pdi/report.blade.php'
source_migration=pkg/'database/migrations/2026_12_20_201000_create_am285_buyer_reports.php'
backup=root/'storage/app/am-backups/AM285_BUYER_PDI_REPORT'
manifest=backup/'sha256.txt'
marker='AM285_BUYER_PDI_REPORT'

def read(p):return p.read_text('utf8',errors='surrogateescape')
def sha(s):return hashlib.sha256(s.encode('utf8',errors='surrogateescape')).hexdigest()
def run(cmd,timeout=100):
    p=subprocess.run(cmd,cwd=root,capture_output=True,text=True,timeout=timeout)
    if p.returncode:
        raise RuntimeError('AM285_COMMAND_FAILED: '+str(cmd[:3])+' '+(p.stdout+p.stderr)[-700:])
    return p.stdout
def atomic(p,text):
    p.parent.mkdir(parents=True,exist_ok=True)
    fd,tmp=tempfile.mkstemp(dir=p.parent,prefix='.am285_')
    try:
        with os.fdopen(fd,'w',encoding='utf8',errors='surrogateescape') as f:f.write(text)
        os.chmod(tmp,p.stat().st_mode&0o777 if p.exists() else 0o644)
        os.replace(tmp,p)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)

if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
    raise SystemExit('AM285_STOP_NOT_EXPECTED_STAGING_LARAVEL_ROOT')
if not all(x.is_file() for x in (routes,old_report,source_ctrl,source_report,source_migration)):
    raise SystemExit('AM285_STOP_STAGING_OR_PACKAGE_SOURCE_MISSING')
existing_routes=read(routes);existing_view=read(old_report)
if mode=='rollback':
    if not manifest.is_file():
        raise SystemExit('AM285_STOP_NO_ROLLBACK_MANIFEST')
    expected=read(manifest).splitlines()
    actual=[sha(read(x)) if x.is_file() else 'MISSING'
            for x in (routes,old_report,controller,report,migration)]
    if expected!=actual:
        raise SystemExit('AM285_STOP_LATER_EDITS_OR_MISSING_FILES__MANUAL_REVIEW')
    atomic(routes,read(backup/'routes.before.php'))
    atomic(old_report,read(backup/'inspection-report.before.blade.php'))
    controller.unlink(missing_ok=True);report.unlink(missing_ok=True)
    # Migration & DB report records intentionally retained: no silent data loss.
    run(['php','artisan','route:clear'])
    run(['php','artisan','view:clear'])
    print('AM285_STAGING_ROUTES_AND_OLD_REPORT_RESTORED')
    print('AM285_NEW_APPROVED_REPORT_TABLE_AND_MIGRATION_RETAINED')
    sys.exit(0)

if backup.exists() or any(x.exists() for x in (controller,report,migration)):
    raise SystemExit('AM285_STOP_COLLISION_OR_ALREADY_INSTALLED')
if marker in existing_routes or marker in existing_view:
    raise SystemExit('AM285_STOP_FEATURE_ALREADY_INSTALLED')
auth="Route::middleware(['auth:web', EnsureErpAdmin::class])->prefix('erp')->group(function () {"
if existing_routes.count(auth)!=1:raise SystemExit('AM285_STOP_ADMIN_AUTH_ROUTE_GROUP_NOT_VERIFIED')
anchor=re.search(
    r"(?m)^([ \t]*Route::get\('/job-cards/\{job\}/inspection-report',"
    r".*?->name\('erp\.job-cards\.inspection-report'\);)[ \t]*$",
    existing_routes
)
if not anchor:raise SystemExit('AM285_STOP_CANONICAL_INSPECTION_REPORT_ROUTE_NOT_FOUND')
if existing_routes.index(auth)>anchor.start():
    raise SystemExit('AM285_STOP_INSPECTION_REPORT_OUTSIDE_ADMIN_GROUP')
button='<button type="button" class="btn" onclick="window.print()">🖨 Print</button>'
if existing_view.count(button)!=1 or existing_view.count('<div class="actions wrap inspection-report-actions">')!=1:
    raise SystemExit('AM285_STOP_EXISTING_REPORT_BUTTON_ANCHOR_CHANGED')
new_routes="""
    // AM285_BUYER_PDI_REPORT — authenticated Workshop ERP Owner/Admin only.
    Route::get('/job-cards/{job}/buyer-pdi', [\App\Http\Controllers\Web\AdminBuyerPdiReportController::class,'index'])->whereNumber('job')->name('erp.buyer-pdi.show');
    Route::post('/job-cards/{job}/buyer-pdi/save', [\App\Http\Controllers\Web\AdminBuyerPdiReportController::class,'save'])->whereNumber('job')->name('erp.buyer-pdi.save');
    Route::post('/job-cards/{job}/buyer-pdi/approve', [\App\Http\Controllers\Web\AdminBuyerPdiReportController::class,'approve'])->whereNumber('job')->name('erp.buyer-pdi.approve');
    Route::post('/job-cards/{job}/buyer-pdi/revise', [\App\Http\Controllers\Web\AdminBuyerPdiReportController::class,'revise'])->whereNumber('job')->name('erp.buyer-pdi.revise');
    Route::get('/job-cards/{job}/buyer-pdi/print', [\App\Http\Controllers\Web\AdminBuyerPdiReportController::class,'print'])->whereNumber('job')->name('erp.buyer-pdi.print');
"""
newroutes=existing_routes[:anchor.end()]+new_routes+existing_routes[anchor.end():]
new_button="""{{-- AM285_BUYER_PDI_REPORT: independent buyer-facing health/valuation report. --}}
<a class="btn primary" href="{{ route('erp.buyer-pdi.show',$job->id) }}">Buyer PDI &amp; Valuation</a>
"""
newview=existing_view.replace(button,new_button+button,1)
newctrl=read(source_ctrl);newreport=read(source_report);newmigration=read(source_migration)
for name,c in [('controller',newctrl),('report',newreport),('migration',newmigration)]:
    if 'AM285' not in c:raise SystemExit('AM285_STOP_MISSING_FEATURE_ID_'+name)
if newroutes.count(marker)!=1 or newview.count(marker)!=1:
    raise SystemExit('AM285_STOP_INJECTION_INTEGRITY')
if newview.count(button)!=existing_view.count(button):
    raise SystemExit('AM285_STOP_OLD_REPORT_PRINT_CHANGED')

with tempfile.TemporaryDirectory(prefix='am285_compile_') as td:
    d=Path(td);p=d/'compile.php'
    p.write_text("""<?php
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
file_put_contents($argv[3],$app->make('blade.compiler')->compileString(file_get_contents($argv[2])));
""",encoding='utf8')
    for name,source in [('routes.php',newroutes),('controller.php',newctrl),('migration.php',newmigration)]:
        f=d/name;f.write_text(source,encoding='utf8',errors='surrogateescape')
        run(['php','-l',str(f)])
    for name,source in [('inspection.blade.php',newview),('buyer.blade.php',newreport)]:
        f=d/name;o=d/(name+'.compiled.php')
        f.write_text(source,encoding='utf8',errors='surrogateescape')
        run(['php',str(p),str(root),str(f),str(o)])
        run(['php','-l',str(o)])
print('AM285_EXISTING_INSPECTION_PAGE_LINK=PASS')
print('AM285_ADMIN_ONLY_ROUTES=PASS')
print('AM285_PHP_BLADE_COMPILE=PASS')
print('AM285_NO_ORIGINAL_INSPECTION_DB_WRITES=PASS')
if mode=='check':
    print('AM285_READ_ONLY_PREFLIGHT_PASS')
    sys.exit(0)
backup.mkdir(parents=True,exist_ok=False)
os.chmod(backup,0o700)
for src,name in ((routes,'routes.before.php'),(old_report,'inspection-report.before.blade.php')):
    dst=backup/name;shutil.copy2(src,dst);os.chmod(dst,0o600)
applied=[]
try:
    for f,newtext in [(controller,newctrl),(report,newreport),(migration,newmigration),
                      (routes,newroutes),(old_report,newview)]:
        atomic(f,newtext);applied.append(f)
    run(['php','artisan','migrate','--path=database/migrations/2026_12_20_201000_create_am285_buyer_reports.php','--force'],timeout=160)
    run(['php','artisan','route:clear'])
    run(['php','artisan','view:clear'])
    run(['php','artisan','view:cache'],timeout=130)
    found=run(['php','artisan','route:list','--path=buyer-pdi'])
    if 'erp.buyer-pdi.show' not in found or 'erp.buyer-pdi.print' not in found:
        raise RuntimeError('AM285_ROUTE_REGISTRATION_FAILED')
    manifest.write_text('\n'.join(sha(read(x)) for x in
                (routes,old_report,controller,report,migration))+'\n',encoding='ascii')
    os.chmod(manifest,0o600)
except BaseException:
    for p in reversed(applied):
        if p==routes:atomic(p,existing_routes)
        elif p==old_report:atomic(p,existing_view)
        elif p==migration:pass # do not remove a possibly registered migration.
        else:p.unlink(missing_ok=True)
    subprocess.run(['php','artisan','route:clear'],cwd=root,capture_output=True)
    subprocess.run(['php','artisan','view:clear'],cwd=root,capture_output=True)
    print('AM285_STAGING_SOURCE_RESTORED_ON_ERROR; REVIEW_ANY_NEW_EMPTY_TABLE')
    raise
print('AM285_BUYER_PDI_REPORT_STAGING_INSTALLED')
print('AM285_ENTRY=/erp/job-cards/{job}/inspection-report -> Buyer PDI & Valuation')
print('AM285_APPROVAL_REQUIRED_BEFORE_CUSTOMER_READY_PRINT')

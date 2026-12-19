#!/usr/bin/env python3
"""Guarded staging release integration, with posting still disabled externally."""
import pathlib,sys,runpy,tempfile,subprocess,os,shutil
root=pathlib.Path(sys.argv[1]).resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP wrong root")
here=pathlib.Path(__file__).resolve().parent
pkg=here/"payload"
g=runpy.run_path(str(here/"check_release_integration.py"))
def once(s,a,b):
    if s.count(a)!=1:raise RuntimeError("Anchor mismatch "+a[:80])
    return s.replace(a,b,1)
def read(p):return (root/p).read_text()
routes="routes/web.php"
credit="app/Http/Controllers/Web/AdminInvoiceCreditNoteController.php"
route=read(routes)
anchor=r"    Route::get('/direct-osl-sales/create', [\App\Http\Controllers\Web\DirectOslInvoiceController::class,'create'])->name('erp.direct-osl-sales.create');"
route=once(route,anchor,anchor+r"""
    Route::post('/direct-osl-sales', [\App\Http\Controllers\Web\DirectOslInvoiceController::class,'store'])->name('erp.direct-osl-sales.store');
    Route::post('/direct-osl-sales/{invoice}/credit-note', [\App\Http\Controllers\Web\DirectOslCreditNoteController::class,'post'])->whereNumber('invoice')->name('erp.direct-osl-sales.credit-note.post');
""")
cr=once(read(credit),"        return view('invoices.credit-note',compact('cn','snapshot'));","        if(($snapshot['source_kind']??null)==='DIRECT_OSL')return view('direct-osl-sales.credit-note',compact('cn','snapshot'));\n        return view('invoices.credit-note',compact('cn','snapshot'));")
mapping={
routes:route,credit:cr,
"app/Http/Controllers/Web/AdminJobCardLifecyclePageController.php":g["life"],
"app/Http/Controllers/Web/CounterPartsInvoiceController.php":g["counter"],
"app/Http/Controllers/Web/AdminServiceSalesRegisterController.php":g["service"],
}
for n in ("DirectOslInvoiceController","DirectOslCreditNoteController"):
    mapping["app/Http/Controllers/Web/"+n+".php"]=(pkg/(n+".php")).read_text()
for n in ("create","show","print","credit-note"):
    mapping["resources/views/direct-osl-sales/"+n+".blade.php"]=(pkg/(n+".blade.php")).read_text()
# External POST is deliberately blocked by explicit config until financial and tax acceptance.
mapping["config/direct_osl.php"]="<?php\nreturn ['posting_enabled'=>false];\n"
orig={p:(root/p).read_bytes() if (root/p).is_file() else None for p in mapping}
def run(args):
    r=subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=180)
    if r.returncode: print((r.stdout+r.stderr)[-1800:],flush=True);raise RuntimeError("Failed "+args[0])
    return r.stdout
with tempfile.TemporaryDirectory() as tmp:
    t=pathlib.Path(tmp)
    php=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],\Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1])));"""
    for i,(p,s) in enumerate(mapping.items()):
        f=t/("source"+str(i)+".php");f.write_text(s)
        if p.endswith(".blade.php"):
            c=t/("compiled"+str(i)+".php");run(["php","-r",php,str(f),str(c)]);f=c
        run(["php","-l",str(f)])
print("DIRECT_OSL_INTEGRATION_PREFLIGHT_PASS",flush=True)
if "--apply" not in sys.argv:raise SystemExit(0)
backup=pathlib.Path(tempfile.mkdtemp(prefix="direct-osl-integration-",dir=root/"storage/app"))
for p,data in orig.items():
    if data is not None:
        b=backup/p;b.parent.mkdir(parents=True,exist_ok=True);b.write_bytes(data)
def put(p,data):
    p=root/p;p.parent.mkdir(parents=True,exist_ok=True)
    fd,f=tempfile.mkstemp(dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as out:out.write(data)
        os.chmod(f,(p.stat().st_mode&0o777) if p.exists() else 0o644);os.replace(f,p)
    finally:
        if os.path.exists(f):os.unlink(f)
for p,data in orig.items():
    if ((root/p).read_bytes() if (root/p).is_file() else None)!=data:raise RuntimeError("Concurrent modification")
try:
    for p,s in mapping.items():put(p,s.encode())
    for cmd in ("config:clear","route:clear","view:clear"):run(["php","artisan",cmd])
    print(run(["php",str(here/"test_transactions.php")]),flush=True)
except BaseException:
    for p,data in orig.items():
        if data is None:(root/p).unlink(missing_ok=True)
        else:put(p,data)
    for cmd in ("config:clear","route:clear","view:clear"):subprocess.run(["php","artisan",cmd],cwd=root)
    print("DIRECT_OSL_INTEGRATION_ROLLBACK_RESTORED",flush=True);raise
print("DIRECT_OSL_INTEGRATION_STAGING_PASS; EXTERNAL_POSTING_DISABLED; BACKUP="+str(backup),flush=True)

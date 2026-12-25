#!/usr/bin/env python3
"""Staging-only source install with transactional verification and rollback."""
import os,pathlib,stat,subprocess,sys,tempfile
root=pathlib.Path(sys.argv[1]).resolve();here=pathlib.Path(__file__).resolve().parent
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP staging root")
R="routes/web.php";V="resources/views/customer-journals/index.blade.php"
C="app/Http/Controllers/Web/AdminDirectOslJournalReversalController.php"
I="resources/views/customer-journals/direct-osl-index.blade.php"
S="resources/views/customer-journals/direct-osl-show.blade.php"
old={p:(root/p).read_bytes() if (root/p).exists() else None for p in (R,V,C,I,S)}
if old[R] is None or old[V] is None:raise RuntimeError("Existing journal module missing")
if any(old[p] is not None for p in (C,I,S)):raise RuntimeError("STOP journal reversal already installed or partial")
routes=old[R].decode();view=old[V].decode()
anchor=[x for x in routes.splitlines() if "->name('erp.customer-journals.reverse')" in x]
if len(anchor)!=1 or "erp.customer-journals.direct-osl." in routes:raise RuntimeError("STOP journal route anchor")
cls=r"\App\Http\Controllers\Web\AdminDirectOslJournalReversalController::class"
extra="\n".join([
"    Route::get('/payments/journals/direct-osl', ["+cls+",'index'])->name('erp.customer-journals.direct-osl.index');",
"    Route::get('/payments/journals/direct-osl/{invoice}', ["+cls+",'show'])->whereNumber('invoice')->name('erp.customer-journals.direct-osl.show');",
"    Route::post('/payments/journals/direct-osl/{invoice}', ["+cls+",'store'])->whereNumber('invoice')->name('erp.customer-journals.direct-osl.store');"])
routes=routes.replace(anchor[0],anchor[0]+"\n"+extra,1)
a='<div class="jv"><h1>Journal Voucher — Customer Accounts</h1>'
if view.count(a)!=1:raise RuntimeError("STOP journal view anchor")
view=view.replace(a,a+'\n<div style="display:flex;justify-content:flex-end;margin:8px 0"><a class="btn" href="{{ route(\'erp.customer-journals.direct-osl.index\') }}">Direct OSL Reversal / Against Reference</a></div>',1)
new={R:routes.encode(),V:view.encode(),C:(here/pathlib.Path(C).name).read_bytes(),I:(here/"index.blade.php").read_bytes(),S:(here/"show.blade.php").read_bytes()}
def run(args):
    r=subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=180)
    if r.returncode:
        print("VALIDATION_FAILED",args[0],r.returncode,flush=True)
        # Do not leak bindings or customer data into public workflow logs.
        for line in (r.stdout+r.stderr).splitlines():
            if line.startswith("OSL_JOURNAL_") or "Parse error" in line:print(line[:300],flush=True)
        raise RuntimeError("Command failed")
    return r.stdout
def put(rel,data):
    p=root/rel;p.parent.mkdir(parents=True,exist_ok=True)
    fd,n=tempfile.mkstemp(dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as f:f.write(data)
        os.chmod(n,stat.S_IMODE(p.stat().st_mode) if p.exists() else 0o644);os.replace(n,p)
    finally:
        if os.path.exists(n):os.unlink(n)
with tempfile.TemporaryDirectory() as tmp:
    d=pathlib.Path(tmp)
    for i,(p,data) in enumerate(new.items()):
        f=d/("src"+str(i)+".php");f.write_bytes(data)
        if p.endswith(".blade.php"):
            c=d/("compiled"+str(i)+".php")
            run(["php","-r",r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],\Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1])));",str(f),str(c)]);f=c
        run(["php","-l",str(f)])
    run(["php","-l",str(here/"verify.php")])
print("OSL_JOURNAL_SOURCE_LINT_PASS",flush=True)
backup=pathlib.Path(tempfile.mkdtemp(prefix="direct-osl-journal-",dir=root/"storage/app"))
for p,data in old.items():
    if data is not None:
        b=backup/p;b.parent.mkdir(parents=True,exist_ok=True);b.write_bytes(data);os.chmod(b,0o600)
    if ((root/p).read_bytes() if (root/p).exists() else None)!=data:raise RuntimeError("STOP concurrent source edit")
try:
    for p,data in new.items():put(p,data)
    run(["php","artisan","route:clear"]);run(["php","artisan","view:clear"])
    out=run(["php",str(here/"verify.php")]);print(out,flush=True)
    for marker in ("OSL_JOURNAL_REGISTER_AND_EXISTING_REVERSAL_RENDER_PASS","OSL_JOURNAL_FULL_REVERSAL_DUPLICATE_GUARD_ROLLBACK_TEST_PASS","OSL_JOURNAL_TEST_FINANCIAL_ROWS_ROLLED_BACK"):
        if marker not in out:raise RuntimeError("Missing acceptance marker")
except BaseException:
    for p,data in old.items():
        if data is None:(root/p).unlink(missing_ok=True)
        else:put(p,data)
    for cmd in ("route:clear","view:clear"):subprocess.run(["php","artisan",cmd],cwd=root)
    print("OSL_JOURNAL_SOURCE_ROLLBACK",flush=True);raise
print("OSL_JOURNAL_STAGING_PASS; NO_TEST_FINANCIAL_ROWS_RETAINED; INTERNAL_SUBLEDGER_ONLY",flush=True)

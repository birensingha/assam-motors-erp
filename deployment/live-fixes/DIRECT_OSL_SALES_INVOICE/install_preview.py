#!/usr/bin/env python3
"""Install protected GET-only Direct OSL entry preview; no migration or posting."""
import argparse,pathlib,subprocess,tempfile,os,shutil
p=argparse.ArgumentParser();p.add_argument("root",type=pathlib.Path);p.add_argument("--apply",action="store_true");a=p.parse_args()
root=a.root.resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP wrong staging root")
pkg=pathlib.Path(__file__).resolve().parent/"payload"
routes=root/"routes/web.php";register=root/"resources/views/sales-register/index.blade.php"
controller=root/"app/Http/Controllers/Web/DirectOslInvoiceController.php"
form=root/"resources/views/direct-osl-sales/create.blade.php"
orig={p:p.read_bytes() for p in (routes,register)}
if controller.exists() or form.exists():raise SystemExit("STOP existing preview source")
anchor=b"    Route::get('/sales-register', [\\App\\Http\\Controllers\\Web\\AdminUnifiedSalesRegisterController::class,'index'])->name('erp.sales-register.index');"
if orig[routes].count(anchor)!=1:raise SystemExit("STOP sales route anchor")
route=b"\n    // DIRECT_OSL_PREVIEW: GET only, no financial posting route.\n    Route::get('/direct-osl-sales/create', [\\App\\Http\\Controllers\\Web\\DirectOslInvoiceController::class,'create'])->name('erp.direct-osl-sales.create');"
viewanchor=b"@section('content')"
if orig[register].count(viewanchor)!=1:raise SystemExit("STOP sales view anchor")
link=b"""
{{-- DIRECT_OSL_PREVIEW --}}
<div style="display:flex;justify-content:flex-end;gap:8px;margin:8px 0">
<a href="{{ route('erp.direct-osl-sales.create') }}" class="btn primary">+ New Direct OSL Sale (Preview)</a>
</div>
"""
new={routes:orig[routes].replace(anchor,anchor+route,1),register:orig[register].replace(viewanchor,viewanchor+link,1),controller:(pkg/"DirectOslInvoiceController.php").read_bytes(),form:(pkg/"create.blade.php").read_bytes()}
if b"'postingEnabled'=>false" not in new[controller] or b"Route::post('/direct-osl-sales" in new[routes]:raise SystemExit("STOP posting gate")
# The POST handler remains inaccessible. No database migration, write or route for it.
def run(args):
    r=subprocess.run(args,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=120)
    if r.returncode:
        print("COMMAND_FAILED",args[0],r.returncode,flush=True);raise RuntimeError("validation failed")
    return r.stdout
def validate(d):
    with tempfile.TemporaryDirectory() as td:
        t=pathlib.Path(td)
        php=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],\Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1])));"""
        for i,(path,data) in enumerate(d.items()):
            src=t/("source"+str(i)+".php");src.write_bytes(data)
            if path.name.endswith(".blade.php"):
                compiled=t/("compiled"+str(i)+".php");run(["php","-r",php,str(src),str(compiled)]);src=compiled
            run(["php","-l",str(src)])
def install(p,data):
    p.parent.mkdir(parents=True,exist_ok=True)
    fd,n=tempfile.mkstemp(dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as out:out.write(data)
        if p.exists():shutil.copymode(p,n)
        else:os.chmod(n,0o644)
        os.replace(n,p)
    finally:
        if os.path.exists(n):os.unlink(n)
validate(new)
print("DIRECT_OSL_PREVIEW_SOURCE_PREFLIGHT_PASS",flush=True)
if not a.apply:raise SystemExit(0)
if any(p.read_bytes()!=data for p,data in orig.items()) or controller.exists() or form.exists():raise SystemExit("STOP concurrent source change")
backup=pathlib.Path(tempfile.mkdtemp(prefix="direct-osl-preview-",dir=root/"storage/app"))
for p,data in orig.items(): (backup/p.name).write_bytes(data)
probe=r"""<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
    $route=Route::getRoutes()->getByName('erp.direct-osl-sales.create');
    if(!$route || $route->getActionName()!=='App\Http\Controllers\Web\DirectOslInvoiceController@create' || !in_array('GET',$route->methods()))throw new RuntimeException('Missing GET route');
    if(Route::has('erp.direct-osl-sales.store'))throw new RuntimeException('Unexpected posting route');
    $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin());
    if(!$admin)throw new RuntimeException('Admin test fixture missing');
    $r=\Illuminate\Http\Request::create('/erp/direct-osl-sales/create','GET');
    $r->setUserResolver(fn()=>$admin);
    $app->instance('request',$r);
    $session=$app->make('session')->driver();$session->start();$r->setLaravelSession($session);
    \Illuminate\Support\Facades\Auth::setUser($admin);
    $app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
    $c=$app->make(\App\Http\Controllers\Web\DirectOslInvoiceController::class);
    $view=$c->create($r);$data=$view->getData();
    if($data['postingEnabled']!==false || $data['services']->isEmpty())throw new RuntimeException('Preview data missing');
    $html=$view->render();
    foreach(['Direct OSL Sales Invoice','vehicle_reg_no','vehicle_make','vehicle_model','vehicle_variant','odometer_km','dosl-save','Preview only'] as $needle)
        if(!str_contains($html,$needle))throw new RuntimeException('Missing preview control');
    if(!preg_match('/id="dosl-save"[^>]*disabled/',$html))throw new RuntimeException('Save must remain disabled');
    $unauth=\Illuminate\Http\Request::create('/erp/direct-osl-sales/create','GET');
    $unauth->setUserResolver(fn()=>null);
    try{$c->create($unauth);throw new RuntimeException('Unauthorised preview unexpectedly succeeded');}
    catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){if($e->getStatusCode()!==403)throw $e;}
    echo 'DIRECT_OSL_ADMIN_PREVIEW_RENDER_PASS; POST_DISABLED; NO_JOB_CARD_OR_DB_WRITES';
}finally{DB::rollBack();}
"""
try:
    for p,data in new.items():install(p,data)
    run(["php","artisan","route:clear"]);run(["php","artisan","view:clear"])
    with tempfile.TemporaryDirectory() as td:
        f=pathlib.Path(td)/"probe.php";f.write_text(probe)
        result=run(["php",str(f)])
        if b"DIRECT_OSL_ADMIN_PREVIEW_RENDER_PASS" not in result:raise RuntimeError("Missing preview verification")
        print(result.decode(),flush=True)
except BaseException:
    for p,data in orig.items():install(p,data)
    for p in (controller,form):
        if p.exists():p.unlink()
    subprocess.run(["php","artisan","route:clear"],cwd=root);subprocess.run(["php","artisan","view:clear"],cwd=root)
    print("DIRECT_OSL_PREVIEW_ROLLBACK_RESTORED",flush=True);raise
print("DIRECT_OSL_PREVIEW_STAGING_PASS; SAVE_DISABLED; BACKUP="+str(backup),flush=True)

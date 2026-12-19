#!/usr/bin/env python3
"""Staging only. Activate after guarded tax snapshot migration and actual rollback tests."""
import pathlib,sys,tempfile,subprocess,os
root=pathlib.Path(sys.argv[1]).resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP wrong root")
here=pathlib.Path(__file__).resolve().parent;pkg=here/"payload"
cfg="config/direct_osl.php"
reg="resources/views/sales-register/index.blade.php"
mapping={
"app/Http/Controllers/Web/DirectOslInvoiceController.php":(pkg/"DirectOslInvoiceController.php").read_bytes(),
cfg:(pkg/"direct_osl.php").read_bytes(),
}
for n in ("create","show","print","credit-note"):
    mapping["resources/views/direct-osl-sales/"+n+".blade.php"]=(pkg/(n+".blade.php")).read_bytes()
orig={p:(root/p).read_bytes() for p in [*mapping,reg]}
if b"'posting_enabled'=>false" not in orig[cfg]:raise SystemExit("STOP expected locked integration")
if orig[reg].count(b"+ New Direct OSL Sale (Preview)")!=1:raise SystemExit("STOP sales link mismatch")
if b"'posting_enabled'=>false" not in mapping[cfg]:raise SystemExit("STOP candidate config not locked")
mapping[reg]=orig[reg].replace(b"+ New Direct OSL Sale (Preview)",b"+ New Direct OSL Sale",1)
def run(args):
    r=subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=180)
    if r.returncode:
        # Avoid exposing SQL bindings or customer details from error logs.
        for l in (r.stdout+r.stderr).splitlines():
            if l.startswith("DIRECT_OSL_") or l.startswith("STOP ") or "Parse error" in l:print(l[:300],flush=True)
        print("VALIDATION_FAILED",args[0],r.returncode,flush=True)
        raise RuntimeError("Failed command")
    return r.stdout
def put(p,data):
    p=root/p
    fd,f=tempfile.mkstemp(dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as out:out.write(data)
        os.chmod(f,p.stat().st_mode&0o777);os.replace(f,p)
    finally:
        if os.path.exists(f):os.unlink(f)
with tempfile.TemporaryDirectory() as d:
    d=pathlib.Path(d)
    php=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],\Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1])));"""
    for i,(p,data) in enumerate(mapping.items()):
        f=d/("src"+str(i)+".php");f.write_bytes(data)
        if p.endswith(".blade.php"):
            c=d/("compiled"+str(i)+".php");run(["php","-r",php,str(f),str(c)]);f=c
        run(["php","-l",str(f)])
    run(["php","-l",str(here/"test_transactions.php")])
print("DIRECT_OSL_TAX_RELEASE_PREFLIGHT_PASS",flush=True)
backup=pathlib.Path(tempfile.mkdtemp(prefix="direct-osl-activation-",dir=root/"storage/app"))
for p,data in orig.items():
    f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(data);os.chmod(f,0o600)
for p,data in orig.items():
    if (root/p).read_bytes()!=data:raise RuntimeError("Concurrent source change")
ddl=r"""<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
if(config('direct_osl.posting_enabled')!==false)throw new RuntimeException('Posting gate not locked');
if(DB::table('direct_osl_invoice_details')->exists()||DB::table('direct_osl_invoice_lines')->exists()||DB::table('direct_invoice_requests')->where('source_kind','DIRECT_OSL')->exists())throw new RuntimeException('Unexpected direct OSL financial rows');
file_put_contents($argv[1].'/direct_osl_invoice_details.schema.json',json_encode((array)DB::selectOne('SHOW CREATE TABLE direct_osl_invoice_details'),JSON_THROW_ON_ERROR),LOCK_EX);
$fields=['customer_gstin','customer_address','place_of_supply_code','place_of_supply_name'];
$present=array_filter($fields,fn($c)=>Schema::hasColumn('direct_osl_invoice_details',$c));
if(count($present)!==0 && count($present)!==4)throw new RuntimeException('Partial tax snapshot schema');
if(count($present)===0){
    Schema::table('direct_osl_invoice_details',function(Blueprint $t){
        $t->string('customer_gstin',15)->nullable();$t->text('customer_address')->nullable();
        $t->string('place_of_supply_code',2);$t->string('place_of_supply_name',100);
    });
}
foreach($fields as $c)if(!Schema::hasColumn('direct_osl_invoice_details',$c))throw new RuntimeException('Tax snapshot schema incomplete');
echo 'DIRECT_OSL_TAX_SCHEMA_PASS; NO_BUSINESS_ROWS_CHANGED'.PHP_EOL;
"""
preview=r"""<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
if(config('direct_osl.posting_enabled')!==false)throw new RuntimeException('Expected locked gate');
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try {
    config(['direct_osl.posting_enabled'=>true]);
    $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin());
    if(!$admin)throw new RuntimeException('Missing admin fixture');
    $r=\Illuminate\Http\Request::create('/erp/direct-osl-sales/create','GET');$r->setUserResolver(fn()=>$admin);$app->instance('request',$r);
    $session=$app->make('session')->driver();$session->start();$r->setLaravelSession($session);Auth::setUser($admin);
    $app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
    $html=$app->make(\App\Http\Controllers\Web\DirectOslInvoiceController::class)->create($r)->render();
    foreach(['name="place_of_supply"','name="confirmed_tax"','id="dosl-save"','Save &amp; Generate Invoice','vehicle_reg_no'] as $n)if(!str_contains($html,$n))throw new RuntimeException('Missing active control');
    if(preg_match('/id="dosl-save"[^>]*disabled/',$html)||str_contains($html,'Preview only —'))throw new RuntimeException('Unexpected locked UI');
    if(!Route::has('erp.direct-osl-sales.store')||!Route::has('erp.direct-osl-sales.credit-note.post'))throw new RuntimeException('Missing POST route');
    echo 'DIRECT_OSL_ACTIVE_FORM_RENDER_PASS'.PHP_EOL;
}finally{DB::rollBack();}
"""
try:
    with tempfile.TemporaryDirectory() as d:
        f=pathlib.Path(d)/"ddl.php";f.write_text(ddl);print(run(["php",str(f),str(backup)]),end="",flush=True)
        for p,data in mapping.items():put(p,data)
        for cmd in ("config:clear","view:clear","route:clear"):run(["php","artisan",cmd])
        out=run(["php",str(here/"test_transactions.php")]);print(out,flush=True)
        if "DIRECT_OSL_ROLLBACK_TRANSACTION_PASS" not in out or "DIRECT_OSL_FULL_RECEIPT_PASS" not in out:raise RuntimeError("Missing mandatory test result")
        f=pathlib.Path(d)/"preview.php";f.write_text(preview);out=run(["php",str(f)]);print(out,flush=True)
        if "DIRECT_OSL_ACTIVE_FORM_RENDER_PASS" not in out:raise RuntimeError("Missing UI gate check")
    enabled=mapping[cfg].replace(b"'posting_enabled'=>false",b"'posting_enabled'=>true",1)
    put(cfg,enabled)
    run(["php","artisan","config:clear"])
    php=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();if(config('direct_osl.posting_enabled')!==true)exit(7);echo 'DIRECT_OSL_POSTING_ENABLED_CONFIRMED';"""
    print(run(["php","-r",php]),flush=True)
except BaseException:
    # Restore locked source first; additive empty tax snapshot columns are retained.
    put(cfg,orig[cfg])
    for p,data in orig.items():
        if p!=cfg:put(p,data)
    for cmd in ("config:clear","view:clear","route:clear"):subprocess.run(["php","artisan",cmd],cwd=root)
    print("DIRECT_OSL_ACTIVATION_ROLLBACK; POSTING_DISABLED; ADDITIVE_SCHEMA_MAY_REMAIN; BACKUP="+str(backup),flush=True)
    raise
print("DIRECT_OSL_FINAL_STAGING_ACTIVATION_PASS; BACKUP="+str(backup),flush=True)

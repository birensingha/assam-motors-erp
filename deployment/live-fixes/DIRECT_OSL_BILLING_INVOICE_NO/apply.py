#!/usr/bin/env python3
"""Display original invoice number in the Direct OSL billing card; staging only."""
import pathlib,sys,subprocess,tempfile,os,stat
root=pathlib.Path(sys.argv[1]).resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP staging root")
p=root/"resources/views/direct-osl-sales/show.blade.php"
old=p.read_bytes()
anchor=b'   <div><span class="muted">Invoice Date</span>'
if old.count(anchor)!=1:raise RuntimeError("STOP billing card anchor")
new=old.replace(anchor,b'   <div><span class="muted">Invoice No.</span><strong style="display:block">{{ $inv->invoice_no }}</strong></div>\n'+anchor,1)
def run(args):
    r=subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=120)
    if r.returncode:raise RuntimeError("Validation failed "+args[0])
    return r.stdout
def put(data):
    fd,n=tempfile.mkstemp(dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as f:f.write(data)
        os.chmod(n,stat.S_IMODE(p.stat().st_mode));os.replace(n,p)
    finally:
        if os.path.exists(n):os.unlink(n)
probe=r"""<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
    $inv=DB::table('invoices')->where('id',54)->where('invoice_no','INV-2026-00054')->where('vehicle_reg_no','AS01EN6471')->first();
    if(!$inv)throw new RuntimeException('Target missing');
    $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin());
    $req=\Illuminate\Http\Request::create('/erp/invoices/54','GET');$req->setUserResolver(fn()=>$admin);$app->instance('request',$req);
    $session=$app->make('session')->driver();$session->start();$req->setLaravelSession($session);
    \Illuminate\Support\Facades\Auth::setUser($admin);
    $app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
    $html=$app->make(\App\Http\Controllers\Web\AdminJobCardLifecyclePageController::class)->showInvoice($req,54)->render();
    if(!preg_match('~Customer / Billing.*?Invoice No\.</span><strong[^>]*>INV-2026-00054</strong>~s',$html))throw new RuntimeException('Invoice number missing from billing panel');
    echo 'DIRECT_OSL_BILLING_INVOICE_NO_PASS; NO_DB_WRITES'.PHP_EOL;
}finally{DB::rollBack();}
"""
with tempfile.TemporaryDirectory() as td:
    d=pathlib.Path(td);f=d/"view.blade.php";f.write_bytes(new);c=d/"compiled.php"
    run(["php","-r",r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],\Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1])));""",str(f),str(c)]);run(["php","-l",str(c)])
    if p.read_bytes()!=old:raise RuntimeError("STOP concurrent edit")
    backup=pathlib.Path(tempfile.mkdtemp(prefix="direct-osl-invoice-no-",dir=root/"storage/app"));(backup/"show.blade.php").write_bytes(old)
    try:
        put(new);run(["php","artisan","view:clear"])
        test=d/"test.php";test.write_text(probe);print(run(["php",str(test)]),flush=True)
    except BaseException:
        put(old);subprocess.run(["php","artisan","view:clear"],cwd=root);print("DIRECT_OSL_BILLING_INVOICE_NO_ROLLBACK",flush=True);raise
    print("DIRECT_OSL_BILLING_INVOICE_NO_STAGING_PASS",flush=True)

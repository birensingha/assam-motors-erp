#!/usr/bin/env python3
"""Guarded source-only deployment. Never changes invoice or ledger rows."""
import os, pathlib, subprocess, sys, tempfile, stat, shutil
root=pathlib.Path(sys.argv[1]).resolve()
baseline=pathlib.Path(sys.argv[2]).resolve()
here=pathlib.Path(__file__).resolve().parent
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():
    raise SystemExit("STOP invalid staging root")
pairs={
    "app/Http/Controllers/Web/DirectOslInvoiceController.php":"DirectOslInvoiceController.php",
    "resources/views/direct-osl-sales/show.blade.php":"show.blade.php",
}
orig={p:(root/p).read_bytes() for p in pairs}
new={p:(here/"payload"/n).read_bytes() for p,n in pairs.items()}
for p,n in pairs.items():
    allowed=[(baseline/n).read_bytes(),new[p]]
    if n=="show.blade.php":
        anchor=b'   <div><span class="muted">Invoice Date</span>'
        if allowed[0].count(anchor)!=1:raise RuntimeError("Unexpected baseline view")
        allowed.append(allowed[0].replace(anchor,b'   <div><span class="muted">Invoice No.</span><strong style="display:block">{{ $inv->invoice_no }}</strong></div>\n'+anchor,1))
    if orig[p] not in allowed:raise RuntimeError("STOP unreviewed source changes: "+p)
def run(args):
    r=subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=150)
    if r.returncode:
        print("COMMAND_FAILED",args[0],r.returncode,flush=True)
        raise RuntimeError("Validation failed")
    return r.stdout
def put(rel,data):
    p=root/rel
    fd,n=tempfile.mkstemp(dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as f:f.write(data)
        os.chmod(n,stat.S_IMODE(p.stat().st_mode))
        os.replace(n,p)
    finally:
        if os.path.exists(n):os.unlink(n)
probe=r"""<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
    $id=54;
    $inv=DB::table('invoices')->where('id',$id)->where('invoice_no','INV-2026-00054')->whereNull('job_card_id')->first();
    if(!$inv || !DB::table('direct_invoice_requests')->where('invoice_id',$id)->where('source_kind','DIRECT_OSL')->exists())throw new RuntimeException('Target/source not verified');
    $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin());
    if(!$admin)throw new RuntimeException('Admin test fixture unavailable');
    $session=$app->make('session')->driver();$session->start();Auth::setUser($admin);
    $app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
    $req=\Illuminate\Http\Request::create('/erp/invoices/54','GET');$req->setUserResolver(fn()=>$admin);$req->setLaravelSession($session);$app->instance('request',$req);
    $controller=$app->make(\App\Http\Controllers\Web\AdminJobCardLifecyclePageController::class);
    $view=$controller->showInvoice($req,$id);
    $data=$view->getData();$html=$view->render();
    if(!str_contains($html,'INV-2026-00054'))throw new RuntimeException('Invoice identity absent');
    $missing=!DB::table('direct_osl_invoice_details')->where('invoice_id',$id)->exists()||!DB::table('direct_osl_invoice_lines')->where('invoice_id',$id)->exists();
    if($missing){
        $reversed=strtolower((string)$inv->status)==='reversed' && DB::table('customer_ledger')->where('invoice_id',$id)->where('reference_type','OSL_RECOVERY')->exists();
        $expected=$reversed?'Internal accounting reversal posted.':'Original invoice snapshot incomplete.';
        if(empty($data['snapshotIssues'])||!str_contains($html,$expected)||str_contains($html,'Post Credit Note'))throw new RuntimeException('Recovery screen guards failed');
        try{$controller->printInvoice($req,$id);throw new RuntimeException('Incomplete print was allowed');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){if($e->getStatusCode()!==409)throw $e;}
        echo 'DIRECT_OSL_54_RECOVERY_READ_ONLY_RENDER_PASS'.PHP_EOL;
    }else{
        if(!empty($data['snapshotIssues'])||str_contains($html,'Original invoice snapshot incomplete.'))throw new RuntimeException('Complete invoice regression');
        echo 'DIRECT_OSL_54_COMPLETE_RENDER_PASS'.PHP_EOL;
    }
    // Verify an unrelated complete Direct OSL invoice, if present.
    $other=DB::table('direct_invoice_requests as r')->join('invoices as i','i.id','=','r.invoice_id')->where('r.source_kind','DIRECT_OSL')->where('i.id','<>',$id)->whereNull('i.job_card_id')->whereExists(fn($q)=>$q->selectRaw('1')->from('direct_osl_invoice_details as d')->whereColumn('d.invoice_id','i.id'))->whereExists(fn($q)=>$q->selectRaw('1')->from('direct_osl_invoice_lines as l')->whereColumn('l.invoice_id','i.id'))->value('i.id');
    if($other){
        $otherView=$controller->showInvoice($req,(int)$other);
        if(!empty($otherView->getData()['snapshotIssues'])||!str_contains($otherView->render(),'OSL Service Details'))throw new RuntimeException('Complete invoice regression');
        echo 'DIRECT_OSL_OTHER_COMPLETE_RENDER_PASS'.PHP_EOL;
    }else echo 'DIRECT_OSL_OTHER_COMPLETE_RENDER_NOT_AVAILABLE'.PHP_EOL;
}finally{DB::rollBack();}
"""
with tempfile.TemporaryDirectory() as td:
    d=pathlib.Path(td)
    for i,(p,data) in enumerate(new.items()):
        f=d/("src"+str(i)+".php");f.write_bytes(data)
        if p.endswith(".blade.php"):
            compiled=d/"compiled.php"
            php=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],\Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1])));"""
            run(["php","-r",php,str(f),str(compiled)]);f=compiled
        run(["php","-l",str(f)])
    print("DIRECT_OSL_RECOVERY_SOURCE_LINT_PASS",flush=True)
    if "--apply" not in sys.argv:raise SystemExit(0)
    # No financial or schema changes; ensure exact source preconditions and create backups.
    backup=pathlib.Path(tempfile.mkdtemp(prefix="direct-osl-recovery-",dir=root/"storage/app"))
    for p,data in orig.items():
        b=backup/p;b.parent.mkdir(parents=True,exist_ok=True);b.write_bytes(data);os.chmod(b,0o600)
    if any((root/p).read_bytes()!=data for p,data in orig.items()):raise RuntimeError("STOP concurrent source change")
    try:
        for p,data in new.items():put(p,data)
        run(["php","artisan","view:clear"])
        f=d/"probe.php";f.write_text(probe)
        out=run(["php",str(f)])
        if not any(x in out for x in ("DIRECT_OSL_54_RECOVERY_READ_ONLY_RENDER_PASS","DIRECT_OSL_54_COMPLETE_RENDER_PASS")):raise RuntimeError("Missing render proof")
        print(out,flush=True)
    except BaseException:
        for p,data in orig.items():put(p,data)
        subprocess.run(["php","artisan","view:clear"],cwd=root)
        print("DIRECT_OSL_RECOVERY_SOURCE_ROLLBACK",flush=True);raise
    print("DIRECT_OSL_RECOVERY_STAGING_SOURCE_PASS; NO_DB_WRITES",flush=True)

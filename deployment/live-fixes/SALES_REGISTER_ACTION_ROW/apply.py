#!/usr/bin/env python3
"""Sales Register header only: three equal-height sale actions, no accounting changes."""
import pathlib,sys,subprocess,tempfile,os,stat
root=pathlib.Path(sys.argv[1]).resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP wrong staging root")
p=root/"resources/views/sales-register/index.blade.php"
if p.is_symlink():raise SystemExit("STOP symlink")
old=p.read_bytes()
s=old.decode()
def once(s,a,b):
    if s.count(a)!=1:raise RuntimeError("STOP unexpected source anchor: "+a[:90])
    return s.replace(a,b,1)
s=once(s,'''{{-- DIRECT_OSL_PREVIEW --}}
<div style="display:flex;justify-content:flex-end;gap:8px;margin:8px 0">
<a href="{{ route('erp.direct-osl-sales.create') }}" class="btn primary">+ New Direct OSL Sale</a>
</div>
''',"")
s=once(s,'''    <a href="{{ route('erp.counter-sales.create') }}">+ New Counter Parts Sale</a>
''',"")
s=once(s,'''  {{-- AM259_SERVICE_SALES_LINKS: dedicated invoiced Labour and Outside Labour sales. --}}''','''  {{-- AM_SALES_ACTIONS_20261214: same-row sales navigation, GET only. --}}
  <nav class="am-sales-actions" aria-label="Sales actions">
    <a href="{{ route('erp.counter-sales.index') }}">Counter Invoice Register</a>
    <a href="{{ route('erp.direct-osl-sales.create') }}">Direct OSL Sale</a>
    <a href="{{ route('erp.counter-sales.create') }}">Counter / Direct Sale</a>
  </nav>
  {{-- AM259_SERVICE_SALES_LINKS: dedicated invoiced Labour and Outside Labour sales. --}}''')
s=once(s,".am252-stats{display:grid;",'''.am-sales-actions{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:8px 0 12px}
.am-sales-actions a{display:flex;align-items:center;justify-content:center;min-height:38px;padding:8px 10px;text-align:center;background:#12548f;color:#fff;border:1px solid #12548f;border-radius:8px;text-decoration:none;font-size:12px;font-weight:750;line-height:1.25}
.am-sales-actions a:hover{background:#173b6b;border-color:#173b6b}
.am-sales-actions a:focus-visible{outline:2px solid #173b6b;outline-offset:2px}
@media(max-width:600px){.am-sales-actions{gap:5px}.am-sales-actions a{padding:6px 4px;font-size:11px}}
.am252-stats{display:grid;''')
# Protect financial rows, filter form and reports: exact suffix from stats block.
if s[s.index('  <div class="am252-stats">'):]!=old.decode()[old.decode().index('  <div class="am252-stats">'):]:raise RuntimeError("STOP accounting display changed")
new=s.encode()
def run(args):
    r=subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=120)
    if r.returncode:
        print("FAILED",args[0],r.returncode,flush=True)
        for line in (r.stdout+r.stderr).splitlines():
            if line.startswith("SALES_ACTIONS_") or line.startswith("STOP ") or "Parse error" in line:print(line[:300],flush=True)
        raise RuntimeError("validation command failed")
    return r.stdout
probe=r"""<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;use Illuminate\Support\Facades\Route;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try{
    $expected=['Counter Invoice Register'=>'erp.counter-sales.index','Direct OSL Sale'=>'erp.direct-osl-sales.create','Counter / Direct Sale'=>'erp.counter-sales.create'];
    foreach($expected as $label=>$name){
        $r=Route::getRoutes()->getByName($name);
        if(!$r||!in_array('GET',$r->methods()))throw new RuntimeException('Missing GET route');
    }
    $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin());
    if(!$admin)throw new RuntimeException('No admin fixture');
    $req=\Illuminate\Http\Request::create('/erp/sales-register','GET');
    $req->setUserResolver(fn()=>$admin);$app->instance('request',$req);
    $session=$app->make('session')->driver();$session->start();$req->setLaravelSession($session);
    \Illuminate\Support\Facades\Auth::setUser($admin);
    $app->make('view')->share('errors',new \Illuminate\Support\ViewErrorBag);
    $view=$app->make(\App\Http\Controllers\Web\AdminUnifiedSalesRegisterController::class)->index($req);
    $html=$view->render();
    if(!preg_match('~<nav class="am-sales-actions"[^>]*>(.*?)</nav>~s',$html,$m))throw new RuntimeException('Missing single action nav');
    if(substr_count($m[1],'<a ')!==3)throw new RuntimeException('Expected exactly three sale links');
    foreach($expected as $label=>$name){
        if(!str_contains($m[1],$label)||!str_contains($m[1],route($name)))throw new RuntimeException('Action label or destination missing');
    }
    if(str_contains($html,'+ New Direct OSL Sale')||str_contains($html,'+ New Counter Parts Sale'))throw new RuntimeException('Duplicate old action');
    foreach(['Labour / ROT Sales Register','OSL Sales Register','Gross Sales','Credit Notes (Less)','Net Sales'] as $n)if(!str_contains($html,$n))throw new RuntimeException('Existing section missing');
    if(config('direct_osl.posting_enabled')!==true)throw new RuntimeException('Direct OSL posting gate changed');
    echo 'SALES_ACTIONS_RENDER_PASS; THREE_GET_LINKS; EXISTING_REPORTS_PRESERVED; DIRECT_OSL_ACTIVE'.PHP_EOL;
}finally{DB::rollBack();}
"""
def put(data):
    fd,n=tempfile.mkstemp(dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as f:f.write(data)
        os.chmod(n,stat.S_IMODE(p.stat().st_mode));os.replace(n,p)
    finally:
        if os.path.exists(n):os.unlink(n)
with tempfile.TemporaryDirectory() as td:
    d=pathlib.Path(td);src=d/"source.blade.php";src.write_bytes(new);compiled=d/"compiled.php"
    php=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],\Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1])));"""
    run(["php","-r",php,str(src),str(compiled)]);run(["php","-l",str(compiled)])
    print("SALES_ACTIONS_PREFLIGHT_PASS; VIEW_ONLY",flush=True)
    if "--apply" not in sys.argv:raise SystemExit(0)
    if p.read_bytes()!=old:raise RuntimeError("STOP concurrent source change")
    backup=pathlib.Path(tempfile.mkdtemp(prefix="sales-actions-",dir=root/"storage/app"))
    (backup/"index.blade.php").write_bytes(old)
    try:
        put(new);run(["php","artisan","view:clear"])
        test=d/"probe.php";test.write_text(probe)
        out=run(["php",str(test)])
        if "SALES_ACTIONS_RENDER_PASS" not in out:raise RuntimeError("Missing test result")
        print(out,flush=True)
    except BaseException:
        put(old);subprocess.run(["php","artisan","view:clear"],cwd=root)
        print("SALES_ACTIONS_ROLLBACK_RESTORED",flush=True);raise
    print("SALES_ACTIONS_STAGING_PASS; NO_DB_WRITES; BACKUP="+str(backup),flush=True)

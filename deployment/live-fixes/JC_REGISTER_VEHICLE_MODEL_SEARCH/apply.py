#!/usr/bin/env python3
"""STAGING: include make/model in live register search. Existing DB search verified."""
import argparse, pathlib, re, subprocess, tempfile, os, shutil
p=argparse.ArgumentParser()
p.add_argument("root",type=pathlib.Path)
p.add_argument("--apply",action="store_true")
a=p.parse_args()
root=a.root.resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP wrong root")
v=root/"resources/views/job-cards/index.blade.php"
original=v.read_bytes()
vs=original.decode("utf8","surrogateescape")
service=(root/"app/Services/JobCardService.php").read_bytes()
for col in (b"vehicle_make",b"vehicle_model"):
    if b"->orWhere('"+col+b"','like',$like)" not in service:
        raise SystemExit("STOP: existing server make/model predicate missing")
viewmatch=list(re.finditer(r'data-search="\{\{[^"\n]+?\}\}"',vs))
if len(viewmatch)!=1:raise SystemExit("STOP unique data-search not found")
m=viewmatch[0];expr=m.group()
if "$r->vehicle_reg_no" not in expr or "$r->job_no" not in expr:raise SystemExit("STOP unexpected row search expression")
if "$r->vehicle_model" not in expr and "$r->vehicle_make" not in expr:
    new=expr.replace("$r->vehicle_reg_no","$r->vehicle_reg_no.' '.($r->vehicle_make??'').' '.($r->vehicle_model??'')",1)
    vs=vs[:m.start()]+new+vs[m.end():]
elif not ("$r->vehicle_model" in expr and "$r->vehicle_make" in expr):
    raise SystemExit("STOP partial client predicate")
vs=vs.replace('placeholder="Search JC / Vehicle / Customer / Invoice"','placeholder="Search JC / Vehicle No / Make / Model / Customer / Invoice"',1)
updated=vs.encode("utf8","surrogateescape")
php=r"""<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=\Illuminate\Support\Facades\DB::class;
$db::statement('SET TRANSACTION READ ONLY');
$db::beginTransaction();
try{
    $target=$db::table('job_cards')->where('vehicle_reg_no','AS01AW8400')->where('job_no','JC-20261122-00066')->first();
    if(!$target)throw new RuntimeException('Reported fixture missing');
    $svc=$app->make(\App\Services\JobCardService::class);
    foreach(['AS01AW8400','POLO','polo','olo','Volkswagen','JC-20261122-00066','RITURAJ'] as $q){
        $rows=$svc->search(['q'=>$q,'status'=>'','limit'=>400]);
        if(!$rows->contains(fn($r)=>(int)$r->id===(int)$target->id))throw new RuntimeException('Search fixture missing');
    }
    $rows=$svc->search(['q'=>'POLO','status'=>'open','limit'=>400]);
    if($rows->contains(fn($r)=>strtolower((string)$r->status)!=='open'))throw new RuntimeException('Status filter regression');
    $blade=file_get_contents($argv[1]);
    file_put_contents($argv[2],\Illuminate\Support\Facades\Blade::compileString($blade));
    if(!preg_match('/data-search="\{\{.*?\}\}"/',$blade,$m))throw new RuntimeException('Search attribute missing');
    $r=$target;$am62Inv=null;
    $html=\Illuminate\Support\Facades\Blade::render($m[0],['r'=>$r,'am62Inv'=>$am62Inv],true);
    foreach(['polo','volkswagen','as01aw8400','jc-20261122-00066','rituraj'] as $q)
        if(!str_contains(strtolower($html),$q))throw new RuntimeException('Client search index incomplete');
    echo 'SERVER_AND_CLIENT_SEARCH_PASS';
} finally {$db::rollBack();}
"""
def run(args):
    r=subprocess.run(args,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=120)
    if r.returncode:
        raise RuntimeError("Command failed: "+args[0]+" exit="+str(r.returncode))
    return r.stdout
def install(data):
    fd,name=tempfile.mkstemp(dir=v.parent)
    try:
        with os.fdopen(fd,"wb") as o:o.write(data)
        shutil.copymode(v,name);os.replace(name,v)
    finally:
        if os.path.exists(name):os.unlink(name)
with tempfile.TemporaryDirectory() as td:
    d=pathlib.Path(td);blade=d/v.name;probe=d/"verify.php";compiled=d/"compiled.php"
    blade.write_bytes(updated);probe.write_text(php)
    out=run(["php",str(probe),str(blade),str(compiled)])
    if b"SERVER_AND_CLIENT_SEARCH_PASS" not in out:raise SystemExit("STOP missing verification marker")
    run(["php","-l",str(compiled)])
    print("JC_MODEL_SEARCH_PREFLIGHT_PASS: POLO, polo, olo, Volkswagen, existing searches, status filter and Blade compile",flush=True)
    if not a.apply:raise SystemExit(0)
    if v.read_bytes()!=original:raise SystemExit("STOP concurrent edit")
    backup=pathlib.Path(tempfile.mkdtemp(prefix="jc-model-search-",dir=root/"storage/app"))
    shutil.copy2(v,backup/v.name)
    try:
        if updated!=original:install(updated)
        run(["php","artisan","view:clear"])
        out=run(["php",str(probe),str(v),str(compiled)])
        if b"SERVER_AND_CLIENT_SEARCH_PASS" not in out:raise RuntimeError("Postdeploy check failed")
        run(["php","-l",str(compiled)])
    except BaseException:
        install(original)
        subprocess.run(["php","artisan","view:clear"],cwd=root)
        print("ROLLBACK_RESTORED",flush=True);raise
    print("JC_MODEL_SEARCH_STAGING_PASS; NO_DATABASE_WRITES; BACKUP="+str(backup),flush=True)

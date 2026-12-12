#!/usr/bin/env python3
"""STAGING-only register search: existing search + vehicle make/model; no data writes."""
import argparse, pathlib, re, subprocess, tempfile, os, shutil, json
p=argparse.ArgumentParser()
p.add_argument("root",type=pathlib.Path)
p.add_argument("--apply",action="store_true")
a=p.parse_args()
root=a.root.resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP wrong root")
c=root/"app/Http/Controllers/Web/AdminJobCardPageController.php"
v=root/"resources/views/job-cards/index.blade.php"
original={f:f.read_bytes() for f in (c,v)}
cs=original[c].decode("utf8","surrogateescape")
vs=original[v].decode("utf8","surrogateescape")
marker="AM_JC_VEHICLE_MODEL_SEARCH_20261212"
start=re.search(r"\bpublic\s+function\s+index\s*\(",cs)
if not start:raise SystemExit("STOP index not found")
end=re.search(r"\n\s*(?:public|protected|private)\s+function\s+\w+\s*\(",cs[start.end():])
if not end:raise SystemExit("STOP index end not found")
stop=start.end()+end.start()
method=cs[start.start():stop]
# The active register already has a grouped OR search on registration, JC,
# customer and invoice. Extend that exact expression without changing filters.
if marker not in method:
    pattern=r"""->orWhere\(\s*(['"])((?:[A-Za-z_][A-Za-z0-9_]*\.)?)vehicle_reg_no\1\s*,\s*(['"])like\3\s*,\s*([^()\r\n]+?)\s*\)"""
    matches=list(re.finditer(pattern,method,re.I))
    if len(matches)!=1:
        print("STOP registration search anchor count="+str(len(matches)))
        for line in method.splitlines():
            if re.search(r"vehicle_reg_no|vehicle_make|vehicle_model|job_no|orWhere|where\(function|LIKE",line,re.I):
                print("INDEX_SOURCE",line[:220])
        raise SystemExit(2)
    m=matches[0]
    prefix=m.group(2); value=m.group(4).strip()
    # Only modify the search inside the existing nested predicate.
    prior=method[:m.start()]
    if not re.search(r"->where\(\s*(?:static\s+)?function\s*\(",prior) or "job_no" not in prior[-3000:]:
        raise SystemExit("STOP could not establish grouped search context")
    if not re.fullmatch(r"(?:\$[A-Za-z_]\w*|['\"]%['\"]\s*\.\s*\$[A-Za-z_]\w*\s*\.\s*['\"]%['\"])",value):
        raise SystemExit("STOP unsupported search binding")
    if re.search(r"->orWhere\(\s*['\"](?:\w+\.)?vehicle_(?:make|model)['\"]",method):
        raise SystemExit("STOP existing model/make predicate; inspect")
    extra="\n                    /* "+marker+" */\n                    ->orWhere('"+prefix+"vehicle_make','like',"+value+")\n                    ->orWhere('"+prefix+"vehicle_model','like',"+value+")"
    method=method[:m.end()]+extra+method[m.end():]
    cs=cs[:start.start()]+method+cs[stop:]
viewmatch=list(re.finditer(r'data-search="\{\{[^"\n]+?\}\}"',vs))
if len(viewmatch)!=1:raise SystemExit("STOP unique data-search not found")
m=viewmatch[0]
expr=m.group()
if "$r->vehicle_reg_no" not in expr or "$r->job_no" not in expr:raise SystemExit("STOP unexpected row search expression")
if "$r->vehicle_model" not in expr and "$r->vehicle_make" not in expr:
    new=expr.replace("$r->vehicle_reg_no","$r->vehicle_reg_no.' '.($r->vehicle_make??'').' '.($r->vehicle_model??'')",1)
    vs=vs[:m.start()]+new+vs[m.end():]
elif not ("$r->vehicle_model" in expr and "$r->vehicle_make" in expr):
    raise SystemExit("STOP partial client predicate")
# Keep all status filters, actions and financial routes unchanged.
vs=vs.replace('placeholder="Search JC / Vehicle / Customer / Invoice"','placeholder="Search JC / Vehicle No / Make / Model / Customer / Invoice"',1)
changed={c:cs.encode("utf8","surrogateescape"),v:vs.encode("utf8","surrogateescape")}
php=r"""<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if($argv[1]!=='current'){
    if(class_exists(\App\Http\Controllers\Web\AdminJobCardPageController::class,false))throw new RuntimeException('Controller already loaded');
    require $argv[1];
}
$db=\Illuminate\Support\Facades\DB::class;
$db::statement('SET TRANSACTION READ ONLY');
$db::beginTransaction();
try{
    $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin());
    if(!$admin)throw new RuntimeException('No active admin fixture');
    $target=$db::table('job_cards')->where('vehicle_reg_no','AS01AW8400')->where('job_no','JC-20261122-00066')->first();
    if(!$target)throw new RuntimeException('Reported fixture missing');
    $controller=$app->make(\App\Http\Controllers\Web\AdminJobCardPageController::class);
    $results=[];
    foreach(['','AS01AW8400','POLO','polo','olo','Volkswagen','JC-20261122-00066','RITURAJ'] as $q){
        $request=\Illuminate\Http\Request::create('/erp/job-cards','GET',['q'=>$q]);
        $request->setUserResolver(fn()=>$admin);
        $view=$controller->index($request);
        $data=$view->getData();
        if(!isset($data['rows']))throw new RuntimeException('Register rows missing');
        $ids=collect($data['rows'])->map(fn($r)=>(int)$r->id)->values()->all();
        $results[$q]=['count'=>count($ids),'target'=>in_array((int)$target->id,$ids,true),'ids'=>$ids];
    }
    if($argv[2]==='new'){
        foreach(['AS01AW8400','POLO','polo','olo','Volkswagen','JC-20261122-00066','RITURAJ'] as $q)
            if(!$results[$q]['target'])throw new RuntimeException('Search fixture not found: '.$q);
    }
    $blade=file_get_contents($argv[3]);
    file_put_contents($argv[4],\Illuminate\Support\Facades\Blade::compileString($blade));
    if($argv[2]==='new'){
        preg_match('/data-search="\{\{.*?\}\}"/',$blade,$m);
        $r=$target;$am62Inv=null;
        $html=\Illuminate\Support\Facades\Blade::render($m[0],['r'=>$r,'am62Inv'=>$am62Inv],true);
        if(!str_contains(strtolower($html),'polo') || !str_contains(strtolower($html),'volkswagen'))throw new RuntimeException('Client search index incomplete');
    }
    echo json_encode($results,JSON_THROW_ON_ERROR);
} finally {$db::rollBack();}
"""
def run(args):
    result=subprocess.run(args,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=120)
    if result.returncode:
        # No database row content or credentials in CI output.
        raise RuntimeError("Command failed: "+args[0]+" exit="+str(result.returncode))
    return result.stdout
def install(f,data):
    fd,name=tempfile.mkstemp(dir=f.parent)
    try:
        with os.fdopen(fd,"wb") as o:o.write(data)
        shutil.copymode(f,name);os.replace(name,f)
    finally:
        if os.path.exists(name):os.unlink(name)
with tempfile.TemporaryDirectory() as td:
    d=pathlib.Path(td);candidate=d/c.name;blade=d/v.name;probe=d/"verify.php";compiled=d/"compiled.php"
    candidate.write_bytes(changed[c]);blade.write_bytes(changed[v]);probe.write_text(php)
    run(["php","-l",str(candidate)])
    before=json.loads(run(["php",str(probe),"current","old",str(v),str(compiled)]))
    after=json.loads(run(["php",str(probe),str(candidate),"new",str(blade),str(compiled)]))
    run(["php","-l",str(compiled)])
    # Baseline row set and existing exact searches must remain intact.
    for q in ('','AS01AW8400','JC-20261122-00066','RITURAJ'):
        if before[q]!=after[q]:raise SystemExit("STOP existing search results changed")
    print("JC_MODEL_SEARCH_PREFLIGHT_PASS: POLO, polo, olo, Volkswagen, existing searches and Blade compile",flush=True)
    if not a.apply:raise SystemExit(0)
    if any(f.read_bytes()!=original[f] for f in original):raise SystemExit("STOP concurrent edit")
    backup=pathlib.Path(tempfile.mkdtemp(prefix="jc-model-search-",dir=root/"storage/app"))
    for f in original:shutil.copy2(f,backup/f.name)
    installed=[]
    try:
        for f,data in changed.items():install(f,data);installed.append(f)
        run(["php","artisan","view:clear"])
        final=json.loads(run(["php",str(probe),"current","new",str(v),str(compiled)]))
        if final!=after:raise RuntimeError("Postdeploy search results changed")
    except BaseException:
        for f in installed:install(f,original[f])
        subprocess.run(["php","artisan","view:clear"],cwd=root)
        print("ROLLBACK_RESTORED",flush=True);raise
    print("JC_MODEL_SEARCH_STAGING_PASS; NO_DATABASE_WRITES; BACKUP="+str(backup),flush=True)

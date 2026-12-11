#!/usr/bin/env python3
"""Extend installed FIX130 ledger grouping to OSL; staging only, no DB writes."""
import argparse, json, os, pathlib, shutil, subprocess, tempfile
p=argparse.ArgumentParser()
p.add_argument("root",type=pathlib.Path)
p.add_argument("--apply",action="store_true")
a=p.parse_args()
root=a.root.resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():
    raise SystemExit("STOP: wrong staging root")
f=root/"app/Services/VendorService.php"
src=f.read_bytes()
old=b"$batch!=='' && strtoupper((string)$r->purchase_type)==='PART'"
new=b"$batch!=='' && in_array(strtoupper((string)$r->purchase_type),['PART','OSL'],true)"
if b"FIX130_LEDGER_ONE_ROW_PER_BILL" not in src or b"$purchaseGroups" not in src:
    raise SystemExit("STOP: FIX130 grouping not installed")
if src.count(old)!=1 or src.count(new):
    raise SystemExit("STOP: grouping anchor changed; inspect before applying")
updated=src.replace(old,new,1)
# Verify current and proposed ledger using separate PHP processes, without
# writing purchase, payment, invoice, stock or ledger database records.
php=r"""<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if ($argv[1] !== 'current') {
    if(class_exists(\App\Services\VendorService::class,false)) throw new RuntimeException('Service already loaded');
    require $argv[1];
}
$db=\Illuminate\Support\Facades\DB::class;
$db::statement('SET TRANSACTION READ ONLY');
$db::beginTransaction();
try {
    $active=$db::table('workshop_purchases')->whereRaw("COALESCE(record_status,'ACTIVE') <> 'DELETED'")
        ->whereNotNull('purchase_batch_no')->where('purchase_batch_no','<>','');
    $osl=(clone $active)->where('purchase_type','OSL')->get(['id','vendor_id','purchase_batch_no','purchase_date']);
    $groups=$osl->groupBy('purchase_batch_no');
    $byVendor=[];
    foreach($groups as $batch=>$lines){
        $all=(clone $active)->where('purchase_batch_no',$batch)->get(['id','vendor_id','purchase_type','purchase_date']);
        $vendor=(int)$lines->first()->vendor_id;
        if(!$vendor || $all->pluck('vendor_id')->unique()->count()!==1 ||
           $all->pluck('purchase_type')->unique()->count()!==1 ||
           $all->pluck('purchase_date')->unique()->count()!==1)
            throw new RuntimeException('Mixed or ambiguous batch; refusing grouping');
        $byVendor[$vendor][(string)$batch]=array_map('intval',$lines->pluck('id')->all());
    }
    if(!$byVendor) throw new RuntimeException('No OSL batches to verify');
    $service=$app->make(\App\Services\VendorService::class);
    $money=static fn($v)=>(int)round((float)$v*100);
    $snapshot=[];$multi=0;
    foreach($byVendor as $vendor=>$batches){
        $ledger=$service->ledger((int)$vendor);
        $entries=$ledger['entries'];$summary=$ledger['summary'];
        $financial=[];
        foreach(['opening_balance','purchases','expenses','payments','outstanding'] as $k){
            if(!array_key_exists($k,$summary)) throw new RuntimeException('Missing summary key');
            $financial[$k]=$money($summary[$k]);
        }
        if($financial['opening_balance']+$financial['purchases']+$financial['expenses']-$financial['payments']!==$financial['outstanding'])
            throw new RuntimeException('Opening/purchase/payment reconciliation failed');
        $claimed=[];$totals=[];
        foreach($batches as $batch=>$ids){
            $matches=[];
            foreach($entries as $i=>$row){
                if(($row['entry_type']??'')==='PURCHASE' && in_array((int)($row['id']??0),$ids,true)){
                    $matches[]=$row;$claimed[$i]=true;
                }
            }
            if(!$matches) throw new RuntimeException('Missing OSL ledger rows; date or source mismatch');
            if(count($ids)>1)$multi++;
            if($argv[2]==='grouped'){
                if(count($matches)!==1 || (string)$matches[0]['entry_no']!==$batch)
                    throw new RuntimeException('Expected exactly one batch ledger row');
                if(!\Illuminate\Support\Facades\Route::has('erp.purchases.show'))
                    throw new RuntimeException('Purchase detail route missing');
                route('erp.purchases.show',(int)$matches[0]['id']);
            }
            $totals[$batch]=[array_sum(array_map(fn($r)=>$money($r['credit']),$matches)),
                             array_sum(array_map(fn($r)=>$money($r['debit']),$matches))];
        }
        $other=[];
        foreach($entries as $i=>$row){
            if(isset($claimed[$i]))continue;
            unset($row['balance'],$row['running_balance']);
            $other[]=$row;
        }
        $snapshot[$vendor]=['summary'=>$financial,'batches'=>$totals,'other'=>$other];
    }
    if(!$multi) throw new RuntimeException('No multi-line OSL purchase to test');
    echo json_encode(['vendors'=>$snapshot,'multi'=>$multi],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
} finally {$db::rollBack();}
"""
def run(args):
    result=subprocess.run(args,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=180)
    if result.returncode:
        # Do not disclose accounting records or application secrets in public CI logs.
        raise RuntimeError("Verification command failed: "+args[0]+" exit "+str(result.returncode))
    return result.stdout
with tempfile.TemporaryDirectory(prefix="osl-ledger-check-") as d:
    d=pathlib.Path(d)
    candidate=d/"VendorService.php";candidate.write_bytes(updated)
    verify=d/"verify.php";verify.write_text(php)
    run(["php","-l",str(candidate)])
    before=json.loads(run(["php",str(verify),"current","original"]))
    after=json.loads(run(["php",str(verify),str(candidate),"grouped"]))
    if before!=after: raise SystemExit("STOP: ledger amounts or other transactions changed")
    print("PREFLIGHT_PASS vendors=%d multi_line_batches=%d; amounts unchanged"%(len(before["vendors"]),before["multi"]),flush=True)
    if not a.apply: raise SystemExit(0)
    if f.read_bytes()!=src: raise SystemExit("STOP: concurrent source change")
    backupdir=pathlib.Path(tempfile.mkdtemp(prefix="osl-ledger-one-row-",dir=root/"storage/app"))
    backup=backupdir/f.name;shutil.copy2(f,backup)
    def install(data):
        fd,name=tempfile.mkstemp(dir=f.parent)
        try:
            with os.fdopen(fd,"wb") as out:out.write(data)
            shutil.copymode(f,name)
            os.replace(name,f)
        finally:
            if os.path.exists(name):os.unlink(name)
    try:
        install(updated)
        run(["php","-l",str(f)])
        actual=json.loads(run(["php",str(verify),"current","grouped"]))
        if actual!=after:raise RuntimeError("Post-deploy verification mismatch")
    except BaseException:
        install(backup.read_bytes())
        print("ROLLBACK_RESTORED",flush=True)
        raise
    print("OSL_VENDOR_LEDGER_ONE_ROW_STAGING_PASS; NO_DATABASE_WRITES",flush=True)
    print("BACKUP="+str(backupdir),flush=True)

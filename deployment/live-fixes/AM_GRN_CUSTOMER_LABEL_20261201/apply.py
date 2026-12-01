#!/usr/bin/env python3
"""AM GRN Customer Name UI patch: receive dropdown, PO receipt and edit dropdown.
Purely display-only. Does NOT change GRN input names, posted data, stock, ledger,
prices, quantities, vendor bills, or schema. Atomic backup with rollback.
"""
import argparse
from datetime import datetime,timezone
from pathlib import Path
import os
import shutil
import subprocess
import sys
import tempfile

MARKER="AM_GRN_CUSTOMER_LABEL_20261201"
CTRL="app/Http/Controllers/Web/AdminProcurementGrnController.php"
RECEIVE="resources/views/procurement/receive.blade.php"
EDIT="resources/views/procurement/grn-edit.blade.php"
PATHS=[CTRL,RECEIVE,EDIT]

def replace_one(contents, old, new, label):
    count=contents.count(old)
    if count != 1:
        raise RuntimeError(f"Source changed: {label}; found {count} expected 1; no writes")
    return contents.replace(old,new)

def run(args, root):
    r=subprocess.run(args,cwd=str(root),stdout=subprocess.PIPE,
                     stderr=subprocess.STDOUT,timeout=75,text=True,errors="surrogateescape")
    if r.returncode:
        raise RuntimeError("Preflight failed: "+r.stdout[-500:])
    return r.stdout

def changes(src):
    ctl=src[CTRL]
    ctl=replace_one(
        ctl,
        "->orderByDesc('id')->limit(250)->get(['id','job_no','vehicle_reg_no']),",
        "->orderByDesc('id')->limit(250)->get(['id','job_no','vehicle_reg_no','customer_name']), // "+MARKER,
        "shared job selector query"
    )
    ctl=replace_one(
        ctl,
        """$order=DB::table('am260_purchase_orders as o')
              ->join('workshop_vendors as v','v.id','=','o.vendor_id')
              ->where('o.id',$poId)->select(['o.*','v.vendor_name'])->first();""",
        """$order=DB::table('am260_purchase_orders as o')
              ->join('workshop_vendors as v','v.id','=','o.vendor_id')
              // """+MARKER+""": show linked Job Card identity on PO receipt, no updates.
              ->leftJoin('job_cards as j','j.id','=','o.job_card_id')
              ->where('o.id',$poId)->select([
                  'o.*','v.vendor_name',
                  'j.job_no as linked_job_no',
                  'j.vehicle_reg_no as linked_vehicle_reg_no',
                  'j.customer_name as linked_customer_name',
              ])->first();""",
        "PO linked GRN identity query"
    )
    ctl=replace_one(
        ctl,
        "->get(['id','job_no','vehicle_reg_no','status']);",
        "->get(['id','job_no','vehicle_reg_no','customer_name','status']); // "+MARKER,
        "GRN edit job selector query"
    )
    src[CTRL]=ctl

    grn=src[RECEIVE]
    grn=replace_one(
        grn,
        '<label>Against JC from PO<input value="{{ $order->job_card_id?\'Job Card ID \'.$order->job_card_id:\'STOCK\' }}" readonly></label>',
        '<!-- '+MARKER+': display linked Job No, Vehicle and Customer for PO-based GRN. -->\n'
        '          <label>Against Job Card / Vehicle / Customer from PO\n'
        '            <input value="{{ $order->job_card_id ? (($order->linked_job_no ?: \'Job Card ID \'.$order->job_card_id).\' · \'.($order->linked_vehicle_reg_no ?: \'Vehicle N/A\').\' · \'.($order->linked_customer_name ?: \'Customer Not Available\')) : \'STOCK\' }}" readonly>\n'
        '          </label>',
        "PO linked GRN receive readonly label"
    )
    grn=replace_one(
        grn,
        '<label>Purchase Against — JC / Vehicle',
        '<label>Purchase Against — JC / Vehicle / Customer',
        "GRN receive label"
    )
    grn=replace_one(
        grn,
        '{{ $j->job_no }} · {{ $j->vehicle_reg_no }}</option>@endforeach',
        "{{ $j->job_no }} · {{ $j->vehicle_reg_no }} · {{ trim((string)($j->customer_name ?? '')) ?: 'Customer Not Available' }}</option>@endforeach",
        "GRN receive dropdown job text"
    )
    src[RECEIVE]=grn

    edit=src[EDIT]
    edit=replace_one(
        edit,
        '<label class="field">Purchase Against — Job Card / Vehicle',
        '<label class="field">Purchase Against — Job Card / Vehicle / Customer',
        "GRN edit selector label"
    )
    edit=replace_one(
        edit,
        'placeholder="Type JC Number or Vehicle to filter"',
        'placeholder="Search Job Card, Vehicle or Customer Name"',
        "GRN edit search help"
    )
    edit=replace_one(
        edit,
        '{{ $job->job_no }} · {{ $job->vehicle_reg_no }}</option>',
        "{{ $job->job_no }} · {{ $job->vehicle_reg_no }} · {{ trim((string)($job->customer_name ?? '')) ?: 'Customer Not Available' }}</option>",
        "GRN edit dropdown text"
    )
    # Do not edit GRN header, stock lines, journal, receipt post or calculation.
    edit=replace_one(
        edit,
        '<label class="field">Purchase Against — Job Card / Vehicle / Customer',
        '<!-- '+MARKER+': customer name is display-only; GRN job_card_id unchanged. -->\n'
        '        <label class="field">Purchase Against — Job Card / Vehicle / Customer',
        "GRN edit marker"
    )
    src[EDIT]=edit
    return src

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--root",required=True)
    parser.add_argument("--apply",action="store_true")
    args=parser.parse_args()
    root=Path(args.root).expanduser().resolve()
    if root.name!="assam-erp-staging" or not (root/"artisan").is_file() or not (root/"vendor/autoload.php").is_file():
        raise RuntimeError("Refusing to touch unverified Laravel STAGING root")
    files={key:root/key for key in PATHS}
    if any(not f.is_file() for f in files.values()):
        raise RuntimeError("GRN source/view file missing")
    old={key:path.read_text(encoding="utf-8",errors="surrogateescape") for key,path in files.items()}
    if all(MARKER in text for text in old.values()):
        print("GRN_CUSTOMER_DISPLAY_ALREADY_APPLIED")
        return
    if any(MARKER in text for text in old.values()):
        raise RuntimeError("Partial GRN UI patch; stop for manual review")
    new=changes(dict(old))
    # Preflight output files outside app. No DB writes.
    with tempfile.TemporaryDirectory(prefix="am-grn-customer-preflight-") as tmp:
        td=Path(tmp)
        for rel,code in new.items():
            p=td/Path(rel).name
            p.write_text(code,encoding="utf-8",errors="surrogateescape")
            if rel==CTRL:
                run(["php","-l",str(p)],root)
                print("GRN_CONTROLLER_PHP_LINT_OK")
            else:
                script=(r"""require 'vendor/autoload.php';"""
                        r"""$app=require 'bootstrap/app.php';"""
                        r"""$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();"""
                        r"""echo \Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1]));""")
                compiled=run(["php","-r",script,str(p)],root)
                out=td/(Path(rel).stem+".compiled.php")
                out.write_text(compiled,encoding="utf-8",errors="surrogateescape")
                run(["php","-l",str(out)],root)
                print("GRN_BLADE_LINT_OK",rel)
    if not args.apply:
        print("GRN_CUSTOMER_DISPLAY_DRY_RUN_OK_NO_WRITES")
        return
    stamp=datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    backup=root/"storage/app/grn_customer_display_backups"/stamp
    backup.mkdir(parents=True,exist_ok=False)
    changed=[]
    try:
        for rel,text in new.items():
            path=files[rel]
            original=backup/rel
            original.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(path,original)
            with tempfile.NamedTemporaryFile(mode="w",encoding="utf-8",errors="surrogateescape",
                                             dir=path.parent,prefix=".amgrn-",delete=False) as handle:
                handle.write(text)
                tmp=Path(handle.name)
            os.chmod(tmp,path.stat().st_mode & 0o777)
            os.replace(tmp,path)
            changed.append(rel)
        run(["php","-l",str(files[CTRL])],root)
        for rel in PATHS:
            if MARKER not in files[rel].read_text(encoding="utf-8",errors="surrogateescape"):
                raise RuntimeError("Deployment marker missing in "+rel)
        print("GRN_CUSTOMER_NAME_STAGING_DEPLOYED")
        print("BACKUP_PATH",backup)
        print("DISPLAY_FILES_CHANGED",len(changed))
        print("NO_STOCK_OR_DATABASE_CHANGE")
    except BaseException:
        for rel in reversed(changed):
            shutil.copy2(backup/rel,files[rel])
        print("GRN_PATCH_ROLLED_BACK",file=sys.stderr)
        raise

if __name__=="__main__":
    try:
        main()
    except BaseException as ex:
        print("GRN_PATCH_ABORTED",type(ex).__name__,str(ex)[:700],file=sys.stderr)
        sys.exit(1)

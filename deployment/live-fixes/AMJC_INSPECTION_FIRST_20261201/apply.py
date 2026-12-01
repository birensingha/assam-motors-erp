#!/usr/bin/env python3
"""Redirect newly created STAGING Job Cards to mandatory inspection first.
Changes two source files only; no DB writes. Atomic backups and rollback.
"""
from pathlib import Path
import argparse
import datetime
import shutil
import tempfile
import subprocess
import os
import sys

MARKER = "AMJC_INSPECTION_FIRST_20261201"
OLD_RETURN = """    return redirect()
        ->route('erp.job-cards.show',$job->id)
        ->with('success','Job Card created successfully: '.$job->job_no);"""
NEW_RETURN = """    // AMJC_INSPECTION_FIRST_20261201: intake saved, inspection starts before diagnosis/work.
    return redirect()
        ->route('erp.inspection-manager.work',$job->id)
        ->with('success','Job Card created: '.$job->job_no.'. Mandatory next step: Assign and complete 30-point Vehicle Inspection before Diagnosis/Estimate/Work.');"""

OLD_HELP = "<p>Stage 1 Customer → Stage 2 Vehicle → Stage 3 Job &amp; Floor Supervisor. Inspection staff and Deciding Technician are assigned after Job Card creation.</p>"
NEW_HELP = """{{-- AMJC_INSPECTION_FIRST_20261201: intake first, mandatory inspection next. --}}
    <p>Stage 1 Customer → Stage 2 Vehicle → Stage 3 Job &amp; Floor Supervisor. <strong>Mandatory next step: 30-point Vehicle Inspection.</strong> After creating the Job Card you will open the Inspection Assignment screen automatically. Diagnose / Estimate / Work only after Inspection completes.</p>"""

def proc(cmd,root):
    result=subprocess.run(cmd,cwd=root,text=True,stdout=subprocess.PIPE,
                          stderr=subprocess.STDOUT,timeout=75)
    if result.returncode:
        raise RuntimeError('Command failed '+str(cmd)+': '+result.stdout[-450:])
    return result.stdout

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('--root',required=True)
    parser.add_argument('--apply',action='store_true')
    args=parser.parse_args()
    root=Path(args.root).expanduser().resolve()
    if root.name!='assam-erp-staging' or not (root/'artisan').is_file():
        raise RuntimeError('STAGING root verification failed')
    if not (root/'vendor/autoload.php').is_file():
        raise RuntimeError('Laravel dependencies absent')

    cfile=root/'app/Http/Controllers/Web/AdminJobCardPageController.php'
    vfile=root/'resources/views/job-cards/form.blade.php'
    for p in (cfile,vfile):
        if not p.is_file():raise RuntimeError('Missing required STAGING file '+str(p))
    old_c=cfile.read_text(encoding='utf-8')
    old_v=vfile.read_text(encoding='utf-8')
    if MARKER in old_c and MARKER in old_v:
        print('ALREADY_APPLIED_IDEMPOTENT')
        return
    if MARKER in old_c or MARKER in old_v:
        raise RuntimeError('Partial existing patch: stop; review before retry')
    if old_c.count(OLD_RETURN)!=1 or old_v.count(OLD_HELP)!=1:
        raise RuntimeError('Inspected Job Card source changed, refused patch')
    if "->name('erp.inspection-manager.work')" not in (root/'routes/web.php').read_text(encoding='utf-8'):
        raise RuntimeError('Inspection work route absent; no change made')
    new_c=old_c.replace(OLD_RETURN,NEW_RETURN)
    new_v=old_v.replace(OLD_HELP,NEW_HELP)

    # Compile both Blade and PHP files in a temporary directory without overwriting live source.
    with tempfile.TemporaryDirectory(prefix='amjc-inspect-') as temp:
        d=Path(temp)
        candidate=d/'controller.php'
        candidate.write_text(new_c,encoding='utf-8')
        proc(['php','-l',str(candidate)],root)
        blade=d/'job-form.blade.php'
        blade.write_text(new_v,encoding='utf-8')
        code=(r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';"""
              r"""$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();"""
              r"""echo \Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1]));""")
        compiled=proc(['php','-r',code,str(blade)],root)
        compiledPath=d/'compiled.php'
        compiledPath.write_text(compiled,encoding='utf-8')
        proc(['php','-l',str(compiledPath)],root)
    print('SOURCE_AND_BLADE_PREFLIGHT_OK')
    if not args.apply:
        print('AMJC_INSPECTION_FIRST_DRY_RUN_OK_NO_CHANGES')
        return

    stamp=datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ')
    backup=root/'storage/app/amjc_inspection_first_backups'/stamp
    backup.mkdir(parents=True,exist_ok=False)
    updates=((cfile,old_c,new_c),(vfile,old_v,new_v))
    replaced=[]
    try:
        for file,old,new in updates:
            dest=backup/file.relative_to(root)
            dest.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(file,dest)
            with tempfile.NamedTemporaryFile(mode='w',encoding='utf-8',dir=file.parent,
                                             prefix='.amjc-',delete=False) as f:
                f.write(new)
                tempname=Path(f.name)
            os.chmod(tempname,file.stat().st_mode & 0o777)
            os.replace(tempname,file)
            replaced.append(file)
        proc(['php','-l',str(cfile)],root)
        routes=proc(['php','artisan','route:list','--path=erp/inspection-manager'],root)
        if 'inspection-manager/{job}' not in routes:
            raise RuntimeError('Inspection route not registered after patch')
        print('STAGING_MANDATORY_INSPECTION_FIRST_DEPLOYED')
        print('BACKUP_FOLDER',backup)
        print('NO_DB_CHANGES')
    except BaseException:
        for file in reversed(replaced):
            shutil.copy2(backup/file.relative_to(root),file)
        print('STAGING_PATCH_ROLLED_BACK',file=sys.stderr)
        raise

if __name__=='__main__':
    try:
        main()
    except BaseException as exc:
        print('PATCH_FAILED',type(exc).__name__,str(exc)[:700],file=sys.stderr)
        sys.exit(1)

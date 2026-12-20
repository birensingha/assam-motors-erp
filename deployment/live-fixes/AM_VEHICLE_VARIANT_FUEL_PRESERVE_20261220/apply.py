#!/usr/bin/env python3
"""STAGING-only fix: do not silently clear Vehicle Variant after selecting Fuel.

Vehicle Master selection is catalog-scoped by Make/Model/Year/Fuel. Preserve the
user's selected Variant across a Fuel change, and warn on a mismatched combo
without erasing the input. Keep the existing server-side Vehicle Master check.
Only the Add/Edit Vehicle Blade is changed. No vehicle data/database updates.
"""
import argparse
from datetime import datetime,timezone
from pathlib import Path
import os
import shutil
import subprocess
import sys
import tempfile

MARKER="AM_VEHICLE_VARIANT_FUEL_PRESERVE_20261220"
VIEW="resources/views/admin/native/customer-detail.blade.php"
OLD=" else if(clear==='fuel'){variant.value='';}"
NEW=""" else if(clear==='fuel'){
   // AM_VEHICLE_VARIANT_FUEL_PRESERVE_20261220:
   // Fuel selection must NOT erase a previously selected Variant.
   // Keep it visible; invalid fuel/variant combinations are flagged,
   // not silently discarded. Normalized names handle Diesel/DIESEL.
   const selectedVariant=norm(variant.value);
   const chosenFuel=norm(fuel.value);
   const isCompatible=!selectedVariant || !chosenFuel ||
     yearRows.some(r=>norm(r.variant)===selectedVariant && norm(r.fuel)===chosenFuel);
   variant.setCustomValidity(isCompatible?'':
      'Selected Variant is not available for this Fuel and Year. Please choose a matching Variant in Vehicle Master.');
 }"""

def run(argv,root):
    p=subprocess.run(argv,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.STDOUT,
                     encoding='utf-8',errors='surrogateescape',timeout=90)
    if p.returncode:
        raise RuntimeError("Preflight failure "+str(argv[:2])+": "+p.stdout[-750:])
    return p.stdout

def main():
    ap=argparse.ArgumentParser()
    ap.add_argument('--root',required=True)
    ap.add_argument('--apply',action='store_true')
    ap.add_argument('--emit-js',action='store_true')
    args=ap.parse_args()
    root=Path(args.root).expanduser().resolve()
    if root.name!='assam-erp-staging' or not (root/'artisan').is_file() or not (root/'vendor/autoload.php').is_file():
        raise RuntimeError('Only verified Laravel STAGING can be modified')
    path=root/VIEW
    if not path.is_file() or path.is_symlink():
        raise RuntimeError('Vehicle form not found or symlink')
    old=path.read_text(encoding='utf-8',errors='surrogateescape')
    if MARKER in old:
        print('VEHICLE_VARIANT_FUEL_PRESERVE_ALREADY_APPLIED')
        return
    if old.count(OLD)!=1:
        raise RuntimeError('Vehicle Fuel-change logic changed; refusing patch')
    if "else if(clear==='model'||clear==='year'){variant.value='';}" not in old:
        raise RuntimeError('Expected dependent-field resets missing')
    if "variant.addEventListener('input',()=>variant.setCustomValidity(''))" not in old:
        raise RuntimeError('Existing variant custom validation reset missing')
    new=old.replace(OLD,NEW,1)
    if args.emit_js:
        # Emit the exact candidate script to GitHub's Node-enabled runner.
        import re
        i=new.index(MARKER)
        openings=list(re.finditer(r'<script\b[^>]*>',new[:i],re.I))
        ending=re.search(r'</script\s*>',new[i:],re.I)
        if not openings or ending is None:
            raise RuntimeError('Vehicle JS script markers not found')
        snippet=new[openings[-1].end():i+ending.start()]
        snippet=snippet.replace('(@json($vehicleCatalog))','([])')
        if '@json(' in snippet:
            raise RuntimeError('Unreplaced Blade JSON in emitted JS')
        print(snippet)
        return

    with tempfile.TemporaryDirectory(prefix='am-vehicle-fuel-preflight-') as tmp:
        td=Path(tmp)
        blade=td/'customer-detail.blade.php'
        blade.write_text(new,encoding='utf-8',errors='surrogateescape')
        php=(r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';"""
             r"""$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();"""
             r"""echo \Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1]));""")
        compiled=run(['php','-r',php,str(blade)],root)
        comp=td/'customer-detail.compiled.php'
        comp.write_text(compiled,encoding='utf-8',errors='surrogateescape')
        run(['php','-l',str(comp)],root)
        print('VEHICLE_BLADE_COMPILE_AND_PHP_LINT_OK')
        # Extract the actual affected browser script and test syntax with Node.
        i=new.index(MARKER)
        # Blade scripts may have type/nonce attributes, and inline scripts can be wrapped.
        import re
        openings=list(re.finditer(r'<script\b[^>]*>',new[:i],re.I))
        ending=re.search(r'</script\s*>',new[i:],re.I)
        if not openings or ending is None:
            raise RuntimeError('Vehicle JS script markers not found')
        begin=openings[-1].end()
        end=i+ending.start()
        script=new[begin:end]
        script=script.replace('(@json($vehicleCatalog))','([])')
        if '@json(' in script:
            raise RuntimeError('Unreplaced dynamic Blade expression in JS preflight')
        js=td/'vehicle-dependent-dropdown.js'
        js.write_text(script,encoding='utf-8',errors='surrogateescape')
        # STAGING shared hosting has no Node. GitHub Actions validates this exact
        # candidate through --emit-js and node --check before any STAGING apply.
        print('VEHICLE_JS_CANDIDATE_EXTRACTED_FOR_RUNNER_SYNTAX_TEST')
        if "else if(clear==='fuel'){variant.value='';}" in new:
            raise RuntimeError('Fuel still clears variant')
        if 'yearRows.some(r=>norm(r.variant)===selectedVariant' not in new:
            raise RuntimeError('Fuel/year/variant compatibility guard missing')
        print('VEHICLE_FUEL_CHANGE_PRESERVES_SELECTED_VARIANT_CHECK_OK')
    if not args.apply:
        print('VEHICLE_FUEL_VARIANT_DRY_RUN_OK_NO_WRITES')
        return

    stamp=datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ')
    backup=root/'storage/app/am_vehicle_variant_fuel_backups'/stamp
    backup.mkdir(parents=True,exist_ok=False)
    backupFile=backup/VIEW
    backupFile.parent.mkdir(parents=True,exist_ok=True)
    shutil.copy2(path,backupFile)
    try:
        with tempfile.NamedTemporaryFile(mode='w',encoding='utf-8',errors='surrogateescape',
                                         dir=path.parent,delete=False,prefix='.am-vehicle-') as f:
            f.write(new)
            pending=Path(f.name)
        os.chmod(pending,path.stat().st_mode & 0o777)
        os.replace(pending,path)
        if MARKER not in path.read_text(encoding='utf-8',errors='surrogateescape'):
            raise RuntimeError('Deployment marker missing')
        print('VEHICLE_VARIANT_FUEL_STAGING_DEPLOYED')
        print('BACKUP_DIR',backup)
        print('NO_VEHICLE_DATABASE_OR_CUSTOMER_RECORD_WRITES')
    except BaseException:
        shutil.copy2(backupFile,path)
        print('VEHICLE_VARIANT_FUEL_ROLLED_BACK',file=sys.stderr)
        raise

if __name__=='__main__':
    try:main()
    except BaseException as e:
        print('VEHICLE_VARIANT_FUEL_ABORTED',type(e).__name__,str(e)[:700],file=sys.stderr)
        sys.exit(1)

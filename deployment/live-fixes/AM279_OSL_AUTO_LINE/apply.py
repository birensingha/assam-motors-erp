#!/usr/bin/env python3
"""AM279 OSL Purchase: always-ready blank item line, like Parts Purchase.

Only existing STAGING Blade form is changed. No posting, master, GRN,
supplier invoice, price, duplicate-lock, or database logic touched.
New automatic blank rows are excluded from submitted purchase data.
"""
import argparse
from datetime import datetime, timezone
from pathlib import Path
import os
import shutil
import subprocess
import sys
import tempfile

MARK="AM279_OSL_ALWAYS_READY_LINE_20261204"
VIEW="resources/views/purchases/osl-create.blade.php"

def replace_one(source, old, new, label):
    count=source.count(old)
    if count!=1:
        raise RuntimeError("Source changed for "+label+": match count="+str(count))
    return source.replace(old,new,1)

def run(args,root):
    p=subprocess.run(args,cwd=str(root),stdout=subprocess.PIPE,
                     stderr=subprocess.STDOUT,text=True,errors="surrogateescape",timeout=85)
    if p.returncode:
        raise RuntimeError("Preflight command failed: "+p.stdout[-650:])
    return p.stdout

def modify(source):
    source=replace_one(
        source,
        '<strong>OSL Line Items</strong>',
        '<strong>OSL Line Items</strong>\n'
        '  <span class="muted" style="color:#245e85;font-weight:700">Next blank item line will appear automatically while entering OSL details.</span> '
        '<!-- '+MARK+' -->',
        'OSL line entry hint'
    )
    source=replace_one(
        source,
        "  function addLine(data={}) {",
        "  // "+MARK+": normal rows and automatic unsaved blank row share one creator.\n"
        "  function addLine(data={},autoBlank=false) {",
        'existing OSL addLine() signature'
    )
    source=replace_one(
        source,
        """    set('.gst-mode', data.gst_mode ?? 'EXTRA'); set('.gst', data.gst_percent ?? 0); set('.customer-rate', data.customer_rate ?? 0); set('.customer-gst', data.customer_gst_percent ?? 0);

    row.querySelector('.osl-master').addEventListener('change', e => {""",
        """    set('.gst-mode', data.gst_mode ?? 'EXTRA'); set('.gst', data.gst_percent ?? 0); set('.customer-rate', data.customer_rate ?? 0); set('.customer-gst', data.customer_gst_percent ?? 0);

    // AM279: only unused automatic blank rows are optional for browser validation.
    // Once a user starts entering a row, original required fields are restored.
    if(autoBlank){
      row.dataset.amOslAutoBlank='1';
      row.style.background='#f5faff';
      row.querySelectorAll('[required]').forEach(el=>{el.required=false;el.dataset.amOslWasRequired='1';});
      const customerRate=row.querySelector('.customer-rate');
      if(customerRate) customerRate.value=''; // 0 would violate min=0.01 even if not required
    }
    function meaningful(){
      const val=cls=>String(row.querySelector(cls)?.value??'').trim();
      return !!(
        val('.job-filter') || val('.job-card') || val('.osl-master') || val('.description') ||
        Number(val('.rate')||'0')!==0 || Number(val('.customer-rate')||'0')!==0 ||
        Number(val('.qty')||'1')!==1 || Number(val('.disc')||'0')!==0 ||
        Number(val('.gst')||'0')!==0 || Number(val('.customer-gst')||'0')!==0 ||
        val('.gst-mode')!=='EXTRA'
      );
    }
    function ensureNextBlank(){
      if(!meaningful()) return;
      if(row.dataset.amOslAutoBlank==='1'){
        delete row.dataset.amOslAutoBlank;
        row.style.background='';
        row.querySelectorAll('[data-am-osl-was-required]').forEach(el=>{
          el.required=true;
          delete el.dataset.amOslWasRequired;
        });
      }
      // Same behaviour as Parts Purchase: create next blank without stealing focus.
      if(body.lastElementChild===row && body.children.length<50) addLine({},true);
    }
    row.addEventListener('input',ensureNextBlank);
    row.addEventListener('change',ensureNextBlank);

    row.querySelector('.osl-master').addEventListener('change', e => {""",
        'auto-blank row lifecycle and no-duplicate logic'
    )
    source=replace_one(
        source,
        """      else row.remove();
      recalc();""",
        """      else row.remove();
      // A sole untouched automatic row is still a blank, not an invalid 0-price item.
      if(row.dataset.amOslAutoBlank==='1'){
        const selling=row.querySelector('.customer-rate');
        if(selling)selling.value='';
      }
      recalc();""",
        'last-row remove reset'
    )
    source=replace_one(
        source,
        """  add.addEventListener('click',() => addLine());""",
        """  add.addEventListener('click',() => {
    // Manual Add Line remains available. Do not create duplicate empty rows.
    const last=body.lastElementChild;
    if(last?.dataset?.amOslAutoBlank==='1'){
      last.querySelector('.job-filter')?.focus();
    }else{
      addLine();
    }
  });""",
        'manual add button with ready blank row'
    )
    source=replace_one(
        source,
        """  form.addEventListener('submit', e => {
    const rows=[...body.querySelectorAll('.osl-line')];""",
        """  form.addEventListener('submit', e => {
    // AM279: untouched auto-generated line is a UI convenience, never
    // a purchase line. Remove it before browser serializes the request.
    body.querySelectorAll('.osl-line[data-am-osl-auto-blank="1"]').forEach(row=>row.remove());
    const rows=[...body.querySelectorAll('.osl-line')];
    if(!rows.length){
      e.preventDefault();
      addLine();
      alert('Enter at least one OSL item line before saving the purchase.');
      body.firstElementChild?.querySelector('.job-filter')?.focus();
      return;
    }""",
        'exclude untouched automatic row on submit'
    )
    return source

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument('--root',required=True)
    parser.add_argument('--apply',action='store_true')
    args=parser.parse_args()
    root=Path(args.root).expanduser().resolve()
    if root.name!='assam-erp-staging' or not (root/'artisan').is_file() or not (root/'vendor/autoload.php').is_file():
        raise RuntimeError("Refusing unverified Laravel STAGING root")
    path=root/VIEW
    if not path.is_file() or path.is_symlink():
        raise RuntimeError("OSL Create view not found or symlink")
    old=path.read_text(encoding='utf-8',errors='surrogateescape')
    if MARK in old:
        print("AM279_OSL_AUTO_LINE_ALREADY_APPLIED")
        return
    new=modify(old)

    with tempfile.TemporaryDirectory(prefix='am279-osl-auto-preflight-') as tmp:
        td=Path(tmp)
        blade=td/'osl-create.blade.php'
        blade.write_text(new,encoding='utf-8',errors='surrogateescape')
        php=(r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';"""
             r"""$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();"""
             r"""echo \Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1]));""")
        compiled=run(['php','-r',php,str(blade)],root)
        candidate=td/'osl-create.compiled.php'
        candidate.write_text(compiled,encoding='utf-8',errors='surrogateescape')
        run(['php','-l',str(candidate)],root)
        print("AM279_OSL_BLADE_AND_PHP_LINT_OK")
        # Ensure original script initialization and original submit validation remain.
        for required in ["add.addEventListener('click'","oldLines.forEach(line=>addLine(line||{}))",
                         "Har OSL line me Job Card","body.children.length<50",
                         "data-am-osl-auto-blank"]:
            if required not in new:
                raise RuntimeError('Missing critical original form behaviour: '+required)
        print("AM279_EXISTING_PURCHASE_GUARDS_PRESERVED")
    if not args.apply:
        print("AM279_STAGING_DRY_RUN_OK_NO_CHANGES")
        return

    backup=root/'storage/app/am279_osl_auto_line_backups'/datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ')
    backup.mkdir(parents=True,exist_ok=False)
    backupFile=backup/VIEW
    backupFile.parent.mkdir(parents=True,exist_ok=True)
    shutil.copy2(path,backupFile)
    try:
        with tempfile.NamedTemporaryFile(mode='w',encoding='utf-8',errors='surrogateescape',
                                         dir=path.parent,delete=False,prefix='.am279-') as f:
            f.write(new)
            candidate=Path(f.name)
        os.chmod(candidate,path.stat().st_mode & 0o777)
        os.replace(candidate,path)
        if MARK not in path.read_text(encoding='utf-8',errors='surrogateescape'):
            raise RuntimeError("Postdeploy marker missing")
        print("AM279_STAGING_OSL_AUTO_LINE_DEPLOYED")
        print("BACKUP_DIR",backup)
        print("NO_DATABASE_OR_PURCHASE_TRANSACTIONS_WRITTEN")
    except BaseException:
        shutil.copy2(backupFile,path)
        print("AM279_DEPLOY_ROLLED_BACK",file=sys.stderr)
        raise

if __name__=='__main__':
    try:main()
    except BaseException as ex:
        print("AM279_DEPLOY_ABORTED",type(ex).__name__,str(ex)[:750],file=sys.stderr)
        sys.exit(1)

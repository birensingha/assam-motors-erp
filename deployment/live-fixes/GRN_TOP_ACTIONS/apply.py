#!/usr/bin/env python3
"""GRN detail only: move existing Edit and Print actions into heading row."""
from pathlib import Path
import sys,tempfile,subprocess,shutil,os,re
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
p=root/'resources/views/procurement/grn-show.blade.php'
old=p.read_text()
heading='<h1>Confirmed GRN — Stock-In & Item Ledger</h1>'
matches=list(re.finditer(r'<div class="actions"><a class="btn main" href="\{\{ route\(\x27erp\.procurement\.grn\.edit\x27.*?</div>',old,re.S))
if len(matches)!=1 or old.count(heading)!=1:raise RuntimeError('STOP GRN heading/action anchor mismatch')
block=matches[0].group()
if block.count("erp.procurement.grn.edit")!=1 or block.count("erp.procurement.grn.print")!=1 or block.count('<a ')!=2:raise RuntimeError('STOP expected existing edit and print links')
new=old[:matches[0].start()]+old[matches[0].end():]
new=new.replace(heading,'<div class="am-grn-head-row">'+heading+block.replace('class="actions"','class="actions am-grn-head-actions"',1)+'</div>',1)
css="""
/* AM_GRN_TOP_ACTIONS_20261216 */
.am261 .am-grn-head-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.am261 .am-grn-head-row h1{flex:1 1 auto}
.am261 .am-grn-head-actions{margin:0 0 0 auto;justify-content:flex-end;gap:6px}
.am261 .am-grn-head-actions .btn{min-height:32px;padding:7px 10px;font-size:10px;white-space:nowrap}
@media(max-width:800px){.am261 .am-grn-head-actions{flex-wrap:wrap}.am261 .am-grn-head-row h1{flex-basis:100%}}
"""
if new.count('</style>')!=1:raise RuntimeError('STOP style anchor mismatch')
new=new.replace('</style>',css+'</style>',1)
if not new.index('class="am-grn-head-row"')<new.index('class="actions am-grn-head-actions"')<new.index('<section class="panel">'):raise RuntimeError('STOP placement mismatch')
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(s):
 with tempfile.NamedTemporaryFile(mode='w',dir=p.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,p.stat().st_mode & 0o777);os.replace(tmp,p)
with tempfile.TemporaryDirectory() as td:
 d=Path(td);f=d/'candidate.blade.php';f.write_text(new);compiled=d/'compiled.php'
 run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)])
 run(['php','-l',str(compiled)])
 if p.read_text()!=old:raise RuntimeError('STOP concurrent edit')
 backup=Path(tempfile.mkdtemp(prefix='grn-top-actions-',dir=root/'storage/app'));shutil.copy2(p,backup/p.name)
 try:
  put(new);run(['php','artisan','view:clear'])
  print(run(['php',str(Path(__file__).resolve().parent/'verify.php')]),flush=True)
 except Exception:
  put(old);run(['php','artisan','view:clear']);print('GRN_TOP_ACTIONS_ROLLBACK',flush=True);raise
 print('GRN_TOP_ACTIONS_STAGING_PASS; EXISTING_LINKS_PRESERVED; NO_DB_WRITES',flush=True)

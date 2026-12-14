#!/usr/bin/env python3
"""Compact horizontal receipt header actions only. No financial logic changes."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/money-receipts/show.blade.php'
old=p.read_bytes();s=old.decode('utf8','surrogateescape')
marker='AM_RECEIPT_COMPACT_HEADER_ROW_V1'
verify=Path(__file__).with_name('verify.php')
if marker in s:
 print('RECEIPT_HEADER_ALREADY_INSTALLED')
 if mode=='apply':subprocess.run(['php',str(verify)],cwd=root,check=True)
 sys.exit(0)
a='<div style="display:flex;gap:8px;flex-wrap:wrap">'
start=s.index('<div class="heading">')
end=s.index('</div>\n @if(session(',start)
heading=s[start:end]
assert heading.count(a)==1 and 'erp.money-receipts.void' in heading
assert 'name="reason"' in heading and 'Void Receipt' in heading
heading=heading.replace(a,'<div class="am-receipt-header-actions">',1)
s=s[:start]+heading+s[end:]
css=r"""
/* AM_RECEIPT_COMPACT_HEADER_ROW_V1 */
.p58detail .heading{display:block;margin-bottom:12px}
.p58detail .am-receipt-header-actions{
 display:flex;flex-direction:row;align-items:center;justify-content:flex-start;
 gap:6px;flex-wrap:nowrap;max-width:100%;overflow-x:auto;padding:2px 1px 4px;box-sizing:border-box
}
.p58detail .am-receipt-header-actions .action{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 flex:0 0 auto;align-self:center!important;min-height:30px!important;height:30px!important;
 padding:0 9px!important;font-size:11px!important;line-height:1.2!important;
 border-radius:5px!important;white-space:nowrap;box-sizing:border-box;margin:0!important
}
.p58detail .am-receipt-header-actions form{
 display:flex!important;flex:0 0 auto;flex-direction:row!important;flex-wrap:nowrap!important;
 align-items:center!important;gap:6px!important;width:auto!important;margin:0!important;padding:0!important
}
.p58detail .am-receipt-header-actions input[name="reason"]{
 flex:0 0 230px;width:230px!important;min-width:230px!important;max-width:230px!important;
 height:30px!important;min-height:30px!important;padding:0 8px!important;
 font-size:11px!important;border-radius:5px!important;box-sizing:border-box;margin:0!important
}
.p58detail .am-receipt-header-actions form button{width:auto!important}
"""
a=s.index('</style>',s.index('.p58detail'))
s=s[:a]+css+s[a:]
assert s.count('@csrf')==old.decode('utf8','surrogateescape').count('@csrf')
assert s.count('method="post"')==old.decode('utf8','surrogateescape').count('method="post"')
with tempfile.TemporaryDirectory() as d:
 t=Path(d)/'candidate.blade.php';t.write_bytes(s.encode('utf8','surrogateescape'));c=Path(d)/'compiled.php'
 code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
 subprocess.run(['php','-r',code,str(t),str(c)],cwd=root,check=True)
 subprocess.run(['php','-l',str(c)],cwd=root,check=True)
print('RECEIPT_HEADER_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent));shutil.copy2(p,backup/p.name)
def write(b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 write(s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(verify)],cwd=root,check=True)
except BaseException:
 write(old);subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('RECEIPT_HEADER_ROLLED_BACK');raise
print('RECEIPT_HEADER_INSTALLED_VERIFIED_NO_FINANCIAL_WRITES')

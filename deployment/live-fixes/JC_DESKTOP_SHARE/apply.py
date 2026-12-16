#!/usr/bin/env python3
"""Isolate customer share from normal summary; preserve document and original routes."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/job-cards/partials/customer-whatsapp.blade.php'
old=p.read_bytes();s=old.decode('utf8','surrogateescape')
marker='AM_JC_DESKTOP_SHARE_V1'
verify=Path(__file__).with_name('verify.php')
if marker in s:
 if mode=='apply':subprocess.run(['php',str(verify)],cwd=root,check=True)
 print('JC_DESKTOP_SHARE_ALREADY_INSTALLED');sys.exit(0)
assert 'AM_JC_CUSTOMER_WHATSAPP_V1' in s
def once(a,b):
 global s
 assert s.count(a)==1,'Source drift: '+a[:80]
 s=s.replace(a,b,1)
once('  <small>WhatsApp Web requires manual document attachment. Nothing is sent until you confirm in WhatsApp.</small>', '''  {{-- AM_JC_DESKTOP_SHARE_V1 --}}
  <small id="am-jc-desktop-guide">On a computer, open the customer chat, drag the saved PDF from Downloads into WhatsApp (or use Attach / Document), and paste the copied message as caption. Confirm the recipient before sending. No automatic attachment or sending.</small>''')
once(" if(typeof navigator.share!=='function'||typeof navigator.canShare!=='function')return;",r""" // AM_JC_DESKTOP_SHARE_V1: native share on mobile only; never invoke the Windows share picker.
 const mobile=!!(navigator.userAgentData&&navigator.userAgentData.mobile)||/Android|iPhone|iPad|iPod/i.test(navigator.userAgent||'')||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);
 const windows=/Windows/i.test(navigator.userAgent||'')||navigator.userAgentData?.platform==='Windows';
 const chat=document.getElementById('am-jc-customer-chat');
 if(!mobile||windows){
  const source=new URL(chat.href),dest=new URL('https://web.whatsapp.com/send');
  dest.searchParams.set('phone',source.pathname.replace(/^\/+/,''));
  dest.searchParams.set('text',source.searchParams.get('text')||message.value);
  chat.href=dest.toString();
  chat.textContent='2. Open Customer WhatsApp Web';
  return;
 }
 if(typeof navigator.share!=='function'||typeof navigator.canShare!=='function')return;""")
once("Share handed to your device. Confirm delivery in WhatsApp.","Device share closed. Check WhatsApp to confirm whether the PDF was sent.")
with tempfile.TemporaryDirectory() as d:
 t=Path(d)/'candidate.blade.php';t.write_bytes(s.encode('utf8','surrogateescape'));compiled=Path(d)/'compiled.php'
 code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
 subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True)
 subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('JC_DESKTOP_SHARE_PREFLIGHT_PASS')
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
 assert p.read_bytes()==old
 write(s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(verify)],cwd=root,check=True)
except BaseException:
 write(old);subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('JC_DESKTOP_SHARE_ROLLED_BACK');raise
print('JC_DESKTOP_SHARE_DEPLOYED')

#!/usr/bin/env python3
"""GRN Windows share fallback: preserve vendor link and message, avoid unreliable desktop native share."""
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
p=root/'resources/views/procurement/grn-print.blade.php'
old=p.read_text()
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP source mismatch '+a[:90])
 return s.replace(a,b,1)
new=once(old," if(typeof navigator.share!=='function'||typeof navigator.canShare!=='function')return;\n controls.hidden=false;",r""" // AM_GRN_DESKTOP_SHARE_FALLBACK: native file share cannot guarantee a WhatsApp target.
 const mobile=typeof navigator.userAgentData?.mobile==='boolean'
   ? navigator.userAgentData.mobile
   : /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);
 if(!mobile){
   controls.hidden=true;
   say('Desktop: save the PDF, open the linked vendor WhatsApp chat, and drag the PDF into the chat or attach it as a document. Use Copy Message for the PDF caption.');
   return;
 }
 if(typeof navigator.share!=='function'||typeof navigator.canShare!=='function'){
   say('This browser does not support file sharing. Open the linked vendor WhatsApp chat and attach the PDF manually.');
   return;
 }
 controls.hidden=false;""")
new=once(new,"<p style=\"margin:6px 0\">1. Save this GRN as PDF. 2. Open the linked vendor chat. 3. Attach the saved PDF using WhatsApp's document attachment and press Send.</p>",'''<p style="margin:6px 0">1. Save this GRN as PDF. 2. Open the linked vendor chat. 3. Drag the saved PDF into WhatsApp or use the document attachment button. Paste the copied message as its caption and press Send.</p>''')
new=once(new,"Share handed to your device. Confirm delivery in WhatsApp.","Share menu opened or file handed off. This is not a delivery confirmation; check WhatsApp.")
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(s):
 with tempfile.NamedTemporaryFile(mode='w',dir=p.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,p.stat().st_mode & 0o777);os.replace(tmp,p)
with tempfile.TemporaryDirectory() as td:
 d=Path(td);f=d/'candidate.blade.php';f.write_text(new);compiled=d/'compiled.php'
 run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)])
 run(['php','-l',str(compiled)])
 if p.read_text()!=old:raise RuntimeError('STOP concurrent edit')
 backup=Path(tempfile.mkdtemp(prefix='grn-desktop-share-',dir=root/'storage/app'));shutil.copy2(p,backup/p.name)
 try:
  put(new);run(['php','artisan','view:clear'])
  out=run(['php',str(Path(__file__).resolve().parent/'verify.php')]);print(out,flush=True)
  if 'GRN_DESKTOP_SHARE_RENDER_PASS' not in out:raise RuntimeError('STOP missing verification')
 except Exception:
  put(old);run(['php','artisan','view:clear']);print('GRN_DESKTOP_SHARE_ROLLBACK',flush=True);raise
 print('GRN_DESKTOP_SHARE_STAGING_PASS; DESKTOP_NATIVE_SHARE_DISABLED; MOBILE_SHARE_RETAINED; NO_DB_WRITES; NO_MESSAGES_SENT',flush=True)

#!/usr/bin/env python3
"""Change GRN supplier request wording; allow user-selected PDF file sharing on compatible devices."""
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
p=root/'resources/views/procurement/grn-print.blade.php'
old=p.read_text()
def once(s,a,b):
 if s.count(a)!=1:raise RuntimeError('STOP GRN source mismatch: '+a[:90])
 return s.replace(a,b,1)
new=once(old,r''' $amMessage="Dear ".$receipt->vendor_name.",\nGRN: ".$receipt->grn_no."\nDelivery Challan: ".$receipt->challan_no."\n";
 $amMessage.=($amGrnPending&&!$amGrnCancelled)?"Kindly provide the supplier invoice for the pending quantities as per our GRN. Please refer to the GRN PDF.\n":"Please refer to the GRN PDF for your records.\n";
 $amMessage.="Regards,\nASSAM MOTORS";''',r''' $amMessage="Dear ".$receipt->vendor_name.",\n\n";
 if($amGrnPending&&!$amGrnCancelled)$amMessage.="Kindly provide the supplier Tax Invoice for the pending quantities as per our GRN(Goods Receipt Note).\n\n";
 $amMessage.="GRN: ".$receipt->grn_no."\n\nDelivery Challan: ".$receipt->challan_no."\n\n";
 $amMessage.=($amGrnPending&&!$amGrnCancelled)?"Please refer to the GRN PDF.\n\n":"Please refer to the GRN PDF for your records.\n\n";
 $amMessage.="Regards,\n\nASSAM MOTORS";''')
new=once(new,'''  <small style="display:block;margin-top:6px">No document or message is sent until you attach the PDF and confirm in WhatsApp.</small>''',r'''  <div style="margin:12px 0 0;border-top:1px solid #cbd9e7;padding-top:10px">
   <label for="am-grn-request-text" style="display:block;font-weight:bold">Bill request message</label>
   <textarea id="am-grn-request-text" rows="7" readonly style="width:100%;box-sizing:border-box;margin:5px 0">{{ $amMessage }}</textarea>
   <button type="button" id="am-grn-copy-message" style="background:#174b7d">Copy Message</button>
   <div style="margin-top:10px" id="am-grn-share-file-controls" hidden>
    <label for="am-grn-pdf-file" style="display:block;font-weight:bold">Share saved GRN PDF</label>
    <input type="file" id="am-grn-pdf-file" accept="application/pdf,.pdf" style="display:block;margin:5px 0">
    <button type="button" id="am-grn-native-share" style="background:#16764b" disabled>Share PDF + Message</button>
    <small style="display:block;margin:6px 0">Choose the current GRN PDF. In the device share menu choose WhatsApp and verify the recipient is {{ $receipt->vendor_name }} (+{{ $amVendorDigits }}). The share menu cannot preselect a contact.</small>
   </div>
   <div id="am-grn-share-status" role="status" aria-live="polite" style="margin:6px 0"></div>
  </div>
  <small style="display:block;margin-top:6px">On WhatsApp Web, open the linked vendor chat and attach the PDF as a document. No document or message is sent until you confirm in WhatsApp.</small>''')
script=r'''<script>
(function(){
 const message=document.getElementById('am-grn-request-text');
 if(!message)return;
 const copy=document.getElementById('am-grn-copy-message');
 const controls=document.getElementById('am-grn-share-file-controls');
 const fileInput=document.getElementById('am-grn-pdf-file');
 const share=document.getElementById('am-grn-native-share');
 const status=document.getElementById('am-grn-share-status');
 const grn=@json((string)$receipt->grn_no);
 const say=(text)=>{status.textContent=text;};
 copy.addEventListener('click',async function(){
   try{await navigator.clipboard.writeText(message.value);say('Message copied. Paste it as the PDF caption in WhatsApp.');}
   catch(error){message.focus();message.select();say('Message selected. Press Ctrl+C to copy.');}
 });
 if(typeof navigator.share!=='function'||typeof navigator.canShare!=='function')return;
 controls.hidden=false;
 let selected=null;
 fileInput.addEventListener('change',async function(){
   selected=null;share.disabled=true;
   const f=fileInput.files&&fileInput.files[0];
   if(!f)return;
   if(!f.name.toLowerCase().endsWith('.pdf')||f.size===0||f.size>100*1024*1024){say('Select a non-empty PDF (up to 100 MB).');return;}
   if(!f.name.toUpperCase().includes(grn.toUpperCase())){say('Choose the PDF whose filename contains this GRN number: '+grn);return;}
   try{
     const magic=new TextDecoder().decode(await f.slice(0,5).arrayBuffer());
     if(fileInput.files[0]!==f)return;
     if(magic!=='%PDF-'){say('This file is not a PDF.');return;}
     const pdf=new File([f],f.name,{type:'application/pdf'});
     if(!navigator.canShare({files:[pdf]})){say('File sharing is not supported here. Open vendor WhatsApp and attach the PDF manually.');return;}
     selected=pdf;share.disabled=false;say('Selected: '+pdf.name+'. Verify the vendor in the share menu.');
   }catch(error){say('Unable to read this PDF. Use WhatsApp document attachment.');}
 });
 share.addEventListener('click',function(){
   if(!selected)return;
   const data={files:[selected],text:message.value};
   if(!navigator.canShare(data)){say('This device cannot share PDF and text together. Use WhatsApp document attachment and Copy Message.');return;}
   navigator.share(data).then(()=>say('Share handed to your device. Confirm delivery in WhatsApp.')).catch(error=>say(error&&error.name==='AbortError'?'Sharing cancelled.':'Sharing unavailable. Use WhatsApp document attachment.'));
 });
})();
</script>'''
new=once(new,'</body>',script+'</body>')
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(s):
 with tempfile.NamedTemporaryFile(mode='w',dir=p.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,p.stat().st_mode & 0o777);os.replace(tmp,p)
with tempfile.TemporaryDirectory() as td:
 d=Path(td);f=d/'candidate.blade.php';f.write_text(new);compiled=d/'compiled.php'
 run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)])
 run(['php','-l',str(compiled)])
 if p.read_text()!=old:raise RuntimeError('STOP concurrent edit')
 backup=Path(tempfile.mkdtemp(prefix='grn-message-share-',dir=root/'storage/app'));shutil.copy2(p,backup/p.name)
 try:
  put(new);run(['php','artisan','view:clear'])
  out=run(['php',str(Path(__file__).resolve().parent/'verify.php')]);print(out,flush=True)
  if 'GRN_MESSAGE_SHARE_RENDER_PASS' not in out:raise RuntimeError('STOP missing render test')
 except Exception:
  put(old);run(['php','artisan','view:clear']);print('GRN_MESSAGE_SHARE_ROLLBACK',flush=True);raise
 print('GRN_MESSAGE_SHARE_STAGING_PASS; NO_DB_WRITES; NO_MESSAGES_SENT',flush=True)

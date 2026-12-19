#!/usr/bin/env python3
"""GRN vendor-specific WhatsApp chat, existing browser PDF workflow, no external posting."""
from pathlib import Path
import sys,tempfile,subprocess,shutil,os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
p=root/'resources/views/procurement/grn-print.blade.php'
old=p.read_text()
anchor="""<div class="tools"><a href="{{ route('erp.procurement.grn.show',['grn'=>$receipt->id]) }}">Back to GRN</a> <button type="button" onclick="window.print()">Print / Save PDF</button></div>"""
if old.count(anchor)!=1:raise RuntimeError('STOP print toolbar mismatch')
toolbar=r"""{{-- AM_GRN_VENDOR_WHATSAPP_20261216: chat only; documents stay private and are manually attached. --}}
@php
 $amVendorRaw=trim((string)($receipt->vendor_mobile??''));
 $amVendorDigits=preg_match('/^\+?[0-9 ()-]+$/D',$amVendorRaw)?preg_replace('/\D+/','',$amVendorRaw):'';
 if(preg_match('/^[6-9][0-9]{9}$/D',$amVendorDigits))$amVendorDigits='91'.$amVendorDigits;
 elseif(preg_match('/^0[6-9][0-9]{9}$/D',$amVendorDigits))$amVendorDigits='91'.substr($amVendorDigits,1);
 elseif(preg_match('/^0091[6-9][0-9]{9}$/D',$amVendorDigits))$amVendorDigits=substr($amVendorDigits,2);
 $amVendorValid=preg_match('/^91[6-9][0-9]{9}$/D',$amVendorDigits)===1;
 $amGrnPending=$lines->contains(fn($l)=>(float)$l->qty_received-(float)$l->qty_billed>0.0005);
 $amGrnCancelled=in_array(strtolower(trim((string)$receipt->status)),['cancelled','canceled','void','reversed'],true);
 $amMessage="Dear ".$receipt->vendor_name.",\nGRN: ".$receipt->grn_no."\nDelivery Challan: ".$receipt->challan_no."\n";
 $amMessage.=($amGrnPending&&!$amGrnCancelled)?"Kindly provide the supplier invoice for the pending quantities as per our GRN. Please refer to the GRN PDF.\n":"Please refer to the GRN PDF for your records.\n";
 $amMessage.="Regards,\nASSAM MOTORS";
 $amWaUrl=$amVendorValid?'https://wa.me/'.$amVendorDigits.'?text='.rawurlencode($amMessage):null;
@endphp
<div class="tools">
 <a href="{{ route('erp.procurement.grn.show',['grn'=>$receipt->id]) }}">Back to GRN</a>
 <button type="button" onclick="window.print()">Print / Save PDF</button>
 @if($amWaUrl)
 <button type="button" id="am-grn-whatsapp-send" style="background:#16764b" onclick="document.getElementById('am-grn-wa-panel').hidden=false">Send WhatsApp</button>
 <div id="am-grn-wa-panel" hidden style="margin:10px 0;padding:12px;border:1px solid #cbd9e7;border-radius:6px;text-align:left;background:#f5f9fc">
  <div><strong>Send GRN PDF to {{ $receipt->vendor_name }}</strong> · +{{ $amVendorDigits }}</div>
  <p style="margin:6px 0">1. Save this GRN as PDF. 2. Open the linked vendor chat. 3. Attach the saved PDF using WhatsApp's document attachment and press Send.</p>
  <button type="button" onclick="window.print()">1. Save PDF</button>
  <a id="am-grn-vendor-chat" href="{{ $amWaUrl }}" target="_blank" rel="noopener noreferrer" style="background:#16764b">2. Open Vendor WhatsApp</a>
  <button type="button" style="background:#63778a" onclick="document.getElementById('am-grn-wa-panel').hidden=true">Close</button>
  <small style="display:block;margin-top:6px">No document or message is sent until you attach the PDF and confirm in WhatsApp.</small>
 </div>
 @else
 <button type="button" disabled title="Add a valid Indian mobile number in Vendor Master" style="opacity:.55;cursor:not-allowed">Send WhatsApp</button>
 <div style="margin-top:6px;color:#8b4c20">Valid vendor mobile number required in Vendor Master.</div>
 @endif
</div>"""
new=old.replace(anchor,toolbar,1)
def run(args):return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(s):
 with tempfile.NamedTemporaryFile(mode='w',dir=p.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
 os.chmod(tmp,p.stat().st_mode & 0o777);os.replace(tmp,p)
with tempfile.TemporaryDirectory() as td:
 f=Path(td)/'candidate.blade.php';f.write_text(new);compiled=Path(td)/'compiled.php'
 run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)])
 run(['php','-l',str(compiled)])
 if p.read_text()!=old:raise RuntimeError('STOP concurrent edit')
 backup=Path(tempfile.mkdtemp(prefix='grn-whatsapp-',dir=root/'storage/app'));shutil.copy2(p,backup/p.name)
 try:
  put(new);run(['php','artisan','view:clear'])
  out=run(['php',str(Path(__file__).resolve().parent/'verify.php')]);print(out,flush=True)
  if 'GRN_VENDOR_WHATSAPP_RENDER_PASS' not in out:raise RuntimeError('STOP missing render verification')
 except Exception:
  put(old);run(['php','artisan','view:clear']);print('GRN_VENDOR_WHATSAPP_ROLLBACK',flush=True);raise
 print('GRN_VENDOR_WHATSAPP_STAGING_PASS; MANUAL_PDF_ATTACHMENT; NO_DB_WRITES; NO_MESSAGES_SENT',flush=True)

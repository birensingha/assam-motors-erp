{{-- AM_JC_CUSTOMER_WHATSAPP_V1: private customer summary; no automatic message send. --}}
@php
 $amJcRaw=trim((string)($job->customer_phone??''));
 $amJcDigits=preg_match('/^\+?[0-9 ()-]+$/D',$amJcRaw)?preg_replace('/\D+/','',$amJcRaw):'';
 if(preg_match('/^[6-9][0-9]{9}$/D',$amJcDigits))$amJcDigits='91'.$amJcDigits;
 elseif(preg_match('/^0[6-9][0-9]{9}$/D',$amJcDigits))$amJcDigits='91'.substr($amJcDigits,1);
 elseif(preg_match('/^0091[6-9][0-9]{9}$/D',$amJcDigits))$amJcDigits=substr($amJcDigits,2);
 $amJcValid=preg_match('/^91[6-9][0-9]{9}$/D',$amJcDigits)===1;
 $amJcName=trim((string)$job->customer_name)?:'Customer';
 $amJcModel=trim(($job->vehicle_make??'').' '.($job->vehicle_model??''))?:'—';
 $amJcMessage="Dear ".$amJcName.",\n\nPlease find attached the Job Card Summary for your vehicle.\n\nJob Card No.: ".$job->job_no."\nVehicle No.: ".($job->vehicle_reg_no?:'—')."\nVehicle Model: ".$amJcModel."\n\nThank you for choosing Assam Motors.\n\nRegards,\nASSAM MOTORS";
 $amJcWa=$amJcValid?'https://wa.me/'.$amJcDigits.'?text='.rawurlencode($amJcMessage):null;
@endphp
<style>
.am-jc-share{box-sizing:border-box;max-width:190mm;margin:6px auto 10px;padding:0 2px;font:12px/1.5 Arial,sans-serif;color:#173653}
.am-jc-share button,.am-jc-share a{display:inline-flex;align-items:center;justify-content:center;background:#174b7d;color:#fff;border:0;border-radius:5px;min-height:30px;padding:4px 10px;text-decoration:none;cursor:pointer;font:inherit;box-sizing:border-box}
.am-jc-share button:disabled{opacity:.55;cursor:not-allowed}.am-jc-share .am-jc-green{background:#16764b}
.am-jc-share .am-jc-row{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.am-jc-share textarea{width:100%;box-sizing:border-box;margin:5px 0;resize:vertical;font:inherit}
.am-jc-share [hidden]{display:none!important}
@media print{.am-jc-share{display:none!important}}
</style>
<div class="am-jc-share">
 @if($amJcWa)
 <button type="button" class="am-jc-green" id="am-jc-whatsapp-send" aria-controls="am-jc-wa-panel" aria-expanded="{{ request()->query('share')==='1'?'true':'false' }}">Send WhatsApp to Customer</button>
 <div id="am-jc-wa-panel" @if(request()->query('share')!=='1') hidden @endif style="margin-top:6px;padding:10px;border:1px solid #cbd9e7;border-radius:6px;background:#f5f9fc">
  <strong>Send Job Card Summary to {{ $amJcName }}</strong> · +{{ $amJcDigits }}
  <p style="margin:6px 0">Verify the customer and vehicle. Save this customer summary as PDF, open the customer WhatsApp chat, attach the PDF as a document and press Send.</p>
  @if($amMismatch)<p style="color:#9b3528;font-weight:bold">Finance review required: the saved totals differ from the current item calculation. Review the summary before sharing.</p>@endif
  <div class="am-jc-row">
   <button type="button" onclick="window.print()">1. Save PDF</button>
   <a id="am-jc-customer-chat" href="{{ $amJcWa }}" target="_blank" rel="noopener noreferrer" class="am-jc-green">2. Open Customer WhatsApp</a>
   <button type="button" id="am-jc-close" style="background:#63778a">Close</button>
  </div>
  <label for="am-jc-message" style="display:block;margin-top:8px;font-weight:bold">Customer message</label>
  <textarea id="am-jc-message" rows="8" readonly>{{ $amJcMessage }}</textarea>
  <button type="button" id="am-jc-copy">Copy Message</button>
  <div id="am-jc-share-controls" hidden style="margin-top:8px">
   <label for="am-jc-file" style="display:block;font-weight:bold">Share saved Job Card PDF</label>
   <div class="am-jc-row"><input id="am-jc-file" type="file" accept="application/pdf,.pdf"><button type="button" class="am-jc-green" id="am-jc-native-share" disabled>Share PDF + Message</button></div>
   <small>Choose the current Job Card PDF. In the device share menu choose WhatsApp and verify the recipient is {{ $amJcName }} (+{{ $amJcDigits }}). The share menu cannot preselect a contact.</small>
  </div>
  <div id="am-jc-status" role="status" aria-live="polite" style="margin:6px 0"></div>
  <small>WhatsApp Web requires manual document attachment. Nothing is sent until you confirm in WhatsApp.</small>
 </div>
 @else
 <button type="button" disabled>Send WhatsApp to Customer</button>
 <span>Valid customer mobile number required on the Job Card.</span>
 @endif
</div>
<script>
(function(){
 const message=document.getElementById('am-jc-message');if(!message)return;
 const panel=document.getElementById('am-jc-wa-panel'),toggle=document.getElementById('am-jc-whatsapp-send'),close=document.getElementById('am-jc-close');
 const show=on=>{panel.hidden=!on;toggle.setAttribute('aria-expanded',String(on));};
 toggle.addEventListener('click',()=>show(panel.hidden));close.addEventListener('click',()=>show(false));
 const status=document.getElementById('am-jc-status'),say=t=>{status.textContent=t;};
 document.getElementById('am-jc-copy').addEventListener('click',async()=>{
  try{await navigator.clipboard.writeText(message.value);say('Message copied. Paste it as PDF caption in WhatsApp.');}
  catch(e){message.focus();message.select();say('Message selected. Press Ctrl+C to copy.');}
 });
 if(typeof navigator.share!=='function'||typeof navigator.canShare!=='function')return;
 const controls=document.getElementById('am-jc-share-controls'),input=document.getElementById('am-jc-file'),share=document.getElementById('am-jc-native-share');
 const jc=@json((string)$job->job_no);
 controls.hidden=false;let selected=null;
 input.addEventListener('change',async()=>{
  selected=null;share.disabled=true;
  const f=input.files&&input.files[0];if(!f)return;
  if(!f.name.toLowerCase().endsWith('.pdf')||!f.size||f.size>100*1024*1024){say('Select a non-empty PDF up to 100 MB.');return;}
  if(!f.name.toUpperCase().includes(jc.toUpperCase())){say('Choose the PDF whose filename contains this Job Card number: '+jc);return;}
  try{
   const magic=new TextDecoder().decode(await f.slice(0,5).arrayBuffer());if(input.files[0]!==f)return;
   if(magic!=='%PDF-'){say('This file is not a PDF.');return;}
   const pdf=new File([f],f.name,{type:'application/pdf'});
   if(!navigator.canShare({files:[pdf]})){say('File sharing unavailable. Open customer WhatsApp and attach manually.');return;}
   selected=pdf;share.disabled=false;say('Selected: '+pdf.name+'. Verify customer in share menu.');
  }catch(e){say('Unable to read PDF. Attach using WhatsApp.');}
 });
 share.addEventListener('click',()=>{
  if(!selected)return;const data={files:[selected],text:message.value};
  if(!navigator.canShare(data)){say('Device cannot share PDF and text together. Use WhatsApp attachment and Copy Message.');return;}
  navigator.share(data).then(()=>say('Share handed to your device. Confirm delivery in WhatsApp.')).catch(e=>say(e&&e.name==='AbortError'?'Sharing cancelled.':'Sharing unavailable. Attach PDF manually.'));
 });
})();
</script>

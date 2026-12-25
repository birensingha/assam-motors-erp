<?php
declare(strict_types=1);
/**
 * AM291: non-financial payment-form error visibility hotfix.
 * Never edits payment amount, bill allocation, server business logic, DB or JS guards.
 *
 * php apply.php check|apply|verify STAGING_ROOT
 */
$mode=$argv[1]??'';$root=realpath($argv[2]??'');
if(!in_array($mode,['check','apply','verify'],true)||!$root||basename($root)!=='assam-erp-staging'||!is_file($root.'/artisan')){fwrite(STDERR,"AM291_STOP_BAD_ARGS\n");exit(2);}
$file=$root.'/resources/views/payments/create.blade.php';if(!is_file($file)||is_link($file)){fwrite(STDERR,"AM291_STOP_NO_PAYMENT_FORM\n");exit(2);}
$marker='AM291_PAYMENT_FORM_SAVE_FEEDBACK_V1';
$panel=<<<'BLADE'
{{-- AM291_PAYMENT_FORM_SAVE_FEEDBACK_V1: read-only explanation, no save-guard changes. --}}
<div id="am291-payment-save-help" role="status" aria-live="polite" style="margin:10px 0 0;border:1px solid #c4d7e8;border-radius:7px;padding:9px 12px;background:#f7fbff;color:#194365;font-size:12px;">
  Payment entry guidance will appear here if posting is blocked.
  @if($errors->any())
    <div style="color:#ae2020;font-weight:650;margin-top:4px">Payment not posted:</div>
    <ul style="margin:4px 0 0;padding-left:18px;color:#9b2222">
      @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
    </ul>
  @endif
</div>
BLADE;
$script=<<<'BLADE'
<script id="am291-payment-save-feedback-script">
(function(){
'use strict';
// Read-only diagnostics; DO NOT change disabled state, input values, request key,
// purchase allocations, form submission, vendor/accounting data, or any backend logic.
function init(){
  const form=document.getElementById('payment-form'),
    status=document.getElementById('am291-payment-save-help'),
    save=document.getElementById('p133-save');
  if(!form||!status||!save)return;
  const get=id=>document.getElementById(id);
  let previous='';
  function update(){
    const category=get('am230-payee-type')?.value||'VENDOR',
      source=get('source-type')?.value||'',
      amount=Number(get('payment-value')?.value||0),
      vendor=get('payment-vendor')?.value||'',
      multi=get('p133-multi-toggle')?.checked===true;
    let message='';
    if(category==='VENDOR'){
      const selected=!!vendor || !!get('p133-multi-vendor')?.value;
      const refType=['PURCHASE_INVOICE','OSL_JOB','EXPENSE_VOUCHER'].includes(source);
      if(!(amount>0)) message='Enter Amount Paid greater than ₹0.';
      else if(!selected)message='Select the Vendor Master before posting.';
      else if(multi && save.disabled){
        const explanation=(get('p133-multi-error')?.textContent||'').trim();
        message=explanation||'Multi-bill payment: select at least one valid bill and confirm its allocated amount.';
      }
      else if(!multi && refType && !get('source-key')?.value){
        message='Against Reference: select the outstanding Purchase / OSL / Expense bill first.';
      }
      else message=save.disabled
        ?'Posting not ready. Check Payment Against, selected bill, date, amount and source details.'
        :'Ready to submit. The server will verify the transaction and prevent overpayment.';
    }else if(category==='STAFF'){
      const kind=get('am237-mode')?.value||'';
      const staff=get('am231-staff-select')?.value||'';
      const staffNew=get('am283-staff-new-reference-save');
      message=!staff?'Select Staff from Staff Master.'
        :kind==='NEW_REFERENCE'&&staffNew?.disabled
          ?'Staff New Reference: enter Account Name (2+ characters), Narration (6+ characters), payment date and amount. The separate Staff button will then enable.'
        :save.disabled?'Complete the Staff payment details shown above. Salary and advance validations remain enforced.'
        :'Staff payment ready for server-side verification.';
    }else if(category==='CUSTOMER'){
      message=save.disabled?'Complete Customer, Reference/Advance, Amount, Account and Notes. Server checks the available credit.'
        :'Customer payment ready for server-side verification.';
    }
    if(message!==previous){previous=message;
      const child=status.querySelector('ul');const error=!!child;
      status.firstChild.textContent=message;
      status.style.borderColor=error?'#d18b8b':'#c4d7e8';
    }
  }
  form.addEventListener('input',update,true);
  form.addEventListener('change',update,true);
  const watch=new MutationObserver(update);
  watch.observe(save,{attributes:true,attributeFilter:['disabled'],childList:true,characterData:true});
  const staffSave=get('am283-staff-new-reference-save');
  if(staffSave)watch.observe(staffSave,{attributes:true,attributeFilter:['disabled']});
  update();
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});
else init();
})();
</script>
BLADE;
function sanity(string $data,bool $installed): void {
 global $marker,$panel,$script;
 if(!str_contains($data,'id="payment-form"')||!str_contains($data,'id="p133-save"')||
    !str_contains($data,"@endsection")||!str_contains($data,'AM283_STAFF_NEW_REFERENCE_PAYMENT'))
    throw new RuntimeException("AM291_STOP_PAYMENT_FORM_SOURCE_CHANGED");
 if($installed && (substr_count($data,$marker)!==1 ||
    !str_contains($data,$panel)||!str_contains($data,$script)))
    throw new RuntimeException("AM291_STOP_PARTIAL_INSTALL");
 if(!$installed && str_contains($data,$marker))
    throw new RuntimeException("AM291_STOP_DUPLICATE_MARKER");
}
function runCommand(string $root,array $cmd): void {
 $p=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes,$root);
 if(!is_resource($p))throw new RuntimeException("AM291_EXEC_START_FAILED");
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
 fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);
 if($code!==0)throw new RuntimeException("AM291_VIEW_COMPILE_FAILED_".substr($out.$err,-240));
}
function verifyView(string $root): void {
 runCommand($root,['php','artisan','view:clear']);
 runCommand($root,['php','artisan','view:cache']);
 runCommand($root,['php','artisan','view:clear']);
 echo "AM291_BLADE_COMPILE_PASS\n";
}
$old=file_get_contents($file);
if($mode==='verify'){sanity($old,true);verifyView($root);echo "AM291_PAYMENT_SAVE_GUIDANCE_STAGING_VERIFIED\n";exit;}
if(str_contains($old,$marker)){sanity($old,true);echo "AM291_ALREADY_INSTALLED\n";exit;}
sanity($old,false);
$tag='</form>';
if(substr_count($old,$tag)!==1)throw new RuntimeException("AM291_STOP_FORM_ANCHOR_MISMATCH");
if(substr_count($old,'@endsection')!==1)throw new RuntimeException("AM291_STOP_SCRIPT_ANCHOR_MISMATCH");
$new=str_replace($tag,"\n".$panel."\n".$tag,$old);
$new=str_replace('@endsection',$script."\n@endsection",$new);
sanity($new,true);
echo "AM291_PAYMENT_UI_PREFLIGHT_PASS\n";
if($mode==='check')exit;
$backup=$root.'/storage/app/am-backups/am291-payment-form-feedback-'.gmdate('Ymd\THis\Z');
if(!mkdir($backup,0700,true))throw new RuntimeException("AM291_BACKUP_FAILED");
file_put_contents($backup.'/payment-create-before.blade.php',$old);
chmod($backup.'/payment-create-before.blade.php',0600);
if(file_get_contents($file)!==$old)throw new RuntimeException("AM291_STOP_CONCURRENT_EDIT");
try{
 if(file_put_contents($file,$new,LOCK_EX)===false)throw new RuntimeException("AM291_WRITE_FAILED");
 verifyView($root);
 sanity(file_get_contents($file),true);
 echo "AM291_STAGING_PAYMENT_FORM_GUIDANCE_INSTALLED\n";
}catch(Throwable $e){
 file_put_contents($file,$old,LOCK_EX);
 try{runCommand($root,['php','artisan','view:clear']);}catch(Throwable $ignored){}
 echo "AM291_STAGING_VIEW_ROLLED_BACK\n";echo 'AM291_ROLLBACK_REASON '.preg_replace('/[^A-Za-z0-9 .:_-]/','',substr($e->getMessage(),0,240))."\n";throw $e;
}
echo "AM291_FINANCIAL_SERVICES_AND_DATABASE_UNCHANGED\n";

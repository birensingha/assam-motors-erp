/* AM284_REQUEST_KEY_RECOVERY — collision-specific UI, no automatic reposts.
 * Browser-local draft data must never restore payment idempotency UUID.
 */
(function(){
'use strict';
function init(){
  var button=document.getElementById('am284-new-payment-key');
  var warning=document.getElementById('am284-collision-warning');
  var form=document.getElementById('payment-form');
  var key=form&&form.querySelector('input[name="request_key"]');
  if(!button||!warning||!key)return;
  button.addEventListener('click',function(){
    if(!window.confirm(
      'Before starting a separate payment, check the Payment Register for the earlier voucher. '+
      'A new Request ID allows a DIFFERENT payment to be posted. '+
      'Continue only if the intended payment has not already been recorded.'
    ))return;
    if(!window.crypto||typeof window.crypto.randomUUID!=='function'){
      warning.textContent='Secure new Request ID generation is unavailable. Open a fresh Payment Voucher from Payment Register instead.';
      return;
    }
    var fresh=window.crypto.randomUUID();
    if(!/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(fresh)){
      warning.textContent='Could not generate a secure payment Request ID. No change was made.';
      return;
    }
    key.value=fresh;
    key.dispatchEvent(new Event('change',{bubbles:true}));
    button.disabled=true;
    button.textContent='New Request ID ready';
    warning.textContent='Fresh Request ID generated for a SEPARATE payment. Re-select Staff, choose New Reference, review the date, amount and narration. Do not repost a payment already recorded.';
    warning.setAttribute('role','status');
  });
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});
else init();
})();
/* AM283_STAFF_NEW_REFERENCE_PAYMENT — explicit isolated Staff New Reference
 * submit, leaving the old Vendor-only payment form guards unchanged.
 * Existing source staff_id is the ONLY identity used; server validates all.
 */
(function(){
'use strict';
function init(){
 const $=id=>document.getElementById(id);
 const form=$('payment-form'),category=$('am230-payee-type');
 const staff=$('am231-staff-select'),pick=$('am237-payee-selected');
 const mode=$('am237-mode'),originalSave=$('p133-save');
 const save=$('am283-staff-new-reference-save'),info=$('am283-staff-new-reference-info');
 const amount=form?.querySelector('[name="amount"]');
 const payDate=form?.querySelector('[name="payment_date"]');
 const paymentMode=form?.querySelector('[name="payment_mode"]');
 const account=form?.querySelector('[name="account_name"]');
 const ref=form?.querySelector('[name="reference_no"]');
 const notes=form?.querySelector('[name="notes"]');
 const requestKey=form?.querySelector('[name="request_key"]');
 const token=form?.querySelector('[name="_token"]');
 if([form,category,staff,pick,mode,originalSave,save,info,amount,payDate,
     paymentMode,account,notes,requestKey,token].some(x=>!x))return;
 let submitting=false;
 const isStaff=()=>category.value==='STAFF' && !!staff.value &&
  pick.textContent.trim().toLocaleLowerCase('en-IN').startsWith('staff');
 const isNewRef=()=>isStaff()&&mode.value==='NEW_REFERENCE';
 function valid(){
  if(!isNewRef()||submitting)return false;
  const value=String(amount.value||'').trim();
  if(!/^\d{1,8}(?:\.\d{1,2})?$/.test(value)||!(Number(value)>0))return false;
  if(!/^\d{4}-\d{2}-\d{2}$/.test(payDate.value||''))return false;
  if(!['Cash','UPI','Bank Transfer','Cheque','Card'].includes(paymentMode.value))return false;
  if((account.value||'').trim().length<2)return false;
  if((notes.value||'').trim().length<6)return false;
  if(!/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(requestKey.value||''))return false;
  return !!token.value;
 }
 function sync(){
  const show=isNewRef();
  originalSave.style.display=show?'none':'';
  save.hidden=!show;
  info.hidden=!show;
  if(!show)return;
  // The standard AM230/AM231/AM237 form intentionally blocks non-vendors.
  // This separate submit is scoped to New Reference Staff only.
  save.disabled=!valid();
  info.textContent=valid()
    ?'New Reference ready. Accounting: Staff Unallocated Advance Dr / Cash-Bank Cr; original payment voucher linked to Staff Ledger.'
    :'Select Staff, Payment Date, Amount, Payment Mode, Cash/Bank Account and Narration (6+ characters). This is a recoverable advance until allocated.';
 }
 [category,staff,mode,amount,payDate,paymentMode,account,notes,requestKey].forEach(x=>{
  x.addEventListener('change',sync);x.addEventListener('input',sync);
 });
 new MutationObserver(sync).observe(pick,{childList:true,characterData:true,subtree:true});
 save.addEventListener('click',function(){
  if(!valid()){sync();info.focus();return;}
  const name=pick.textContent.trim();
  if(!window.confirm('Post ₹'+Number(amount.value).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2})
    +' as a NEW, UNALLOCATED STAFF ADVANCE to '+name+'?\nIt will NOT be booked as a salary expense or staff purchase.'))return;
  submitting=true;save.disabled=true;save.textContent='POSTING…';
  const newForm=document.createElement('form');
  newForm.method='POST';newForm.action=form.action;
  newForm.style.display='none';
  const fields={
   _token:token.value,
   payee_category:'STAFF',staff_id:staff.value,
   staff_payment_against:'NEW_REFERENCE',staff_payment_kind:'STAFF_NEW_REFERENCE',
   source_type:'NEW_REFERENCE',payment_date:payDate.value,
   amount:amount.value,payment_mode:paymentMode.value,
   account_name:account.value,reference_no:ref?.value||'',
   notes:notes.value,request_key:requestKey.value
  };
  for(const [key,value] of Object.entries(fields)){
   const node=document.createElement('input');node.type='hidden';node.name=key;node.value=value;
   newForm.appendChild(node);
  }
  document.body.appendChild(newForm);
  // Not the locked vendor form: native browser POST. All fields are validated
  // again on the server, with exact Staff Master and balanced journal.
  newForm.submit();
 });
 sync();
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});
else init();
})();

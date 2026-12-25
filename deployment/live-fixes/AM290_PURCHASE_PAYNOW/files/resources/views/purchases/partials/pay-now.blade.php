{{-- AM290_PURCHASE_PAYNOW_V1: shared Parts + OSL Purchase inline supplier payment. --}}
<section class="am290-purchase-payment" aria-labelledby="am290-pay-title">
  <div class="am290-pay-header">
    <div>
      <h3 id="am290-pay-title">Payment at Purchase</h3>
      <small>Same Purchase Bill + Payment Voucher, automatically bill-wise allocated. Optional.</small>
    </div>
    <label class="am290-choice">
      <input type="checkbox" name="pay_now" value="1" id="am290-pay-toggle" @checked(old('pay_now')==='1')>
      Pay Supplier Now
    </label>
  </div>
  <input type="hidden" name="pay_request_key" value="{{ old('pay_request_key', (string) \Illuminate\Support\Str::uuid()) }}">
  <div id="am290-pay-fields" class="am290-pay-fields" @if(old('pay_now')!=='1') hidden @endif>
    <label>Payment Date
      <input type="date" name="pay_date" value="{{ old('pay_date',now('Asia/Kolkata')->toDateString()) }}" data-am290-required>
    </label>
    <label>Amount Paid (₹)
      <input type="number" name="pay_amount" min="0.01" step="0.01" inputmode="decimal" placeholder="0.00" value="{{ old('pay_amount') }}" data-am290-required>
    </label>
    <label>Mode
      <select name="pay_mode" data-am290-required>
        @foreach(['Cash','UPI','Bank Transfer','Cheque','Card'] as $mode)
          <option value="{{ $mode }}" @selected(old('pay_mode','Cash')===$mode)>{{ $mode }}</option>
        @endforeach
      </select>
    </label>
    <label>Transaction / Reference No.
      <input name="pay_reference" maxlength="150" value="{{ old('pay_reference') }}" placeholder="UPI / Bank / Cash reference">
    </label>
    <label>Bank / Account (optional)
      <input name="pay_account" maxlength="120" value="{{ old('pay_account') }}" placeholder="Bank or UPI account">
    </label>
    <label>Payment Notes (optional)
      <input name="pay_note" maxlength="500" value="{{ old('pay_note') }}" placeholder="Supplier payment remarks">
    </label>
  </div>
  <div class="am290-pay-note" role="status" aria-live="polite" id="am290-pay-status">
    <span>Pay Later: purchase saves normally, without creating a Payment Voucher.</span>
  </div>
  @error('pay_amount')<small class="am290-pay-error">{{ $message }}</small>@enderror
  @error('pay_request_key')<small class="am290-pay-error">{{ $message }}</small>@enderror
  @error('pay_date')<small class="am290-pay-error">{{ $message }}</small>@enderror
</section>
<style>
.am290-purchase-payment{margin:16px 0;border:1px solid #cedeed;border-radius:10px;background:#f8fbff;padding:15px 16px;color:#1c3b57;font-size:12px}
.am290-pay-header{display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap}
.am290-pay-header h3{font-size:16px;margin:0 0 4px}
.am290-pay-header small{font-size:12px;color:#5e7386}
.am290-choice{display:inline-flex;align-items:center;gap:8px;font-size:13px;font-weight:700}
.am290-choice input{height:16px;width:16px}
.am290-pay-fields{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:14px}
.am290-pay-fields[hidden]{display:none!important}
.am290-pay-fields label{font-size:11px;color:#425c72;display:grid;gap:5px}
.am290-pay-fields input,.am290-pay-fields select{height:35px;min-height:35px;border:1px solid #becfdf;border-radius:6px;background:white;padding:6px 8px;min-width:0;width:100%;font-size:12px;box-sizing:border-box}
.am290-pay-note{margin-top:9px;color:#496a83;font-size:12px}
.am290-pay-error{display:block;color:#a11e1e;font-size:12px;margin-top:6px}
@media(max-width:740px){.am290-pay-fields{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:480px){.am290-pay-fields{grid-template-columns:1fr}}
</style>
<script>
(function(){
  function init(){
    const section=document.querySelector('.am290-purchase-payment');
    if(!section)return;
    const toggle=section.querySelector('#am290-pay-toggle');
    const fields=section.querySelector('#am290-pay-fields');
    const status=section.querySelector('#am290-pay-status');
    const amount=section.querySelector('[name="pay_amount"]');
    const form=section.closest('form');
    function update(){
      const enabled=toggle.checked;
      fields.hidden=!enabled;
      fields.querySelectorAll('[data-am290-required]').forEach(el=>{el.required=enabled;el.disabled=!enabled});
      fields.querySelectorAll('input,select').forEach(el=>{if(!enabled)el.disabled=true;else el.disabled=false;});
      status.textContent=enabled
        ? 'Pay Now: Purchase and Payment Voucher will be posted together. If any validation fails, neither will be posted.'
        : 'Pay Later: purchase saves normally, without creating a Payment Voucher.';
    }
    toggle.addEventListener('change',update);update();
    if(form)form.addEventListener('submit',()=>{
      if(toggle.checked)status.textContent='Saving Purchase and Payment together; do not resubmit.';
    });
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);
  else init();
})();
</script>

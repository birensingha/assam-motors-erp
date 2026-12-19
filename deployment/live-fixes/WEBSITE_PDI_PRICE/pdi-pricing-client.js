// AM_WEBSITE_PDI_PRICING_V1 — authoritative website pricing, no private configuration.
let PDI_PRICE = null;
let amPdiRate = null;
let amPdiRateRequest = null;
const amPdiApiUrl = new URL('api/pdi-price.php', document.currentScript.src);
function amPdiMoney(paise) {
  return '₹'+(paise/100).toLocaleString('en-IN',{minimumFractionDigits:0,maximumFractionDigits:2});
}
function amPdiPriceText() { return amPdiRate ? amPdiMoney(amPdiRate.payable_paise) : 'Price unavailable'; }
function amApplyPdiRate(rate) {
  amPdiRate=rate; PDI_PRICE=rate?rate.payable_paise/100:null;
  const hasOffer=!!rate&&rate.effective_discount_bps>0;
  const label=rate?amPdiPriceText():'Price unavailable';
  const percent=hasOffer?(rate.effective_discount_bps/100).toLocaleString('en-IN',{maximumFractionDigits:2}):'';
  const set=(selector,value)=>document.querySelectorAll(selector).forEach(el=>el.textContent=value);
  const show=(selector,on)=>document.querySelectorAll(selector).forEach(el=>el.style.display=on?'':'none');
  set('.pdi-price-new',label);
  set('.pdi-price-old',rate?amPdiMoney(rate.regular_paise):'');
  set('.pdi-price-save',hasOffer?'SAVE '+percent+'%':'');
  show('.pdi-price-old,.pdi-price-save,.pdi-topbar-badge',hasOffer);
  document.querySelectorAll('.pdi-topbar-price').forEach(el=>{
    el.textContent=label;
    if(hasOffer){ const old=document.createElement('span');old.className='old';old.textContent=amPdiMoney(rate.regular_paise);el.append(' ',old); }
  });
  document.querySelectorAll('.pdi-banner').forEach(el=>{
    el.dataset.pdiOffer=hasOffer?'1':'0';el.dataset.pdiRibbon=hasOffer?percent+'% OFF':'';
    for(const pseudo of ['::before','::after']){
      if(/\d+(?:\.\d+)?%\s*OFF/i.test(getComputedStyle(el,pseudo).content||'')){
        let style=document.getElementById('amPdiRibbonOverride');
        if(!style){style=document.createElement('style');style.id='amPdiRibbonOverride';document.head.append(style);}
        const rule='.pdi-banner'+pseudo+'{content:attr(data-pdi-ribbon)!important}';
        if(!style.textContent.includes(rule))style.textContent+=rule;
      }
    }
  });
  document.querySelectorAll('[class*="pdi"][class*="ribbon"]').forEach(el=>{el.textContent=hasOffer?percent+'% OFF':'';el.style.display=hasOffer?'':'none';});
  document.querySelectorAll('.pdi-btn').forEach(el=>{el.disabled=!rate;el.textContent=rate?'Book PDI @ '+label+' →':'PDI price unavailable';});
  document.querySelectorAll('.pdi-topbar-btn').forEach(el=>el.disabled=!rate);
  document.title='Assam Motors — PDI'+(rate?' @ '+label+(hasOffer?' ('+percent+'% OFF)':''):'')+' | Car Service & Spare Parts Guwahati';
  const meta=document.querySelector('meta[name="description"]');if(meta)meta.content='Car Pre-Delivery Inspection (PDI)'+(rate?' @ '+label+(hasOffer?' ('+percent+'% OFF)':''):'')+'. 150+ point new car checkup. Genuine spare parts, workshop service, car repair in Guwahati.';
  if(typeof isPdiSelected==='function'&&isPdiSelected()){
    const subtitle=document.getElementById('bookingModalSubtitle');if(subtitle)subtitle.textContent='150+ point inspection — '+label;
    const summary=document.getElementById('bookingPriceSummary');if(summary&&summary.querySelector('strong'))summary.querySelector('strong').textContent=label;
  }
  return rate;
}
async function amLoadPdiRate(){
  if(amPdiRateRequest)return amPdiRateRequest;
  amPdiRateRequest=(async()=>{
    try{
      const res=await fetch(amPdiApiUrl,{cache:'no-store',credentials:'same-origin'});
      if(!res.ok)throw new Error('PDI price unavailable');
      const rate=await res.json();
      if(!Number.isInteger(rate.payable_paise)||rate.payable_paise<1||!Number.isInteger(rate.regular_paise)||!Number.isInteger(rate.effective_discount_bps))throw new Error('Invalid PDI price');
      return amApplyPdiRate(rate);
    }catch(e){return amApplyPdiRate(null);}
    finally{amPdiRateRequest=null;}
  })();
  return amPdiRateRequest;
}
document.addEventListener('DOMContentLoaded',()=>{amLoadPdiRate();});

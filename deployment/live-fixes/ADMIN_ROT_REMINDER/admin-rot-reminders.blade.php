{{-- AM_ADMIN_ROT_REMINDER_V1: admin-only read-side alert, no ROT state changes. --}}
<style>
.amrot-trigger{display:inline-flex!important;align-items:center;gap:5px;flex:none;background:#214772;color:#f5faff;border:1px solid #547ba7;border-radius:7px;padding:7px 10px;font:700 11px Arial,sans-serif;cursor:pointer;white-space:nowrap}
.amrot-trigger.has-alerts{background:#fff2cd;color:#784b00;border-color:#e5b955}
.amrot-trigger.has-overdue{background:#ffe3e1;color:#9a2424;border-color:#e68d87}
.amrot-trigger [data-amrot-count]{min-width:14px;text-align:center;border-radius:5px;background:rgba(255,255,255,.22);padding:1px 3px}
#amrot-panel[hidden],#amrot-footer[hidden],.amrot-trigger[hidden]{display:none!important}
#amrot-panel{position:fixed;z-index:12000;right:18px;bottom:18px;width:min(420px,calc(100vw - 24px));max-height:min(70vh,560px);overflow:auto;background:#fff;color:#173b59;border:1px solid #b6cadd;border-radius:10px;box-shadow:0 8px 28px #102e5638;font:13px/1.45 Arial,sans-serif;box-sizing:border-box}
#amrot-panel *{box-sizing:border-box}
.amrot-head{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:12px 14px;background:#14365d;color:white;position:sticky;top:0;z-index:1}
.amrot-head strong{font-size:14px}
.amrot-close{border:1px solid #96b3d3;color:white;background:#244e7f;border-radius:5px;padding:4px 8px;cursor:pointer;font-size:16px}
.amrot-info{font-size:12px;color:#4c6275;padding:10px 14px 5px}
.amrot-list{padding:0 12px 10px}
.amrot-item{background:#fffaf0;border:1px solid #e9d49d;border-left:4px solid #c78b20;border-radius:6px;padding:10px;margin:7px 0}
.amrot-item.overdue{background:#fff2f1;border-color:#e8b3ad;border-left-color:#bc3a30}
.amrot-line{display:flex;justify-content:space-between;align-items:center;gap:8px;font-weight:700}
.amrot-timer{font:700 12px Arial,sans-serif;color:#87530a;white-space:nowrap;font-variant-numeric:tabular-nums}
.amrot-item.overdue .amrot-timer{color:#ad3027}
.amrot-description{color:#233f55;margin:5px 0;overflow-wrap:anywhere}
.amrot-ref{font-size:11px;color:#536b80;overflow-wrap:anywhere}
.amrot-link{display:inline-block;margin-top:8px;padding:5px 9px;border:1px solid #b9cee3;border-radius:5px;background:#eaf2fa;color:#164b7d;font-weight:700;text-decoration:none}
.amrot-footer{display:flex;justify-content:flex-end;padding:8px 13px;border-top:1px solid #dde7ef;background:white;position:sticky;bottom:0}
.amrot-snooze{border:1px solid #becddc;background:white;color:#174b7d;border-radius:5px;font:700 12px Arial,sans-serif;padding:6px 10px;cursor:pointer}
@media(max-width:750px){#amrot-panel{right:12px;bottom:12px}.amrot-trigger{padding:6px 7px}}
@media print{#amrot-panel,.amrot-trigger{display:none!important}}
</style>
<aside id="amrot-panel" hidden aria-label="ROT Reminders" data-url="{{ route('erp.rot-reminders.poll') }}" data-user="{{ auth()->id() }}">
  <div class="amrot-head"><strong>ROT Reminders</strong><button type="button" class="amrot-close" id="amrot-close" aria-label="Minimize reminders">×</button></div>
  <div id="amrot-info" class="amrot-info" role="status" aria-live="polite">Checking running ROTs…</div>
  <div id="amrot-list" class="amrot-list"></div>
  <div id="amrot-footer" class="amrot-footer" hidden><button type="button" class="amrot-snooze" id="amrot-snooze">Snooze 2 min</button></div>
</aside>
<script>
(function(){
  'use strict';
  const panel=document.getElementById('amrot-panel'),trigger=document.getElementById('amrot-trigger');
  if(!panel||!trigger)return;
  const list=document.getElementById('amrot-list'),info=document.getElementById('amrot-info'),count=trigger.querySelector('[data-amrot-count]'),footer=document.getElementById('amrot-footer');
  const storageKey='AM_ROT_REMINDER_V1:'+panel.dataset.user;
  let mem={},items=[],received=performance.now(),scheduled=null,busy=false,stopped=false,manualOpen=false,failed=false;
  function memory(){
    try{const x=JSON.parse(localStorage.getItem(storageKey)||'{}');if(x&&typeof x==='object'&&!Array.isArray(x))mem=x;}catch(e){}
    const cutoff=Date.now()-86400000*2;for(const k of Object.keys(mem)){if(!mem[k]||!(mem[k].seenAt>=cutoff))delete mem[k];}
    return mem;
  }
  function save(m){mem=m;try{localStorage.setItem(storageKey,JSON.stringify(m));}catch(e){}}
  function openPanel(manual){manualOpen=manual;panel.hidden=false;trigger.setAttribute('aria-expanded','true');}
  function closePanel(){manualOpen=false;panel.hidden=true;trigger.setAttribute('aria-expanded','false');}
  trigger.addEventListener('click',()=>{if(panel.hidden)openPanel(true);else closePanel();});
  document.getElementById('amrot-close').addEventListener('click',closePanel);
  document.getElementById('amrot-snooze').addEventListener('click',()=>{
    const state=memory(),now=Date.now();
    for(const item of items)state[item.key]={seenAt:now,snoozeUntil:now+120000};
    save(state);closePanel();
  });
  function el(tag,cls,value){const n=document.createElement(tag);if(cls)n.className=cls;if(value!==undefined)n.textContent=value;return n;}
  function secondsLeft(item){return Number(item.remaining_seconds)-Math.floor((performance.now()-received)/1000);}
  function duration(sec){sec=Math.abs(Math.trunc(sec));const h=Math.floor(sec/3600),m=Math.floor(sec%3600/60),s=sec%60;return (h?h+':':'')+String(m).padStart(2,'0')+':'+String(s).padStart(2,'0');}
  function timers(){
    let overdue=false;
    list.querySelectorAll('[data-amrot-timer]').forEach((node,i)=>{
      const item=items[i];if(!item)return;const sec=secondsLeft(item);if(sec<0)overdue=true;
      node.textContent=sec<0?'Overdue '+duration(sec):sec===0?'Time up':'Remaining '+duration(sec);
      node.closest('.amrot-item').classList.toggle('overdue',sec<0);
    });
    trigger.classList.toggle('has-overdue',overdue);trigger.classList.toggle('has-alerts',items.length>0&&!overdue);
  }
  function render(){
    count.textContent=failed?'!':String(items.length);
    // Re-render only at server poll; sub-second countdown uses server-sampled baseline, not local wall clock.
    list.replaceChildren();
    const message=failed?'Unable to refresh ROT reminders. Retrying…':items.length?items.length+' running ROT'+(items.length===1?'':'s')+' due within 5 minutes or overdue.':'No running ROT is due within 5 minutes.';if(info.textContent!==message)info.textContent=message;
    footer.hidden=!items.length||failed;
    for(const item of items){
      const box=el('div','amrot-item'),line=el('div','amrot-line'),staff=el('span','',item.staff_name||item.staff_code||'Assigned staff');
      const timer=el('span','amrot-timer','');timer.dataset.amrotTimer='';
      line.append(staff,timer);box.append(line);
      box.append(el('div','amrot-description',[item.rot_code,item.rot_description].filter(Boolean).join(' · ')));
      let detail=[item.job_no,item.vehicle_no].filter(Boolean).join(' · ');
      if(item.due_at&&Number(item.remaining_seconds)>0)detail+=' · Target '+item.due_at.slice(0,5)+' IST';
      box.append(el('div','amrot-ref',detail));
      try{const url=new URL(item.job_url,location.href);if(url.origin===location.origin){const a=el('a','amrot-link','Open Job Card');a.href=url.href;box.append(a);}}catch(e){}
      list.append(box);
    }
    timers();
    if(!items.length&&!manualOpen&&!failed)closePanel();
  }
  function announce(){
    if(document.hidden||failed)return;
    const state=memory(),now=Date.now();let show=false;
    for(const item of items){
      const rec=state[item.key];
      if(!rec||(rec.snoozeUntil>0&&rec.snoozeUntil<=now)){
        state[item.key]={seenAt:now,snoozeUntil:0};show=true;
      }
    }
    if(show){save(state);openPanel(false);}
  }
  function schedule(ms){clearTimeout(scheduled);if(!stopped)scheduled=setTimeout(poll,ms);}
  async function poll(){
    if(busy||stopped)return;
    busy=true;let wait=15000;
    const abort=new AbortController();const timeout=setTimeout(()=>abort.abort(),10000);
    try{
      const response=await fetch(panel.dataset.url,{headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},credentials:'same-origin',cache:'no-store',signal:abort.signal});
      if(response.status===401||response.status===403||response.redirected){stopped=true;trigger.hidden=true;closePanel();return;}
      if(!response.ok||!(response.headers.get('content-type')||'').includes('application/json'))throw Error('Reminder refresh failed');
      const body=await response.json();
      if(!Array.isArray(body.items))throw Error('Invalid reminder response');
      items=body.items.filter(x=>typeof x.key==='string'&&Number.isFinite(Number(x.remaining_seconds)));
      received=performance.now();failed=false;render();announce();
      if(typeof body.next_due_seconds==='number'&&body.next_due_seconds>0)wait=Math.min(wait,Math.max(1000,body.next_due_seconds*1000));
    }catch(e){items=[];failed=true;render();}
    finally{clearTimeout(timeout);busy=false;schedule(wait);}
  }
  setInterval(()=>{if(!failed&&items.length)timers();},1000);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden){clearTimeout(scheduled);poll();}});
  window.addEventListener('focus',()=>{clearTimeout(scheduled);poll();});
  poll();
})();
</script>

(function(){
'use strict';
if(window.__amColumnWidthsV1)return;
window.__amColumnWidthsV1=true;
const root=document.querySelector('main.page-shell');
const ctx=document.getElementById('am-column-width-context');
if(!root||!ctx)return;
const route=ctx.dataset.route||location.pathname.replace(/\/\d+(?=\/|$)/g,'/:id');
const CATALOG=__AM_MODULE_CATALOG__;
const moduleFor=r=>{
 const rules=[
 ['Purchase',/^erp\.(purchases|purchase-returns|job\.purchase|procurement|fix48\.osl)/],
 ['Sales',/^erp\.(sales-register|counter-sales|invoices|invoice-credit-note)/],
 ['Estimate',/^erp\.estimates/],
 ['Job Cards',/^erp\.(job-cards|fix48\.job|rot)/],
 ['Payments',/^erp\.(payments|fix49\.payment|vendor-payments)/],
 ['Receipts',/^erp\.money-receipts/],
 ['Expenses',/^erp\.expenses|^erp\.expense-categories/],
 ['OSL Master',/^erp\.osl-masters/],
 ['Parts Master',/^erp\.(parts|masters\.parts)/],
 ['ROT / Labour Master',/^erp\.(labour|masters\.labour)/],
 ['Vehicle Master',/^erp\.(vehicles|masters\.vehicles)/],
 ['Customer',/^erp\.customers/],
 ['Vendors',/^erp\.vendors/],
 ['Item Transaction Ledger',/^erp\.masters\.item-ledger/]
 ];
 return rules.find(x=>x[1].test(r))?.[0]||'Other ERP Reports';
};
const module=moduleFor(route);
const key='am-erp-column-widths-v2:'+ctx.dataset.user;
const oldKey='am-erp-column-widths-v1:'+ctx.dataset.user;
const MIN=48,MAX=1000;
const signature=labels=>labels.map(x=>String(x).replace(/\s+/g,' ').trim().toLowerCase()).join('|');
const profileId=(m,labels)=>m+'|'+signature(labels);
let profiles={};
let storageOk=true;
try{
 const v=JSON.parse(localStorage.getItem(key)||'{}');
 if(v&&typeof v==='object'&&!Array.isArray(v))profiles=v;
 // Import only widths and header identities, never a transaction-specific page title.
 const old=JSON.parse(localStorage.getItem(oldKey)||'{}');
 for(const p of Object.values(old)){
  if(!p||!Array.isArray(p.headers)||!Array.isArray(p.widths)||p.headers.length!==p.widths.length)continue;
  const m=moduleFor(p.route||'');const id=profileId(m,p.headers);
  if(!Object.prototype.hasOwnProperty.call(profiles,id))profiles[id]={module:m,headers:p.headers,widths:p.widths,defaults:p.defaults,label:p.headers.slice(0,3).join(' / ')};
 }
 localStorage.setItem(key,JSON.stringify(profiles));
}catch(e){storageOk=false;}
const registry=new Map();
const seen=new WeakSet();
const clamp=n=>Math.min(MAX,Math.max(MIN,Math.round(Number(n)||MIN)));
const clean=s=>String(s||'').replace(/\s+/g,' ').trim().slice(0,100);
function persist(){
 try{localStorage.setItem(key,JSON.stringify(profiles));storageOk=true;return true;}
 catch(e){storageOk=false;return false;}
}
function el(tag,text,cls){
 const n=document.createElement(tag);if(text!==undefined)n.textContent=text;if(cls)n.className=cls;return n;
}
function note(text){if(status)status.textContent=text;}
function getProfile(id){return Object.prototype.hasOwnProperty.call(profiles,id)?profiles[id]:null;}
function save(id,p){profiles[id]=p;return persist();}
function labelFor(table,headers){
 return headers.slice(0,3).join(' / ');
}
function plainHeader(table){
 if(!table.tHead||table.tHead.rows.length!==1)return null;
 const cells=[...table.tHead.rows[0].cells];
 if(cells.length<2||cells.some(c=>c.tagName!=='TH'||c.colSpan!==1||c.rowSpan!==1))return null;
 if(table.querySelector('colgroup')||table.closest('table table')||table.closest('[data-no-column-resize]'))return null;
 // Include read-only reports and empty registers, not just editable forms.
 // Ignore malformed/complex data rows, but permit full-width empty-state rows.
 for(const b of table.tBodies)for(const row of b.rows){
  if(row.cells.length===1&&row.cells[0].colSpan===cells.length)continue;
  if([...row.cells].some(c=>c.rowSpan!==1)||[...row.cells].reduce((n,c)=>n+c.colSpan,0)!==cells.length)return null;
 }
 return cells;
}
function measure(t){return t.headers.map(h=>clamp(h.getBoundingClientRect().width||100));}
function restore(t){
 t.group?.remove();t.group=null;
 t.table.classList.remove('am-width-managed');
 for(const [k,v,p] of t.styles){if(v)t.table.style.setProperty(k,v,p);else t.table.style.removeProperty(k);}
 t.headers.forEach((h,i)=>{const [v,p]=t.headerStyles[i];if(v)h.style.setProperty('width',v,p);else h.style.removeProperty('width');});
 if(t.scroll)t.scroll.classList.remove('am-width-scroll');
}
function apply(t,widths){
 if(!Array.isArray(widths)||widths.length!==t.headers.length)return;
 const values=widths.map(clamp);
 if(!t.group){t.group=el('colgroup');t.group.className='am-width-cols';for(const h of t.headers)t.group.append(el('col'));t.table.insertBefore(t.group,t.table.tHead);}
 t.table.classList.add('am-width-managed');
 const total=values.reduce((a,b)=>a+b,0);
 for(const k of ['width','min-width','max-width'])t.table.style.setProperty(k,total+'px','important');
 t.table.style.setProperty('table-layout','fixed','important');
 values.forEach((w,i)=>{t.group.children[i].style.width=w+'px';t.headers[i].style.setProperty('width',w+'px','important');});
 if(t.scroll)t.scroll.classList.add('am-width-scroll');
 t.current=values;
}
function record(t,widths){
 const old=getProfile(t.id);
 const ok=save(t.id,{module,label:t.label,headers:t.labels,defaults:old?.defaults||t.defaults,widths:widths.map(clamp)});
 note(ok?'Column widths saved on this browser.':'Widths applied for this page; browser storage unavailable.');
}
function register(table){
 if(seen.has(table)||table.getBoundingClientRect().width<1)return;
 const headers=plainHeader(table);if(!headers)return;
 const labels=headers.map((h,i)=>clean(h.textContent)||'Column '+(i+1));
 const base=profileId(module,labels);
 // Tables with identical headings within a module share a layout profile.
 for(const [node] of registry)if(!node.isConnected)registry.delete(node);
 const t={id:base,table,headers,labels,label:labelFor(table,labels),defaults:[],current:null,group:null,
  styles:['width','min-width','max-width','table-layout'].map(k=>[k,table.style.getPropertyValue(k),table.style.getPropertyPriority(k)]),
  headerStyles:headers.map(h=>[h.style.getPropertyValue('width'),h.style.getPropertyPriority('width')]),
  scroll:table.parentElement?.matches('.am233-scroll,.table-scroll,.table-responsive,.table-wrap,.scroll-table')||(table.parentElement?.matches('div,section')&&table.parentElement.children.length===1)?table.parentElement:null};
 t.defaults=measure(t);
 // Give OSL Service Name a useful starting size without affecting existing saved choices.
 if(route==='erp.osl-masters.index'&&labels.includes('Service Name'))t.defaults[labels.indexOf('Service Name')]=Math.max(280,t.defaults[labels.indexOf('Service Name')]);
 seen.add(table);registry.set(table,t);
 const old=getProfile(base);
 if(old&&Array.isArray(old.widths)&&old.widths.length===headers.length){apply(t,old.widths);}
 else{
  if(route==='erp.osl-masters.index'&&labels.includes('Service Name'))apply(t,t.defaults);
  save(base,{module,label:t.label,headers:labels,defaults:t.defaults,widths:null});
 }
 for(let i=0;i<headers.length;i++){
  const handle=el('span',undefined,'am-width-handle');
  handle.tabIndex=0;handle.setAttribute('role','separator');handle.setAttribute('aria-orientation','vertical');
  handle.setAttribute('aria-label','Resize '+labels[i]);handle.title='Drag to resize; Left/Right arrows adjust 10 px';
  handle.addEventListener('pointerdown',e=>{
   if(e.button!==0)return;
   e.preventDefault();e.stopPropagation();
   const start=e.clientX,initial=(t.current||measure(t)).slice();
   handle.setPointerCapture(e.pointerId);
   const move=ev=>{const w=initial.slice();w[i]=clamp(initial[i]+ev.clientX-start);apply(t,w);};
   const end=ev=>{
    handle.removeEventListener('pointermove',move);handle.removeEventListener('pointerup',end);handle.removeEventListener('pointercancel',end);
    if(ev.type==='pointercancel'){apply(t,initial);return;}
    record(t,t.current||initial);
   };
   handle.addEventListener('pointermove',move);handle.addEventListener('pointerup',end);handle.addEventListener('pointercancel',end);
  });
  handle.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();});
  handle.addEventListener('keydown',e=>{
   if(!['ArrowLeft','ArrowRight'].includes(e.key))return;
   e.preventDefault();e.stopPropagation();
   const w=(t.current||measure(t)).slice();w[i]=clamp(w[i]+(e.key==='ArrowRight'?10:-10));apply(t,w);record(t,w);
  });
  if(getComputedStyle(headers[i]).position==='static')headers[i].classList.add('am-width-header-static');
  headers[i].append(handle);
 }
}
const config=document.getElementById('am-column-settings');
let status=null,bar=null;
if(config){
 status=el('p',storageOk?'Settings are saved for this login in this browser.':'Browser storage unavailable.','am-width-status');
 const modules=el('select');modules.setAttribute('aria-label','Select ERP module');
 const reports=el('select');reports.setAttribute('aria-label','Select report or entry table');
 const editor=el('div',undefined,'am-width-editor');
 const all=new Map();
 const defaultWidth=h=>/description|name|customer|vendor|service|part search|part \/|work description/i.test(h)?220:/date|status|reference|invoice|job card|voucher/i.test(h)?140:100;
 for(const entry of CATALOG){
  const id=profileId(entry.module,entry.headers);
  if(!all.has(id))all.set(id,{...entry,id,defaults:entry.headers.map(defaultWidth)});
 }
 for(const [id,p] of Object.entries(profiles)){
  if(!Array.isArray(p.headers)||p.headers.length<2)continue;
  if(!all.has(id))all.set(id,{id,module:p.module||'Other ERP Reports',label:p.headers.slice(0,3).join(' / '),headers:p.headers,defaults:Array.isArray(p.defaults)?p.defaults:p.headers.map(defaultWidth)});
 }
 const moduleOrder=['Purchase','Sales','Estimate','Job Cards','Payments','Receipts','Expenses','OSL Master','Parts Master','ROT / Labour Master','Vehicle Master','Customer','Vendors','Item Transaction Ledger','Other ERP Reports'];
 for(const m of moduleOrder){
  if(![...all.values()].some(e=>e.module===m))continue;
  const opt=el('option',m);opt.value=m;modules.append(opt);
 }
 const render=()=>{
  const id=reports.value,entry=all.get(id);editor.replaceChildren();if(!entry)return;
  const p=getProfile(id);
  const inputs=[];
  entry.headers.forEach((label,i)=>{
   const l=el('label',label);const input=el('input');input.type='number';input.min=String(MIN);input.max=String(MAX);input.step='1';input.required=true;
   input.value=String(clamp((p?.widths||p?.defaults||entry.defaults)[i]));l.append(input);editor.append(l);inputs.push(input);
  });
  const saveBtn=el('button','Save widths','btn primary');saveBtn.type='button';
  saveBtn.addEventListener('click',()=>{
   if(inputs.some(i=>!i.reportValidity()))return;
   note(save(id,{module:entry.module,label:entry.label,headers:entry.headers,defaults:p?.defaults||entry.defaults,widths:inputs.map(i=>clamp(i.value))})?'Saved for '+entry.module+' — '+entry.label+'.':'Unable to save to browser storage.');
  });
  const reset=el('button','Reset widths','btn');reset.type='button';
  reset.addEventListener('click',()=>{save(id,{module:entry.module,label:entry.label,headers:entry.headers,defaults:entry.defaults,widths:null});render();note('Default widths restored for this table.');});
  editor.append(saveBtn,reset);
 };
 const refreshReports=()=>{
  reports.replaceChildren();
  for(const e of [...all.values()].filter(e=>e.module===modules.value).sort((a,b)=>a.label.localeCompare(b.label))){
   const opt=el('option',e.label);opt.value=e.id;reports.append(opt);
  }
  render();
 };
 const controls=el('div',undefined,'am-width-editor');
 const a=el('label','ERP Module');a.append(modules);
 const b=el('label','Report / Entry Table');b.append(reports);
 controls.append(a,b);
 config.append(status,controls,editor);modules.addEventListener('change',refreshReports);reports.addEventListener('change',render);refreshReports();return;
}
function scan(){
 root.querySelectorAll('table').forEach(register);
 if(!registry.size||bar)return;
 bar=el('div',undefined,'am-width-bar');
 const toggle=el('button','Adjust columns','btn small');toggle.type='button';toggle.setAttribute('aria-pressed','false');
 const reset=el('button','Reset this form','btn small');reset.type='button';reset.hidden=true;
 status=el('span','', 'am-width-status');
 toggle.addEventListener('click',()=>{
  const enabled=root.classList.toggle('am-width-editing');
  toggle.setAttribute('aria-pressed',String(enabled));toggle.textContent=enabled?'Done adjusting':'Adjust columns';reset.hidden=!enabled;
  note(enabled?'Drag the right edge of a column heading. Widths save automatically.':'');
 });
 reset.addEventListener('click',()=>{
  for(const t of registry.values()){
   if(!t.table.isConnected)continue;
   const p=getProfile(t.id);if(p){p.widths=null;save(t.id,p);}
   restore(t);t.current=null;
   if(route==='erp.osl-masters.index'&&t.labels.includes('Service Name'))apply(t,t.defaults);
  }
  note('Default widths restored.');
 });
 bar.append(toggle,reset,status);
 root.insertBefore(bar,root.firstChild);
}
scan();
window.addEventListener('beforeprint',()=>{for(const t of registry.values())if(t.current)restore(t);});
window.addEventListener('afterprint',()=>{for(const t of registry.values())if(t.current&&t.table.isConnected)apply(t,t.current);});
let timer=null;
const observer=new MutationObserver(()=>{clearTimeout(timer);timer=setTimeout(scan,160);});
observer.observe(root,{childList:true,subtree:true});
})();

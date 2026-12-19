'use strict';
// Test real inline client in a deterministic DOM/timer harness; does not access live ERP.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict'),path=require('node:path');
const blade=fs.readFileSync(path.join(__dirname,'admin-rot-reminders.blade.php'),'utf8');
const js=blade.match(/<script>\s*([\s\S]*?)<\/script>/)[1];
class Node {
 constructor(tag='div'){this.tagName=tag;this.children=[];this.dataset={};this.hidden=false;this.textContent='';this.className='';this.attributes={};this.handlers={};this.parent=null;
 this.classList={toggle:(name,on)=>{const s=new Set(this.className.split(/\s+/).filter(Boolean));if(on)s.add(name);else s.delete(name);this.className=[...s].join(' ');}};}
 append(...nodes){for(const n of nodes){n.parent=this;this.children.push(n);}}
 replaceChildren(){this.children=[];}
 setAttribute(k,v){this.attributes[k]=v;}
 addEventListener(t,fn){this.handlers[t]=fn;}
 click(){this.handlers.click?.();}
 querySelectorAll(q){const key=q==='[data-amrot-timer]'?'amrotTimer':q==='[data-amrot-count]'?'amrotCount':null;const out=[];
 const visit=n=>{if(key&&Object.hasOwn(n.dataset,key))out.push(n);for(const c of n.children)visit(c);};for(const c of this.children)visit(c);return out;}
 querySelector(q){return this.querySelectorAll(q)[0]||null;}
 closest(q){for(let n=this;n;n=n.parent)if(q.startsWith('.')&&n.className.split(/\s+/).includes(q.slice(1)))return n;return null;}
}
const names=['amrot-panel','amrot-trigger','amrot-list','amrot-info','amrot-footer','amrot-close','amrot-snooze'];
const nodes=Object.fromEntries(names.map(id=>[id,new Node()]));const panel=nodes['amrot-panel'],trigger=nodes['amrot-trigger'],list=nodes['amrot-list'];
panel.hidden=true;panel.dataset={url:'https://erp.test/erp/rot-reminders/poll',user:'1'};
const badge=new Node('span');badge.dataset.amrotCount='';trigger.append(badge);
const doc={hidden:false,handlers:{},getElementById:id=>nodes[id],createElement:t=>new Node(t),addEventListener(t,fn){this.handlers[t]=fn;}};
const win={handlers:{},addEventListener(t,fn){this.handlers[t]=fn;}};
let logicalNow=100000,stamp=1760000000000,seq=0,pending=new Map(),intervals=new Map(),storage={};
class FakeDate extends Date{static now(){return stamp+logicalNow;}}
const mk=(key,remaining=300)=>({key,remaining_seconds:remaining,staff_name:'Technician',rot_code:'ROT-001',rot_description:'Test service',job_no:'JC-TEST',vehicle_no:'AS00TEST',due_at:'11:00:00',job_url:'https://erp.test/erp/job-cards/1'});
let body={items:[],next_due_seconds:1};
const ctx={document:doc,window:win,location:{href:'https://erp.test/erp',origin:'https://erp.test'},URL,AbortController,Date:FakeDate,
 performance:{now:()=>logicalNow},localStorage:{getItem:k=>storage[k]??null,setItem:(k,v)=>{storage[k]=v;}},
 setTimeout:(fn,ms)=>{const id=++seq;pending.set(id,{fn,ms});return id;},clearTimeout:id=>pending.delete(id),
 setInterval:(fn,ms)=>{const id=++seq;intervals.set(id,{fn,ms});return id;},
 fetch:async()=>({status:200,redirected:false,ok:true,headers:{get:()=> 'application/json'},json:async()=>body})};
const wait=()=>new Promise(resolve=>setImmediate(resolve));
async function nextPoll(newBody){body=newBody;assert.equal(pending.size,1,'Exactly one scheduled refresh');const [id,t]=[...pending.entries()][0];pending.delete(id);logicalNow+=t.ms;t.fn();await wait();}
(async()=>{
 vm.runInNewContext(js,ctx);await wait();
 assert.equal(panel.hidden,true);assert.equal(badge.textContent,'0');
 assert.equal([...pending.values()][0].ms,1000,'Check exact upcoming boundary instead of waiting full poll');
 await nextPoll({items:[mk('A')],next_due_seconds:null});
 assert.equal(panel.hidden,false,'Auto-open at five minutes');assert.equal(badge.textContent,'1');
 assert.equal(list.querySelectorAll('[data-amrot-timer]')[0].textContent,'Remaining 05:00');
 logicalNow+=10000;for(const t of intervals.values())t.fn();
 assert.equal(list.querySelectorAll('[data-amrot-timer]')[0].textContent,'Remaining 04:50');
 nodes['amrot-close'].click();assert.equal(panel.hidden,true);
 await nextPoll({items:[mk('A',285)],next_due_seconds:null});
 assert.equal(panel.hidden,true,'Same alert should not automatically reopen after minimize');
 trigger.click();assert.equal(panel.hidden,false);
 nodes['amrot-snooze'].click();assert.equal(panel.hidden,true);
 await nextPoll({items:[mk('A',270)],next_due_seconds:null});
 assert.equal(panel.hidden,true,'Snoozed alert should stay hidden');
 logicalNow+=120000;
 await nextPoll({items:[mk('A',150)],next_due_seconds:null});
 assert.equal(panel.hidden,false,'Snoozed alert should reopen if still running');
 await nextPoll({items:[],next_due_seconds:null});assert.equal(panel.hidden,true);assert.equal(badge.textContent,'0','Paused/completed removed');
 doc.hidden=true;
 await nextPoll({items:[mk('B',-60)],next_due_seconds:null});assert.equal(panel.hidden,true,'Background tab should not mark or display an alert');
 doc.hidden=false;doc.handlers.visibilitychange();await wait();
 assert.equal(panel.hidden,false,'Alert should surface on returning to tab');assert.equal(list.querySelectorAll('[data-amrot-timer]')[0].textContent,'Overdue 01:00');
 console.log('ROT_REMINDER_CLIENT_POPUP_COUNTDOWN_MINIMIZE_SNOOZE_PAUSE_VISIBILITY_PASS');
})().catch(e=>{console.error(e);process.exitCode=1;});

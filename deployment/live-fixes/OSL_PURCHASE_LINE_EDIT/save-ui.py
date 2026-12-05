#!/usr/bin/env python3
"""Staging-only browser save feedback and retry preservation; no finance rule changes."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/purchases/osl-batch-edit.blade.php'
old=p.read_text();marker='AM_OSL_SAVE_RETRY_V2'
assert 'AM_OSL_LINE_LEVEL_EDIT_V1' in old
if marker in old:
 print('OSL_SAVE_RETRY_ALREADY_INSTALLED');sys.exit(0)
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]
 return s.replace(a,b,1)
s=once(old,'<div class="am241-save">\n            <a class="am241-btn" href="{{ route(\'erp.purchases.show\',$anchor->id) }}">Cancel</a>', '''{{-- AM_OSL_SAVE_RETRY_V2 --}}
          <div id="am-osl-save-status" role="status" aria-live="polite" style="margin:10px 0;font-size:12px;font-weight:700;color:#a92727" tabindex="-1"></div>
          <div class="am241-save">
            <a class="am241-btn" href="{{ route('erp.purchases.show',$anchor->id) }}">Cancel</a>''')
s=once(s," let next=1000;"," let next=1000;\n const retryLines={{ \\Illuminate\\Support\\Js::from($errors->any()?old('lines',[]):[]) }};\n const saveStatus=document.getElementById('am-osl-save-status');\n let submitting=false;")
a=""" form.addEventListener('submit',e=>{
  if(!body.querySelectorAll('tr.am241-line').length){e.preventDefault();alert('At least one OSL line is required.');return;}
  if(!form.querySelector('[name="reason"]').value.trim()){e.preventDefault();alert('Correction Reason mandatory.');}
 });"""
b=r""" function message(text,field){
  if(saveStatus)saveStatus.textContent=text;
  if(field){field.scrollIntoView({block:'center'});field.focus();}
 }
 function setBilling(row){
  const choice=row.querySelector('.am241-billing-choice');
  if(!choice)return;
  const opt=choice.selectedOptions[0];
  row.querySelector('.am241-job-id').value=choice.value?(opt?.dataset.job||''):'';
  const item=labour.find(x=>String(x.id)===String(choice.value));
  row.querySelector('.am241-customer-rate').value=item?Number(item.rate||0).toFixed(2):'JC';
  row.querySelector('.am241-customer-gst').value=item?Number(item.gst||0).toFixed(2):'JC';
 }
 // Laravel returns validation errors with old input. Restore unsaved additions
 // and edited values; always retain server-protected rows and current IDs.
 for(const draft of Object.values(retryLines||{})){
  if(!draft||typeof draft!=='object')continue;
  let row=null;
  if(draft.purchase_id){
   row=[...body.querySelectorAll('tr.am241-line[data-existing="1"]')].find(r=>String(r.querySelector('[name$="[purchase_id]"]')?.value)===String(draft.purchase_id));
   if(!row||row.dataset.protected==='1')continue;
  }else{
   if(body.querySelectorAll('tr.am241-line').length>=50||add?.disabled)continue;
   const el=document.createElement('tbody');
   el.innerHTML=document.getElementById('am241-new-line').innerHTML.replaceAll('__INDEX__',String(next++));
   row=el.firstElementChild;body.appendChild(row);
  }
  const keys=['osl_master_id','description','qty','unit_cost','discount_percent','gst_mode','gst_percent'];
  if(row.dataset.existing==='0')keys.push('labour_line_id');
  for(const key of keys){
   const field=row.querySelector('[name$="['+key+']"]');
   if(field && Object.prototype.hasOwnProperty.call(draft,key))field.value=draft[key]??'';
  }
  setBilling(row);
 }
 if(Object.keys(retryLines||{}).length && saveStatus){
  saveStatus.textContent='Save was rejected. Unsaved additions and eligible edits are restored; review the error above. Recheck any removed items before retrying.';
 }
 form.addEventListener('invalid',e=>{
  const field=e.target;
  const row=field.closest('tr.am241-line');
  const label=row?('OSL line '+row.querySelector('.am241-number')?.textContent):'Purchase details';
  if(saveStatus)saveStatus.textContent=label+': '+(field.name||'Field')+' — '+field.validationMessage;
 },true);
 form.addEventListener('submit',e=>{
  if(submitting){e.preventDefault();return;}
  const rows=[...body.querySelectorAll('tr.am241-line')];
  if(!rows.length){e.preventDefault();message('At least one OSL line is required.');return;}
  const seen=new Set();
  for(const row of rows){
   if(row.dataset.existing!=='0')continue;
   const choice=row.querySelector('.am241-billing-choice');
   setBilling(row);
   if(!choice?.value||!row.querySelector('.am241-job-id').value||seen.has(choice.value)){
    e.preventDefault();message('Select a valid, unique Job Card OSL work line.',choice);return;
   }
   seen.add(choice.value);
  }
  const reason=form.querySelector('[name="reason"]');
  if(!reason||reason.value.trim().length<6){
   e.preventDefault();message('Correction Reason must contain at least 6 characters.',reason);return;
  }
  if(saveStatus)saveStatus.textContent='Saving OSL Purchase...';
  submitting=true;
 });
 window.addEventListener('pageshow',()=>{submitting=false;});"""
s=once(s,a,b)
with tempfile.TemporaryDirectory() as d:
 t=Path(d);blade=t/'edit.blade.php';compiled=t/'compiled.php';blade.write_text(s)
 script=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
 subprocess.run(['php','-r',script,str(blade),str(compiled)],cwd=root,check=True)
 subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('OSL_SAVE_RETRY_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists()
backup.mkdir(parents=True)
shutil.copy2(p,backup/p.name)
def write(data):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'w') as f:f.write(data)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 write(s)
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 assert p.read_text()==s
except BaseException:
 write(old)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 raise
print('OSL_SAVE_RETRY_INSTALLED_NO_DATA_WRITES')

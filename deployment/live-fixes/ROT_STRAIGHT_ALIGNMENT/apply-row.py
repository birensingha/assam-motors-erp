#!/usr/bin/env python3
"""Presentation-only alignment for existing ROT work cards."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/job-cards/show.blade.php'
old=p.read_bytes();s=old.decode('utf8','surrogateescape')
marker='AM_ROT_SINGLE_ACTION_ROW_V2'
verify=Path(__file__).with_name('verify-row.php')
if marker in s:
 if mode=='apply':subprocess.run(['php',str(verify)],cwd=root,check=True)
 print('ROT_SINGLE_ROW_ALREADY_INSTALLED');sys.exit(0)
for anchor in ['AM_ROT_STRAIGHT_ALIGNMENT_V1','am95-completed-actions','job-cards.rot-time-editor']:
 assert anchor in s,'Missing '+anchor
matches=[p for p in (root/'resources/views/job-cards').rglob('completed-rot-void.blade.php') if 'am122-rot-inline-tools' in p.read_text(errors='replace')]
assert len(matches)==1,'Missing or ambiguous dynamic toolbar'
print('ROT_SINGLE_ROW_TOOLBAR_SOURCE',matches[0].relative_to(root))
css=r'''
{{-- AM_ROT_SINGLE_ACTION_ROW_V2: keep existing controls, events and forms. --}}
<style id="AM_ROT_SINGLE_ACTION_ROW_V2">
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions{
 display:flex!important;flex-flow:row nowrap!important;align-items:flex-start!important;
 gap:5px!important;width:100%!important;max-width:100%!important;
 min-width:0!important;overflow-x:auto!important;overflow-y:hidden!important;
 padding:2px 0 5px!important;margin:0!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions .am122-rot-inline-tools{
 display:contents!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions>:is(a,button,form,details),
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions .am122-rot-inline-tools>:is(a,button,form,details){
 flex:0 0 auto!important;align-self:flex-start!important;order:0!important;
 width:max-content!important;max-width:none!important;min-width:0!important;
 margin:0!important;padding:0!important;position:relative!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions :is(.am-v647-time-editor,.am121-void-panel):not([open]){
 background:transparent!important;border:0!important;padding:0!important;margin:0!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions>:is(a,button),
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions>details>summary,
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions>form>button,
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions .am122-rot-inline-tools>:is(a,button),
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions .am122-rot-inline-tools>details>summary{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 box-sizing:border-box!important;height:30px!important;min-height:30px!important;max-height:30px!important;
 padding:0 8px!important;margin:0!important;font-size:11px!important;
 line-height:1.2!important;white-space:nowrap!important;border-radius:5px!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions:has(details[open]){
 overflow:visible!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions.am95-completed-actions .am-v647-time-editor[open]>div{
 position:absolute!important;top:100%!important;left:0!important;
 width:min(600px,75vw)!important;max-width:min(600px,75vw)!important;
 z-index:151!important;background:white!important
}
</style>
<script id="am-rot-single-row-v2">
(function(){
 function align(){
  document.querySelectorAll('.jc-labour-block .am83-workspace .rot-card').forEach(card=>{
   const row=card.querySelector('.rot-actions.am95-completed-actions');
   const bar=card.querySelector('.am122-rot-inline-tools');
   if(!row||!bar||bar===row||bar.contains(row))return;
   if(!row.contains(bar))row.appendChild(bar);
  });
 }
 function boot(){
  align();
  const root=document.querySelector('.jc-labour-block');
  if(root)new MutationObserver(align).observe(root,{childList:true,subtree:true});
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot,{once:true});else boot();
 window.addEventListener('load',align,{once:true});
})();
</script>
'''
s+='\n'+css
assert s.encode('utf8','surrogateescape').startswith(old),'Original source changed'
with tempfile.TemporaryDirectory() as d:
 t=Path(d)/'candidate.blade.php';t.write_bytes(s.encode('utf8','surrogateescape'));compiled=Path(d)/'compiled.php'
 code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
 subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True)
 subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('ROT_ALIGNMENT_PREFLIGHT_PASS_CSS_ONLY')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent));shutil.copy2(p,backup/p.name)
def write(b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 assert p.read_bytes()==old,'Concurrent source edit'
 write(s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(verify)],cwd=root,check=True)
except BaseException:
 write(old);subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('ROT_ALIGNMENT_ROLLED_BACK');raise
print('ROT_ALIGNMENT_INSTALLED_VERIFIED_NO_FINANCIAL_OR_TIMING_WRITES')

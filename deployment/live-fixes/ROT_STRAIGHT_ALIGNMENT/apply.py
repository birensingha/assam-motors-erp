#!/usr/bin/env python3
"""Presentation-only alignment for existing ROT work cards."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/job-cards/show.blade.php'
old=p.read_bytes();s=old.decode('utf8','surrogateescape')
marker='AM_ROT_STRAIGHT_ALIGNMENT_V1'
verify=Path(__file__).with_name('verify.php')
if marker in s:
 if mode=='apply':subprocess.run(['php',str(verify)],cwd=root,check=True)
 print('ROT_ALIGNMENT_ALREADY_INSTALLED');sys.exit(0)
for anchor in ['FIX94_COMPACT_MECHANIC_ROT_CARD','FIX95_ROT_ONE_ROW_NO_BILLING_BOX','class="rot-main"','class="rot-meta"','class="rot-status-block"','am95-completed-actions','am94-clock-foot','job-cards.rot-time-editor']:
 assert anchor in s,'Missing '+anchor
css=r'''
{{-- AM_ROT_STRAIGHT_ALIGNMENT_V1: CSS only; preserve all existing ROT nodes and forms. --}}
<style id="AM_ROT_STRAIGHT_ALIGNMENT_V1">
.jc-labour-block .am83-workspace .rot-card{
  box-sizing:border-box!important;width:100%!important;min-width:0!important;
  padding:8px 10px!important;margin:6px 0 8px!important
}
.jc-labour-block .am83-workspace .rot-card .rot-main,
.jc-labour-block .am83-workspace .rot-card .rot-meta,
.jc-labour-block .am83-workspace .rot-card .am-rot-live,
.jc-labour-block .am83-workspace .rot-card .rot-actions{
  box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0!important;
  margin-left:0!important;margin-right:0!important
}
.jc-labour-block .am83-workspace .rot-card .rot-main{
  display:grid!important;grid-template-columns:minmax(0,1fr) auto!important;
  align-items:center!important;gap:10px!important;padding:0 0 6px!important
}
.jc-labour-block .am83-workspace .rot-card .rot-main .rot-status-block{
  align-self:center!important;justify-self:end!important;text-align:right!important;margin:0!important
}
.jc-labour-block .am83-workspace .rot-card .rot-meta{
  display:grid!important;grid-template-columns:minmax(0,1.2fr) repeat(2,minmax(0,1fr)) minmax(0,1.1fr)!important;
  align-items:center!important;gap:4px 12px!important;padding:6px 0!important;
  font-size:11px!important;line-height:1.4!important
}
.jc-labour-block .am83-workspace .rot-card .rot-meta>span{
  min-width:0!important;overflow-wrap:anywhere!important;margin:0!important;
  font-variant-numeric:tabular-nums!important
}
.jc-labour-block .am83-workspace .rot-card .rot-meta>span b{white-space:nowrap!important}
.jc-labour-block .am83-workspace .rot-card .am-rot-live{
  padding:6px 8px!important;margin:0 0 6px!important;gap:0!important
}
.jc-labour-block .am83-workspace .rot-card .am-rot-live-head{
  display:grid!important;grid-template-columns:minmax(0,1fr) auto!important;
  align-items:center!important;gap:8px!important
}
.jc-labour-block .am83-workspace .rot-card .am-rot-live-head strong,
.jc-labour-block .am83-workspace .rot-card [data-am-balance]{
  justify-self:end!important;text-align:right!important;font-variant-numeric:tabular-nums!important
}
.jc-labour-block .am83-workspace .rot-card .am-rot-live-track{width:100%!important;margin:5px 0!important}
.jc-labour-block .am83-workspace .rot-card .am94-clock-foot{
  display:grid!important;grid-template-columns:auto minmax(0,1fr) auto!important;
  align-items:center!important;gap:4px 10px!important
}
.jc-labour-block .am83-workspace .rot-card .am94-clock-foot .am-rot-live-details{
  display:flex!important;flex-wrap:wrap!important;align-items:center!important;gap:3px 10px!important;
  min-width:0!important;margin:0!important;line-height:1.35!important
}
.jc-labour-block .am83-workspace .rot-card .am94-clock-foot .am-rot-live-details>span{
  min-width:0!important;overflow-wrap:anywhere!important;font-variant-numeric:tabular-nums!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions{
  display:flex!important;flex-direction:row!important;flex-wrap:wrap!important;align-items:flex-start!important;
  justify-content:flex-start!important;gap:5px!important;
  padding:0!important;margin:0!important;overflow:visible!important;min-height:30px!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions>form,
.jc-labour-block .am83-workspace .rot-card .rot-actions>details,
.jc-labour-block .am83-workspace .rot-card .rot-actions>a,
.jc-labour-block .am83-workspace .rot-card .rot-actions>button{
  margin:0!important;align-self:flex-start!important;flex:0 0 auto!important;
  width:auto!important;min-width:0!important;max-width:100%!important;box-sizing:border-box!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions>form{
  display:flex!important;align-items:center!important;gap:5px!important;flex-wrap:wrap!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions>a.btn,
.jc-labour-block .am83-workspace .rot-card .rot-actions>button,
.jc-labour-block .am83-workspace .rot-card .rot-actions>form>button,
.jc-labour-block .am83-workspace .rot-card .rot-actions>details>summary{
  display:inline-flex!important;align-items:center!important;justify-content:center!important;
  box-sizing:border-box!important;height:30px!important;min-height:30px!important;max-height:30px!important;
  padding:0 9px!important;margin:0!important;vertical-align:top!important;
  font-size:11px!important;font-weight:650!important;line-height:1.2!important;
  white-space:nowrap!important;border-radius:5px!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions>details>summary::-webkit-details-marker{display:none}
.jc-labour-block .am83-workspace .rot-card .rot-actions>details>summary{list-style:none!important}
.jc-labour-block .am83-workspace .rot-card .rot-actions>.am-v647-time-editor:not([open]){
  max-width:max-content!important;width:auto!important;flex:0 0 auto!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions>.am-v647-time-editor[open]{
  flex:1 1 100%!important;width:100%!important;max-width:100%!important
}
.jc-labour-block .am83-workspace .rot-card .rot-actions>.am-v647-time-editor[open]>div{
  position:static!important;box-sizing:border-box!important;width:100%!important;
  max-width:100%!important;margin:6px 0 0!important;box-shadow:none!important
}
.jc-labour-block .am83-workspace .rot-card>details{
  box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0!important;
  margin:6px 0 0!important
}
.jc-labour-block .am83-workspace .rot-card>details>summary{
  box-sizing:border-box!important;min-height:30px!important;line-height:1.3!important;
  padding:7px 8px!important;margin:0!important
}
@media(max-width:1000px){
 .jc-labour-block .am83-workspace .rot-card .rot-meta{grid-template-columns:repeat(2,minmax(0,1fr))!important}
 .jc-labour-block .am83-workspace .rot-card .am94-clock-foot{grid-template-columns:minmax(0,1fr) auto!important}
 .jc-labour-block .am83-workspace .rot-card .am94-clock-foot .am-rot-live-details{grid-column:1/-1!important;grid-row:2!important;order:0!important}
 .jc-labour-block .am83-workspace .rot-card .am94-clock-foot [data-am-balance]{grid-column:2!important;grid-row:1!important}
}
@media(max-width:520px){
 .jc-labour-block .am83-workspace .rot-card .rot-meta{grid-template-columns:minmax(0,1fr)!important}
 .jc-labour-block .am83-workspace .rot-card .rot-actions>details>summary,
 .jc-labour-block .am83-workspace .rot-card .rot-actions>a.btn,
 .jc-labour-block .am83-workspace .rot-card .rot-actions>button,
 .jc-labour-block .am83-workspace .rot-card .rot-actions>form>button{font-size:10px!important;padding:0 7px!important}
}
</style>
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

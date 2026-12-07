#!/usr/bin/env python3
"""Presentation-only action toolbar alignment. Preserve every route, guard and form."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/job-cards/show.blade.php'
f=root/'resources/views/admin/engagement/job-card-feedback-action.blade.php'
old={x:x.read_bytes() for x in (p,f)}
s=old[p].decode('utf8','surrogateescape')
v=old[f].decode('utf8','surrogateescape')
marker='AM_JC_ACTION_PANEL_LAYOUT_V1'
if marker in s and marker in v:print('JC_ACTION_PANEL_ALREADY_INSTALLED');sys.exit(0)
assert marker not in s and marker not in v
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:110]
 return s.replace(a,b,1)
anchor='<nav class="am75-quick-actions" aria-label="Job Card quick actions">'
s=once(s,anchor,'''<style id="AM_JC_ACTION_PANEL_LAYOUT_V1">
nav.am75-quick-actions.am-jc-compact-actions{
 display:flex!important;flex-direction:row!important;flex-wrap:wrap!important;
 align-items:center!important;justify-content:flex-start!important;align-content:flex-start!important;
 gap:5px!important;padding:8px!important;min-height:0!important;height:auto!important;
 overflow:visible!important;box-sizing:border-box!important;
}
nav.am-jc-compact-actions > a.am75-action,
nav.am-jc-compact-actions > span.am75-action,
nav.am-jc-compact-actions > button,
nav.am-jc-compact-actions > details.am198-review-action > summary,
nav.am-jc-compact-actions > form.am-jc-feedback-form > button{
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 flex:0 0 auto!important;min-width:0!important;width:auto!important;
 box-sizing:border-box!important;height:30px!important;min-height:30px!important;
 margin:0!important;padding:0 9px!important;line-height:1.15!important;
 font-size:11px!important;font-weight:700!important;white-space:nowrap!important;
 border-radius:5px!important;text-decoration:none!important;
}
nav.am-jc-compact-actions > details.am198-review-action{flex:0 0 auto!important;margin:0!important}
nav.am-jc-compact-actions > small.am-jc-feedback-status{
 order:100!important;flex:0 0 100%!important;display:block!important;
 width:100%!important;min-width:0!important;max-width:none!important;
 margin:1px 0 0!important;padding:3px 2px 0!important;
 border-top:1px solid #d4e0eb;line-height:1.4!important;
 font-size:11px!important;white-space:normal!important;overflow-wrap:break-word;
 color:#53697e!important;box-sizing:border-box!important;
}
nav.am-jc-compact-actions > form.am-jc-feedback-form{
 flex:0 1 auto!important;margin:0!important;gap:5px!important;max-width:100%!important;
}
nav.am-jc-compact-actions > form.am-jc-feedback-form > label{font-size:11px!important}
nav.am-jc-compact-actions > details.am-jc-feedback-consent{flex:0 1 auto;max-width:100%!important;font-size:11px}
@media(max-width:600px){
 nav.am75-quick-actions.am-jc-compact-actions{gap:5px!important;padding:7px!important}
 nav.am-jc-compact-actions > a.am75-action,
 nav.am-jc-compact-actions > span.am75-action,
 nav.am-jc-compact-actions > button,
 nav.am-jc-compact-actions > details.am198-review-action > summary{height:auto!important;min-height:34px!important;padding:5px 8px!important;white-space:normal!important;max-width:100%!important;text-align:center!important}
}
</style>
<nav class="am75-quick-actions am-jc-compact-actions" aria-label="Job Card quick actions">''')
v=once(v,"{{-- AM245 Job Card action:","{{-- AM_JC_ACTION_PANEL_LAYOUT_V1: compact controls and separate status row. --}}\n{{-- AM245 Job Card action:")
v=once(v,'style="display:inline-flex;align-items:center;gap:.55rem;flex-wrap:wrap">','class="am-jc-feedback-form" style="display:inline-flex;align-items:center;gap:.55rem;flex-wrap:wrap">')
v=once(v,'<small>Opens WhatsApp for manual send only;', '<small class="am-jc-feedback-status">Opens WhatsApp for manual send only;')
v=once(v,'<details style="display:inline-block;max-width:450px">','<details class="am-jc-feedback-consent" style="display:inline-block;max-width:450px">')
v=once(v,'Send Feedback on WhatsApp — Setup Pending','WhatsApp Feedback — Setup Pending')
v=once(v,'<small>WhatsApp feedback is not configured yet. No message was sent.</small>','<small class="am-jc-feedback-status">WhatsApp feedback is not configured yet. No message was sent.</small>')
candidate={p:s.encode('utf8','surrogateescape'),f:v.encode('utf8','surrogateescape')}
# Preserve legacy bytes exactly outside changed anchors and compile both views.
with tempfile.TemporaryDirectory() as d:
 for x,data in candidate.items():
  t=Path(d)/x.name;t.write_bytes(data);compiled=Path(d)/(x.name+'.php')
  script=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
  subprocess.run(['php','-r',script,str(t),str(compiled)],cwd=root,check=True)
  subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('JC_ACTION_PANEL_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists()
backup.mkdir(parents=True)
for x in old:shutil.copy2(x,backup/x.name)
def write(x,data):
 fd,tmp=tempfile.mkstemp(dir=x.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(data)
  os.chmod(tmp,x.stat().st_mode&0o777);os.replace(tmp,x)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for x,data in candidate.items():write(x,data)
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 for x,data in candidate.items():assert x.read_bytes()==data
except BaseException:
 for x,data in old.items():write(x,data)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 raise
print('JC_ACTION_PANEL_LAYOUT_INSTALLED_NO_DATA_WRITES')

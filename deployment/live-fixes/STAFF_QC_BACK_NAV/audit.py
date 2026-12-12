from pathlib import Path
import sys,re,subprocess
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
for p in (root/'resources/views/staff').rglob('*.blade.php'):
 s=p.read_text(errors='surrogateescape')
 if 'Read-only Job Card Summary' in s or p.name=='portal.blade.php':
  print('VIEW',p.relative_to(root))
  ls=s.splitlines();ix=set()
  for i,l in enumerate(ls):
   if re.search(r'My Staff Portal|Quality Decision|QC PASS submitted|session\(.*success|QC Staff:|<header|Logout|HR Policies|staff.logout|staff.qc|@php|@extends',l,re.I):
    ix.update(range(max(0,i-2),min(len(ls),i+3)))
  for i in sorted(ix):print(i+1,ls[i][:1400].encode('utf8','replace').decode())
p=root/'resources/views/job-cards/lifecycle-panel.blade.php'
for i,l in enumerate(p.read_text(errors='replace').splitlines(),1):
 if re.search(r'Workshop Lifecycle|am-life-card|Open Staff QC',l):print('LIFECYCLE',i,l[:1000])
p=root/'app/Http/Controllers/Web/StaffQcController.php'
s=p.read_text(errors='replace')
print('STAFF_QC_CONTROLLER',s[:26000])
code=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo 'AUTH_GUARDS='.json_encode(config('auth.guards')).PHP_EOL;
foreach(app('router')->getRoutes() as $r)if(in_array($r->getName(),['erp.job-cards.show','erp.job-cards.index','staff.qc.show','staff.portal','erp.dashboard'],true)||$r->uri()==='staff')echo 'NAV_ROUTE='.json_encode([$r->getName(),$r->uri(),$r->gatherMiddleware(),$r->getActionName()]).PHP_EOL;
"""
subprocess.run(['php','-r',code],cwd=root,check=True)
print('QC_BACK_NAV_AUDIT_COMPLETE')

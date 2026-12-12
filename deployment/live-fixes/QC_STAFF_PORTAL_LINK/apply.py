#!/usr/bin/env python3
"""Replace only the QC Pending navigation link. Retain staff and admin auth routes."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil,re,json
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
verify=Path(__file__).with_name('verify.php')
meta=subprocess.run(['php',str(verify),'route'],cwd=root,check=True,capture_output=True,text=True).stdout
print(meta.strip())
route=json.loads(next(l.split('=',1)[1] for l in meta.splitlines() if l.startswith('STAFF_QC_ROUTE_META=')))
name=route['name']
assert re.fullmatch(r'[A-Za-z0-9_.-]+',name)
marker='AM_QC_PENDING_STAFF_PORTAL_LINK_V1'
matches=[]
installed=[]
for p in (root/'resources/views/job-cards').rglob('*.blade.php'):
 s=p.read_text(encoding='utf8',errors='surrogateescape')
 if marker in s:installed.append(p)
 if 'Open Admin QC Review' in s:matches.append(p)
if installed and not matches:
 assert len(installed)==1
 print('STAFF_QC_ALREADY_INSTALLED')
 if mode=='apply':subprocess.run(['php',str(verify)],cwd=root,check=True)
 sys.exit(0)
assert not installed and len(matches)==1,'Expected one source view with old QC button: '+str(matches)
p=matches[0];old=p.read_bytes();s=old.decode('utf8','surrogateescape')
pattern=r'<a\b[^>]*>.*?Open Admin QC Review\s*</a>'
# Match one anchor without consuming preceding links.
pattern=r'<a\b(?:(?!</a>|<a\b).)*?Open Admin QC Review\s*</a>'
anchors=list(re.finditer(pattern,s,re.S))
assert len(anchors)==1,'Unexpected QC anchor structure'
a=anchors[0];link=a.group()
assert link.count('erp.job-cards.admin-qc-review')==1,'Existing Admin route reference not confirmed'
new=link.replace('erp.job-cards.admin-qc-review',name).replace('Open Admin QC Review','Open Staff QC Review')
s=s[:a.start()]+'{{-- '+marker+' --}}\n'+new+s[a.end():]
# Replace the old explanatory copy only within the affected view.
oldcopy=r'Admin QC Review\s+mein\s+assigned staff aur current QC record verify hoga\.\s*Sirf linked assigned\s+reviewer actual vehicle QC ke baad PASS / FAIL record kar sakega\.'
s,n=re.subn(oldcopy,'Staff Portal mein assigned reviewer apne staff account se login karke actual vehicle QC ke baad PASS / FAIL record karega. Staff login required.',s,count=1)
assert n==1,'QC explanatory copy changed; review before deployment'
assert 'Open Admin QC Review' not in s
print('STAFF_QC_SOURCE_VIEW='+str(p.relative_to(root)))
print('STAFF_QC_LINK_BEFORE='+link)
print('STAFF_QC_LINK_AFTER='+new)
data=s.encode('utf8','surrogateescape')
with tempfile.TemporaryDirectory() as d:
 t=Path(d)/p.name;t.write_bytes(data);compiled=Path(d)/'compiled.php'
 code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
 subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True)
 subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('STAFF_QC_LINK_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent));shutil.copy2(p,backup/p.name)
def write(b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 write(data);subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(verify)],cwd=root,check=True)
 assert p.read_bytes()==data
except BaseException:
 write(old);subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('STAFF_QC_LINK_ROLLED_BACK');raise
print('STAFF_QC_LINK_INSTALLED_VERIFIED')

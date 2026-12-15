#!/usr/bin/env python3
"""Scoped admin-only universal search installation. No database/schema writes."""
from pathlib import Path
import sys,os,tempfile,subprocess
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
here=Path(__file__).resolve().parent
marker='AM_ERP_UNIVERSAL_SEARCH_V1'
paths=['routes/web.php','resources/views/layouts/erp.blade.php']
old={p:(root/p).read_bytes() for p in paths}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
newpaths={'app/Http/Controllers/Web/AdminUniversalSearchController.php':'AdminUniversalSearchController.php','resources/views/search/universal.blade.php':'universal.blade.php'}
if all(marker in s for s in src.values()):
 assert all((root/p).is_file() and (root/p).read_bytes()==(here/n).read_bytes() for p,n in newpaths.items()),'Installed search payload differs'
 if mode=='apply':subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
 print('UNIVERSAL_SEARCH_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in src.values()) and all(not (root/p).exists() for p in newpaths),'Conflicting or partial deployment'
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]
 return s.replace(a,b,1)
routes,layout=paths
a="Route::middleware(['auth:web', EnsureErpAdmin::class])->prefix('erp')->group(function () {"
src[routes]=once(src[routes],a,a+r"""
    // AM_ERP_UNIVERSAL_SEARCH_V1: read-only, authenticated Admin, rate-limited.
    Route::get('/universal-search', [\App\Http\Controllers\Web\AdminUniversalSearchController::class,'index'])
      ->middleware('throttle:40,1')->name('erp.universal-search');""")
a='    <div class="topbar-live"><span></span> Live</div>'
b=r"""    {{-- AM_ERP_UNIVERSAL_SEARCH_V1 --}}
    @if(auth()->user() instanceof \App\Models\ErpAuthUser && auth()->user()->active && auth()->user()->isAdmin())
    <style>
    .erp-topbar .am-global-erp-search{display:flex!important;align-items:center;gap:4px;flex:0 1 330px;min-width:160px;margin:0!important}
    .erp-topbar .am-global-erp-search input{flex:1;min-width:0;width:100%;height:31px;box-sizing:border-box;padding:4px 8px;font-size:12px;color:#153f61;background:#fff;border:1px solid #b8cce0;border-radius:5px}
    .erp-topbar .am-global-erp-search button{flex:0 0 auto;background:#e6f0fa;color:#194b75;border:1px solid #bfd3e6;border-radius:5px;height:31px;padding:0 9px;font-size:12px;font-weight:700;cursor:pointer}
    @media(max-width:750px){.erp-topbar .am-global-erp-search{flex:1 1 100%;order:20}}
    @media print{.erp-topbar .am-global-erp-search{display:none!important}}
    </style>
    <form class="am-global-erp-search" role="search" method="get" action="{{ route('erp.universal-search') }}">
      <input type="search" name="q" placeholder="Search entire ERP..." aria-label="Universal ERP Search" required minlength="2" maxlength="120" autocomplete="off">
      <button type="submit">Search</button>
    </form>
    @endif
"""+a
src[layout]=once(src[layout],a,b)
for p,n in newpaths.items():src[p]=(here/n).read_text(encoding='utf8')
with tempfile.TemporaryDirectory() as d:
 for i,(p,s) in enumerate(src.items()):
  t=Path(d)/(str(i)+'-'+Path(p).name);t.write_bytes(s.encode('utf8','surrogateescape'))
  if p.endswith('.blade.php'):
   compiled=Path(d)/(str(i)+'.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('UNIVERSAL_SEARCH_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent))
for p,b in old.items():
 dst=backup/p;dst.parent.mkdir(parents=True,exist_ok=True);dst.write_bytes(b)
def write(p,b):
 f=root/p;f.parent.mkdir(parents=True,exist_ok=True)
 fd,tmp=tempfile.mkstemp(dir=f.parent)
 try:
  with os.fdopen(fd,'wb') as out:out.write(b)
  os.chmod(tmp,(f.stat().st_mode&0o777) if f.exists() else 0o644);os.replace(tmp,f)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
def clear():
 for cache in ('route:clear','view:clear'):subprocess.run(['php','artisan',cache],cwd=root,check=True)
try:
 for p,s in src.items():
  if p in old:assert (root/p).read_bytes()==old[p],'Concurrent source change'
  write(p,s.encode('utf8','surrogateescape'))
 clear()
 subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
except BaseException:
 for p,b in old.items():write(p,b)
 for p in newpaths:(root/p).unlink(missing_ok=True)
 clear()
 print('UNIVERSAL_SEARCH_ROLLED_BACK');raise
print('UNIVERSAL_SEARCH_INSTALLED_VERIFIED_READ_ONLY')

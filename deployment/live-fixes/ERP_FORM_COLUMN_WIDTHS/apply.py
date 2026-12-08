#!/usr/bin/env python3
"""Shared ERP table-width UI and configuration panel. No database or business mutations."""
from pathlib import Path
import os,sys,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
layout=root/'resources/views/layouts/erp.blade.php'
config=root/'resources/views/dashboard/configuration.blade.php'
partial=root/'resources/views/partials/am-column-widths.blade.php'
old={p:p.read_bytes() for p in (layout,config)}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
marker='AM_ERP_FORM_COLUMN_WIDTHS_V1'
if all(marker in s for s in src.values()) and partial.is_file():
 print('ERP_COLUMN_WIDTHS_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in src.values()) and not partial.exists()
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]
 return s.replace(a,b,1)
l=once(src[layout],'</body>',"""{{-- AM_ERP_FORM_COLUMN_WIDTHS_V1 --}}
@auth
@include('partials.am-column-widths')
@endauth
</body>""")
c=once(src[config],'<a class="module-tile" href="{{ route(\'erp.osl-masters.index\') }}">','''{{-- AM_ERP_FORM_COLUMN_WIDTHS_V1 --}}
 <a class="module-tile" href="#am-column-settings" onclick="document.getElementById('am-column-settings').scrollIntoView({block:'start'});return false"><div class="tile-icon">↔</div><h3>Form / Column Width Settings</h3><p>Resize data-entry columns, save form-wise widths or reset to defaults.</p></a>
 <a class="module-tile" href="{{ route('erp.osl-masters.index') }}">''')
assert c.count('@endsection')==1
c=c.replace('@endsection','''<section class="card section-gap" style="margin:15px 0;padding:14px;scroll-margin-top:70px">
 <h2 style="font-size:18px;margin:0 0 7px">Form / Column Width Settings</h2>
 <p style="font-size:12px">Open a supported data-entry table and click Adjust columns to drag column edges. Here you can enter exact widths in pixels or reset the saved layout. Settings are specific to your login and this browser.</p>
 <div id="am-column-settings"></div>
</section>
@endsection''')
js=Path(__file__).with_name('columns.js').read_text()
assert '</script' not in js.lower()
part=r"""{{-- AM_ERP_FORM_COLUMN_WIDTHS_V1 --}}
@if(!str_contains((string)request()->route()?->getName(),'print'))
<div id="am-column-width-context" hidden data-user="{{ auth()->id() }}" data-route="{{ request()->route()?->getName() }}" data-title="@yield('title','ERP')"></div>
<style>
.am-width-bar{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin:0 0 7px;padding:4px 0}
.am-width-bar button[hidden]{display:none!important}
.am-width-status{font-size:11px;color:#486784;margin:4px 0}
.am-width-header-static{position:relative}
.am-width-handle{display:none}
.am-width-editing .am-width-handle{display:block;position:absolute;z-index:4;right:0;top:0;bottom:0;width:9px;cursor:col-resize;touch-action:none;border-right:2px solid #83a7c6;box-sizing:border-box}
.am-width-editing .am-width-handle:hover,.am-width-editing .am-width-handle:focus{background:#d6e9fb;outline:1px solid #25669e}
.am-width-managed td input:not([type=hidden]):not([type=checkbox]):not([type=radio]),.am-width-managed td select,.am-width-managed td textarea{min-width:0!important;max-width:100%!important;box-sizing:border-box}
.am-width-scroll{overflow-x:auto!important}
#am-column-settings select{max-width:100%;min-height:32px;margin:5px 0 10px}
.am-width-editor{display:flex;gap:8px;align-items:end;flex-wrap:wrap}
.am-width-editor label{display:flex;flex-direction:column;gap:3px;font-size:11px}
.am-width-editor input{width:94px!important;min-width:0!important;max-width:100%;height:30px!important}
@media print{.am-width-bar,.am-width-handle{display:none!important}}
</style>
<script id="am-column-widths-script">
"""+js+"\n</script>\n@endif\n"
candidate={layout:l,config:c,partial:part}
with tempfile.TemporaryDirectory() as d:
 for p,data in candidate.items():
  t=Path(d)/p.name;t.write_bytes(data.encode('utf8','surrogateescape'));compiled=Path(d)/(p.name+'.php')
  script=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
  subprocess.run(['php','-r',script,str(t),str(compiled)],cwd=root,check=True)
  subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('ERP_COLUMN_WIDTHS_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists()
backup.mkdir(parents=True)
for p in old:shutil.copy2(p,backup/p.name)
def write(p,b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777 if p.exists() else 0o644);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,data in candidate.items():write(p,data.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 for p,data in candidate.items():assert p.read_bytes()==data.encode('utf8','surrogateescape')
except BaseException:
 for p,b in old.items():write(p,b)
 partial.unlink(missing_ok=True)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 raise
print('ERP_COLUMN_WIDTHS_PATCH_APPLIED_NO_DATA_WRITES')

#!/usr/bin/env python3
"""Match Purchase Register to the actual Sales Register design. Blade only."""
from pathlib import Path
import os,sys,tempfile,subprocess,shutil,re
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/purchases/index.blade.php'
sales=root/'resources/views/sales-register/index.blade.php'
old=p.read_bytes();s=old.decode('utf8','surrogateescape')
marker='AM_PURCHASE_SALES_STYLE_V2'
if marker in s:print('PURCHASE_SALES_STYLE_ALREADY_INSTALLED');sys.exit(0)
assert 'AM_UNIFIED_PURCHASE_REGISTER_V1' in s
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:100]
 return s.replace(a,b,1)
# Copy the actual sales register visual rules, with a distinct namespace.
source=sales.read_text()
css=re.search(r'<style>(.*?)</style>',source,re.S).group(1).replace('am252-','ampr-')
# Preserve all purchase controls and existing table signature, needed by width settings.
s,n=re.subn(r'<style>.*?</style>','',s,flags=re.S)
assert n==2,'Unexpected purchase style blocks'
a=s.index('<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;')
b=s.index('</div>',a)+len('</div>')
procurement=s[a:b]
s=s[:a]+s[b:]
a=s.index('<div class="p18-purchase-register">')
b=s.index('</header>',a)+len('</header>')
s=s[:a]+r"""{{-- AM_PURCHASE_SALES_STYLE_V2 --}}
<style>
"""+css+r"""
.ampr-sales .ampr-links{display:flex;flex-wrap:wrap;gap:9px;margin:10px 0 14px;align-items:center}
.ampr-sales .ampr-links a{display:inline-flex;align-items:center;min-height:38px;padding:8px 13px;border:1px solid #bed6e7;border-radius:9px;color:#174f78;background:#eff7fd;font-size:12px;font-weight:850;text-decoration:none;white-space:nowrap}
.ampr-sales .ampr-links a.osl{border-color:#b6d9cf;color:#126e5b;background:#eefaf5}
.ampr-sales .ampr-links a.return{border-color:#e4d2b8;background:#fff9ee;color:#80571d}
.ampr-sales .ampr-hero .ampr-create-links{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.ampr-sales .ampr-filters label{flex:1 1 105px;min-width:0}
.ampr-sales .ampr-filters label.ampr-search{flex:2 1 210px}
.ampr-sales .ampr-filters input,.ampr-sales .ampr-filters select{min-width:0;max-width:100%}
.ampr-sales .ampr-filters button,.ampr-sales .ampr-filters a{white-space:nowrap}
.ampr-sales .ampr-table .actions{display:flex;flex-wrap:wrap;gap:5px}
.ampr-sales .ampr-table .ampr-action{font-size:11px}
.ampr-sales .ampr-table .ampr-edit{background:#eff6fc}
.ampr-sales .ampr-table tbody tr:hover{background:#eef6ff}
.ampr-sales .ampr-table .am253-void{color:#9d6970}
.ampr-sales .ampr-table .am253-return-row{background:#fffaf4}
.ampr-sales .ampr-table .am253-negative{color:#b32b3b;font-weight:850}
.ampr-sales .ampr-procurement{margin:0 0 13px;padding:8px 12px;border:1px solid #dce8f2;border-radius:9px;background:#fff;font-size:11px;color:#415f7e}
.ampr-sales .ampr-procurement summary{font-weight:750;cursor:pointer}
.ampr-sales .ampr-procurement nav{display:flex;gap:10px;flex-wrap:wrap;padding-top:8px}
.ampr-sales .ampr-procurement a{color:#17598d;text-decoration:none;font-weight:700}
</style>
<div class="ampr-sales">
 <div class="ampr-hero">
  <div>
   <div class="ampr-eyebrow">ASSAM MOTORS · WORKSHOP FINANCE</div>
   <h1>Purchase Register</h1>
   <p>Parts and OSL purchase bills together. Posted Purchase Returns appear as negative entries on their own posting dates.</p>
  </div>
  <div class="ampr-create-links">
   <a href="{{ route('erp.purchases.create') }}">+ New Parts Purchase</a>
   <a href="{{ route('erp.purchases.osl.create') }}">+ New OSL Purchase</a>
  </div>
 </div>
 <nav class="ampr-links" aria-label="Purchase register shortcuts">
  <a href="{{ route('erp.purchases.index',array_filter(array_merge($filters,['type'=>'PART']),static fn($v,$k)=>in_array($k,['type','q','document','from','to'],true)&&$v!=='',ARRAY_FILTER_USE_BOTH)) }}">Parts Purchase Register</a>
  <a class="osl" href="{{ route('erp.purchases.index',array_filter(array_merge($filters,['type'=>'OSL']),static fn($v,$k)=>in_array($k,['type','q','document','from','to'],true)&&$v!=='',ARRAY_FILTER_USE_BOTH)) }}">OSL Purchase Register</a>
  <a class="return" href="{{ route('erp.purchase-returns.create') }}">Purchase Return</a>
  <a href="{{ route('erp.purchases.reconciliation') }}">Parts Reconciliation</a>
 </nav>
 <details class="ampr-procurement"><summary>Vendor Challan / GRN · Procurement</summary>
  <nav>
   <a href="{{ route('erp.procurement.po.create') }}">New PO</a>
   <a href="{{ route('erp.procurement.receive') }}">Receive Stock Against Challan</a>
   <a href="{{ route('erp.procurement.bill.create') }}">Purchase Against PO + JC + GRN (Bill Pending)</a>
   <a href="{{ route('erp.procurement.index') }}">Open Procurement Register</a>
  </nav>
 </details>"""+s[b:]
s=once(s,'class="am-purchase-stats"','class="ampr-stats"')
s=s.replace('class="am-purchase-stat"','class="ampr-stat"')
s=once(s,'class="negative">−₹','class="ampr-negative">−₹')
s=once(s,'class="filterbar card compact p18-filter"','class="ampr-filters"')
s=once(s,'class="am-purchase-search"','class="ampr-search"')
s=once(s,'<button type="submit" class="btn">Filter</button><a class="btn ghost"','<button type="submit">Filter</button><a')
s=once(s,'class="card table-card p18-register-table"','class="ampr-scroll p18-register-table"')
s=once(s,'<table class="data-table">','<table class="ampr-table">')
s=s.replace('class="num money ','class="amount ').replace('class="num"','class="amount"')
s=s.replace('class="badge" style="background:#fff0df;color:#934f17"','class="ampr-type credit"')
s=s.replace('class="badge {{ strtolower($r[\'purchase_type\']) }}"','class="ampr-type"')
s=s.replace('<small>{{ $r[\'supplier_invoice\']','<small class="ampr-small">{{ $r[\'supplier_invoice\']').replace('<small>{{ $r[\'vehicle_summary\']','<small class="ampr-small">{{ $r[\'vehicle_summary\']')
s=s.replace('class="btn small primary"','class="ampr-action ampr-edit"').replace('class="btn small"','class="ampr-action"')
s=s.replace('<div style="margin:12px 0">{{ $rows->links() }}</div>','<div class="ampr-paging">{{ $rows->links() }}</div>')
s=s.replace('<p style="font-size:11px;color:#607a93">Totals','<p class="ampr-footnote">Totals')
data=s.encode('utf8','surrogateescape')
with tempfile.TemporaryDirectory() as d:
 t=Path(d)/'index.blade.php';t.write_bytes(data);compiled=Path(d)/'compiled.php'
 script=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
 subprocess.run(['php','-r',script,str(t),str(compiled)],cwd=root,check=True)
 subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('PURCHASE_SALES_STYLE_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists();backup.mkdir(parents=True);shutil.copy2(p,backup/p.name)
def write(b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 write(data);subprocess.run(['php','artisan','view:clear'],cwd=root,check=True);assert p.read_bytes()==data
except BaseException:
 write(old);subprocess.run(['php','artisan','view:clear'],cwd=root);raise
print('PURCHASE_SALES_STYLE_INSTALLED_NO_DATA_WRITES')

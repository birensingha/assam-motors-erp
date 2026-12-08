#!/usr/bin/env python3
"""Upgrade existing ERP column editor to a static module/report catalog. No DB writes."""
from pathlib import Path
import os,sys,tempfile,subprocess,shutil,re,html,json
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/partials/am-column-widths.blade.php'
c=root/'resources/views/dashboard/configuration.blade.php'
old={x:x.read_bytes() for x in (p,c)}
s=old[p].decode('utf8','surrogateescape');v=old[c].decode('utf8','surrogateescape')
marker='AM_ERP_MODULE_REPORT_WIDTHS_V2'
if marker in s and marker in v:print('ERP_MODULE_WIDTHS_ALREADY_INSTALLED');sys.exit(0)
assert marker not in s and marker not in v
assert 'AM_ERP_FORM_COLUMN_WIDTHS_V1' in s
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:100]
 return s.replace(a,b,1)
dirs={'purchases':'Purchase','purchase-returns':'Purchase','procurement':'Purchase',
 'sales-register':'Sales','counter-sales':'Sales','invoices':'Sales',
 'estimates':'Estimate','job-cards':'Job Cards','payments':'Payments','money-receipts':'Receipts',
 'expenses':'Expenses','osl-masters':'OSL Master','vendors':'Vendors'}
native={'parts':'Parts Master','parts-results':'Parts Master','labour':'ROT / Labour Master',
 'vehicles':'Vehicle Master','customers':'Customer','customer-detail':'Customer','item-ledger':'Item Transaction Ledger'}
names={'purchases/index':'Purchase Register','purchases/create':'New Purchase','purchases/edit':'Edit Purchase',
 'purchases/show':'Purchase Details','purchases/osl-create':'New OSL Purchase','purchases/osl-batch-edit':'Edit OSL Purchase',
 'purchases/reconciliation':'Purchase Reconciliation','sales-register/index':'Sales Register',
 'sales-register/service-index':'Service Sales Register','counter-sales/index':'Counter Invoice Register','counter-sales/create':'Counter Sale Entry',
 'estimates/index':'Estimate Register','estimates/create':'Estimate Entry','estimates/show':'Estimate Details',
 'job-cards/index':'Job Card Register','job-cards/show':'Job Card Details','job-cards/partials/am65-customer-labour':'Job Card Labour Billing',
 'payments/index':'Payment Register','payments/show':'Payment Details','money-receipts/index':'Receipt Register',
 'osl-masters/index':'OSL Master','admin/native/parts-results':'Parts Master','admin/native/labour':'ROT / Labour Master',
 'admin/native/vehicles':'Vehicle Master','admin/native/item-ledger':'Item Transaction Ledger',
 'workshop-controls/payment-voucher-register':'Payment Voucher Register','workshop-controls/job-amounts':'Job Card Amounts'}
catalog=[]
for file in sorted((root/'resources/views').rglob('*.blade.php')):
 path=str(file.relative_to(root/'resources/views')).removesuffix('.blade.php')
 bits=path.split('/')
 if any('print' in b for b in bits):continue
 m=dirs.get(bits[0])
 if bits[:2]==['admin','native']:m=native.get(bits[-1])
 if bits[0]=='workshop-controls':
  if 'payment' in bits[-1]:m='Payments'
  elif 'job-amount' in bits[-1]:m='Job Cards'
  elif 'osl' in bits[-1]:m='Purchase'
 if not m:continue
 raw=file.read_text(errors='replace')
 for head in re.findall(r'<thead\b[^>]*>(.*?)</thead>',raw,re.S|re.I):
  if len(re.findall(r'<tr\b',head,re.I))!=1:continue
  if re.search(r'\b(?:rowspan|colspan)\s*=',head,re.I):continue
  cells=re.findall(r'<th\b[^>]*>(.*?)</th>',head,re.S|re.I)
  if len(cells)<2:continue
  variants=[cells]
  if path=='sales-register/service-index':
   variants=[[re.sub(r"\{\{\s*\$isOsl\s*\?\s*'OSL Service'\s*:\s*'ROT Code / Labour'\s*\}\}",x,z) for z in cells] for x in ['OSL Service','ROT Code / Labour']]
  for variant in variants:
   labels=[]
   for i,cell in enumerate(variant):
    cell=re.sub(r'\{\{--.*?--\}\}','',cell,flags=re.S)
    label=' '.join(html.unescape(re.sub(r'<[^>]*>',' ',cell)).split())
    if re.search(r'\{\{|\{!!|@[a-zA-Z]',label):break
    labels.append(label or 'Column '+str(i+1))
   if len(labels)!=len(cells):continue
   title=names.get(path,' / '.join(x.replace('-',' ').title() for x in bits[1:]))
   desc=' / '.join(labels[:3])
   catalog.append({'module':m,'label':title+' — '+desc,'headers':labels})
mandatory=['Purchase','Sales','Estimate','Job Cards','Payments','Receipts']
for m in mandatory:
 count=sum(x['module']==m for x in catalog)
 assert count>0,'Missing module '+m
 print('ERP_CATALOG_MODULE='+m+' TABLES='+str(count))
print('ERP_CATALOG_TOTAL_TABLES='+str(len(catalog)))
js=Path(__file__).with_name('columns-v2.js').read_text()
assert js.count('__AM_MODULE_CATALOG__')==1
js=js.replace('__AM_MODULE_CATALOG__',json.dumps(catalog,ensure_ascii=True).replace('<','\\u003c').replace('>','\\u003e'))
assert '</script' not in js.lower()
start='<script id="am-column-widths-script">'
assert s.count(start)==1
a=s.index(start)+len(start);b=s.index('</script>',a)
s=s[:a]+'\n'+js+'\n'+s[b:]
s=once(s,'{{-- AM_ERP_FORM_COLUMN_WIDTHS_V1 --}}','{{-- AM_ERP_FORM_COLUMN_WIDTHS_V1 --}}\n{{-- '+marker+' --}}')
s=re.sub(r' data-title="@yield\(\'title\',\'ERP\'\)"','',s,count=1)
v=once(v,'<div id="am-column-settings"></div>','{{-- '+marker+' --}}\n <div id="am-column-settings"></div>')
v=once(v,'Open a supported data-entry table and click Adjust columns to drag column edges. Here you can enter exact widths in pixels or reset the saved layout. Settings are specific to your login and this browser.','Select an ERP module and report or entry table below, even before opening it. Enter widths in pixels or reset to defaults. Supported simple tables with identical headings in the same module share a layout. Settings are specific to your login and this browser. Use Adjust columns on the actual report to drag column edges.')
candidate={p:s,c:v}
with tempfile.TemporaryDirectory() as d:
 for x,data in candidate.items():
  t=Path(d)/x.name;t.write_bytes(data.encode('utf8','surrogateescape'));compiled=Path(d)/(x.name+'.php')
  code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
  subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True)
  subprocess.run(['php','-l',str(compiled)],cwd=root,check=True)
print('ERP_MODULE_WIDTHS_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
backup=root/'storage/app/am-backups'/marker
assert not backup.exists()
backup.mkdir(parents=True)
for x in old:shutil.copy2(x,backup/x.name)
def write(x,b):
 fd,tmp=tempfile.mkstemp(dir=x.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(b)
  os.chmod(tmp,x.stat().st_mode&0o777);os.replace(tmp,x)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for x,data in candidate.items():write(x,data.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 for x,data in candidate.items():assert x.read_bytes()==data.encode('utf8','surrogateescape')
except BaseException:
 for x,b in old.items():write(x,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 raise
print('ERP_MODULE_WIDTHS_INSTALLED_NO_DATA_WRITES')

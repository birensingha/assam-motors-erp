#!/usr/bin/env python3
from pathlib import Path
import re,sys
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/layouts/erp.blade.php'
s=p.read_text(errors='replace').splitlines()
ix=set()
for i,l in enumerate(s):
 if re.search(r'</head>|</body>|@yield|@stack|configuration|settings|<table|table-layout|overflow-x|sidebar|resiz',l,re.I):
  ix.update(range(max(0,i-2),min(len(s),i+3)))
print('ERP_LAYOUT',len(s))
for i in sorted(ix):print(str(i+1)+': '+s[i][:1200])
for p in (root/'resources/views').rglob('*.blade.php'):
 if re.search(r'config|settings',str(p.relative_to(root)),re.I):
  print('CONFIG_VIEW',p.relative_to(root))
  for i,l in enumerate(p.read_text(errors='replace').splitlines(),1):
   if re.search(r'Configuration|Settings|@extends|@section|route\(',l,re.I):print(i,l[:400])
for i,l in enumerate((root/'routes/web.php').read_text(errors='replace').splitlines(),1):
 if re.search(r'configuration|settings|config\.|Route::middleware|Route::prefix',l,re.I):print('ROUTE',i,l[:500])
print('FORM_VIEWS_WITH_TABLE_INPUTS')
for p in (root/'resources/views').rglob('*.blade.php'):
 s=p.read_text(errors='replace')
 if '<table' in s and re.search(r'<input|<select|<textarea',s):
  print(str(p.relative_to(root)), 'tables=',len(re.findall(r'<table\b',s)))
print('ERP_COLUMN_LAYOUT_AUDIT_COMPLETE_NO_WRITES')

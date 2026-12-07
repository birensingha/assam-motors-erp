#!/usr/bin/env python3
from pathlib import Path
import sys,re
root=Path(sys.argv[1]).resolve()
assert root.name=='assam-erp-staging' and (root/'artisan').is_file()
p=root/'resources/views/job-cards/show.blade.php'
lines=p.read_text(errors='replace').splitlines()
ix=set()
for i,l in enumerate(lines):
 if re.search(r'Job Card Summary|Send Feedback on WhatsApp|WhatsApp feedback|Edit Job Card Amount|Correct Customer Name|Defect Management|Estimate/ Reverse|Estimate/Reverse|Delete Job Card|Credit Note|Setup Pending',l,re.I):
  ix.update(range(max(0,i-16),min(len(lines),i+17)))
for i in sorted(ix):print(f'{i+1}: {lines[i]}')
for p in (root/'resources/views').rglob('*.blade.php'):
 if p.name=='show.blade.php' and p.parent.name=='job-cards':continue
 s=p.read_text(errors='replace')
 if 'Send Feedback on WhatsApp' in s or 'WhatsApp feedback is not configured' in s:
  print('FEEDBACK_PARTIAL',p.relative_to(root));print(s[:16000])
print('JC_ACTION_PANEL_AUDIT_COMPLETE_NO_WRITES')

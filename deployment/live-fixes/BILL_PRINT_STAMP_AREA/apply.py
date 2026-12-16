#!/usr/bin/env python3
"""Staging-only vendor GRN columns and print signature clearance, audited templates."""
from pathlib import Path
import sys, tempfile, subprocess, shutil, os,re
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
D='resources/views/'
paths=['invoices/print.blade.php','invoices/direct-print.blade.php','direct-osl-sales/print.blade.php','estimates/print.blade.php','job-cards/summary-print.blade.php','money-receipts/print.blade.php','procurement/grn-print.blade.php','purchase-returns/print.blade.php']
old={p:(root/D/p).read_text() for p in paths}
def once(s,a,b):
    if s.count(a)!=1:raise RuntimeError('STOP anchor mismatch '+a[:100])
    return s.replace(a,b,1)
mark='AM_PRINT_STAMP_AREA_20261216'
css='''<style>
/* AM_PRINT_STAMP_AREA_20261216 */
.am-print-signoff{box-sizing:border-box;display:flex;justify-content:flex-end;max-width:190mm;margin:10mm auto 0;padding:0 0 2mm;clear:both;break-inside:avoid;page-break-inside:avoid}
.am-print-signoff-inner{box-sizing:border-box;width:65mm;max-width:100%;text-align:right;font-family:Arial,Helvetica,sans-serif;color:#173653;font-size:11px}
.am-print-stamp-space{height:30mm;min-height:30mm}
.am-print-signoff-label{font-size:10px}
@media print{.am-print-signoff{break-inside:avoid;page-break-inside:avoid}}
</style>'''
sign='''<div class="am-print-signoff"><div class="am-print-signoff-inner"><strong>For ASSAM MOTORS</strong><div class="am-print-stamp-space"></div><div class="am-print-signoff-label">Authorised Signatory</div></div></div>'''
new={}
for p,s in old.items():
    if mark in s:raise RuntimeError('STOP already patched '+p)
    if p in ['invoices/print.blade.php','estimates/print.blade.php','money-receipts/print.blade.php']:
        match=re.findall(r'<div class="sign"><b>For: ASSAM MOTORS</b><span>Authori[sz]ed Signatory</span></div>',s)
        if len(match)!=1:raise RuntimeError('STOP signature mismatch '+p)
        s=once(s,match[0],'')
        css_extra='<style>.bank{grid-column:1/-1;width:auto}</style>'
    elif p in ['invoices/direct-print.blade.php','direct-osl-sales/print.blade.php']:
        s=once(s,'<div style="text-align:right">Authorised by Assam Motors<br><strong>Computer-generated invoice</strong></div>','<div>Computer-generated invoice</div>')
        css_extra=''
    elif p=='job-cards/summary-print.blade.php':
        s=once(s,'<div class="sign"><b>For ASSAM MOTORS</b><br><br>Authorised Signatory</div>','')
        css_extra=''
    elif p=='procurement/grn-print.blade.php':
        s=once(s,'<div class="sign"><strong>For ASSAM MOTORS</strong><br><br>Authorised Signatory</div>','')
        s=once(s,'<th class="num" style="width:13%">RECEIVED</th><th class="num" style="width:12%">BILLED</th><th class="num" style="width:13%">PENDING</th>','<th class="num" style="width:16%">RECEIVED QTY</th><th class="num" style="width:19%">BILL REQUIRED QTY</th>')
        s=once(s,'<td class="num">{{ number_format((float)$line->qty_billed,3) }}</td>','')
        s=once(s,'<td colspan="7">No items recorded.</td>','<td colspan="6">No items recorded.</td>')
        s=once(s,'pending (unbilled) quantities listed above','Bill Required Qty listed above')
        css_extra=''
    elif p=='purchase-returns/print.blade.php':
        s=once(s,'<span>Authorized Signature / Supplier Acknowledgement</span>','<span>Supplier Acknowledgement (if applicable)</span>')
        css_extra=''
    else:raise RuntimeError('STOP unknown template')
    # Preserve all original content, move signature after document paragraphs.
    if s.count('</head>')!=1 or s.count('</body>')!=1:raise RuntimeError('STOP document anchors '+p)
    s=once(s,'</head>',css+css_extra+'</head>')
    # Insert within final main wrapper where present and after all document terms;
    # otherwise put as final block of the body, with normal pagination.
    if s.count('</main>')==1:s=once(s,'</main>',sign+'</main>')
    else:s=once(s,'</body>',sign+'</body>')
    if s.count('class="am-print-signoff"')!=1:raise RuntimeError('STOP duplicate footer '+p)
    new[p]=s
def run(args):
    return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def put(p,s):
    dest=root/D/p
    with tempfile.NamedTemporaryFile(mode='w',dir=dest.parent,delete=False) as f:f.write(s);tmp=Path(f.name)
    os.chmod(tmp,dest.stat().st_mode & 0o777);os.replace(tmp,dest)
with tempfile.TemporaryDirectory() as td:
    d=Path(td)
    for i,(p,s) in enumerate(new.items()):
        f=d/(str(i)+'.blade.php');f.write_text(s);c=d/(str(i)+'.php')
        run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(c)])
        run(['php','-l',str(c)])
        print('PRINT_STAMP_PREFLIGHT_PASS '+p,flush=True)
    backup=Path(tempfile.mkdtemp(prefix='bill-print-stamp-',dir=root/'storage/app'))
    for p,s in old.items():
        if (root/D/p).read_text()!=s:raise RuntimeError('STOP concurrent edit '+p)
        f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/D/p,f)
    try:
        for p,s in new.items():put(p,s)
        run(['php','artisan','view:clear'])
        print(run(['php',str(Path(__file__).resolve().parent/'verify.php')]),flush=True)
    except Exception:
        for p,s in old.items():put(p,s)
        run(['php','artisan','view:clear']);print('PRINT_STAMP_ROLLBACK',flush=True);raise
    print('PRINT_STAMP_STAGING_PASS; EIGHT_TEMPLATES; NO_DB_WRITES',flush=True)

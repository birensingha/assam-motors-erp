#!/usr/bin/env python3
"""Staging-only customer GSTIN summary print patch, with backup and render check."""
from pathlib import Path
import sys, tempfile, subprocess, shutil
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
here=Path(__file__).resolve().parent
c=root/'app/Http/Controllers/Web/AdminJobCardPageController.php'
v=root/'resources/views/job-cards/summary-print.blade.php'
h=root/'app/Services/JobCardSummaryCustomerGstin.php'
if h.exists():raise SystemExit('STOP helper already exists')
old={c:c.read_text(),v:v.read_text()}
def replace(s,a,b):
    if s.count(a)!=1:raise RuntimeError('STOP source mismatch')
    return s.replace(a,b,1)
new={c:replace(old[c],"        return view('job-cards.summary-print',$service->detail($job));",r"""        $data=$service->detail($job);
        $data['summaryCustomerGstin']=\App\Services\JobCardSummaryCustomerGstin::resolve($data['job']);
        return view('job-cards.summary-print',$data);"""),
v:replace(old[v],"<dt>Phone</dt><dd>{{ $job->customer_phone?:'—' }}</dd>","<dt>Phone</dt><dd>{{ $job->customer_phone?:'—' }}</dd>\n<dt>Customer GSTIN</dt><dd>{{ $summaryCustomerGstin ?? '—' }}</dd>"),
h:(here/h.name).read_text()}
def run(args):
    return subprocess.check_output(args,cwd=root,text=True,timeout=120)
with tempfile.TemporaryDirectory() as t:
    d=Path(t)
    for i,(p,s) in enumerate(new.items()):
        f=d/(str(i)+'.php');f.write_text(s)
        if p==v:
            compiled=d/'compiled.php'
            run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)])
            f=compiled
        run(['php','-l',str(f)])
    print('JC_SUMMARY_GSTIN_PREFLIGHT_PASS',flush=True)
    backup=Path(tempfile.mkdtemp(prefix='jc-summary-gstin-',dir=root/'storage/app'))
    for p,s in old.items():
        if p.read_text()!=s:raise RuntimeError('STOP concurrent edit')
        shutil.copy2(p,backup/p.name)
    try:
        for p,s in new.items():p.write_text(s)
        run(['php','artisan','view:clear'])
        print(run(['php',str(here/'verify.php')]),flush=True)
    except Exception:
        for p,s in old.items():p.write_text(s)
        if h.exists():h.unlink()
        run(['php','artisan','view:clear'])
        print('JC_SUMMARY_GSTIN_ROLLBACK',flush=True)
        raise
    print('JC_SUMMARY_GSTIN_STAGING_PASS; NO_DB_WRITES',flush=True)

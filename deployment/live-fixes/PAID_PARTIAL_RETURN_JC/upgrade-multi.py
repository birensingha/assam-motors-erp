#!/usr/bin/env python3
"""Upgrade paid Return to JC for multiple separate receipts.
Candidate tests and actual read-only eligibility run BEFORE schema or code installation."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
here=Path(__file__).resolve().parent
service=root/'app/Services/PaidInvoiceAdvanceService.php'
register=root/'resources/views/job-cards/index.blade.php'
billing=root/'resources/views/job-cards/credit-correction.blade.php'
old={p:p.read_bytes() for p in (service,register,billing)}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
marker='AM_PAID_MULTI_RETURN_JC_V2'
if all(marker in s for s in src.values()):
 print('PAID_MULTI_ALREADY_INSTALLED')
 subprocess.run(['php',str(here/'schema-multi.php'),'check'],cwd=root,check=True)
 sys.exit(0)
assert not any(marker in s for s in src.values())
assert all('AM_PAID_PARTIAL_RETURN_JC_V1' in s for s in src.values()),'Single receipt baseline required'
s=(here/'PaidInvoiceAdvanceService-v2.php').read_text()
assert marker in s
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:110]
 return s.replace(a,b,1)
r=once(src[register],'{{-- AM_PAID_PARTIAL_RETURN_JC_V1 --}}','{{-- AM_PAID_PARTIAL_RETURN_JC_V1 --}}\n       {{-- '+marker+' --}}')
r=once(r,'If payment was received, transfer only the reconciled receipt allocation to customer advance; keep the original receipt. Split/multiple or mismatched receipts remain blocked.','If payment was received, transfer each reconciled Money Receipt allocation to customer advance; keep all original receipts. Separate receipts against this invoice are supported. Split or mismatched allocations require Finance review.')
v=once(src[billing],'// AM_PAID_PARTIAL_RETURN_JC_V1: final eligibility is checked under lock by service.','// AM_PAID_PARTIAL_RETURN_JC_V1: final eligibility is checked under lock by service.\n  // '+marker)
v=once(v,'Full Credit Note, transfer the reconciled amount received to customer advance, and reopen this Job Card to WIP in one transaction. Original receipt stays posted. Split/multiple receipts or mismatched allocations are blocked by Finance validation.','Full Credit Note, transfer all reconciled receipts to customer advance, and reopen this Job Card to WIP in one transaction. All original receipts stay posted. Multiple separate receipts against this invoice are supported; split or mismatched allocations remain blocked.')
v=once(v,'Preserve the Money Receipt and move only the received amount to customer advance. No cash refund will be made.','Preserve all original Money Receipts and move only their reconciled received amounts to customer advance. No cash refund will be made.')
v=once(v,'id="am63-credit-date" type="date" name="credit_date" required','id="am63-credit-date" type="date" name="credit_date" required @if($am63CanPaidReturn) readonly @endif')
v=once(v,"value=\"{{ old('credit_date',now('Asia/Kolkata')->toDateString()) }}\"","value=\"{{ $am63CanPaidReturn?now('Asia/Kolkata')->toDateString():old('credit_date',now('Asia/Kolkata')->toDateString()) }}\"")
candidate={service:s,register:r,billing:v}
with tempfile.TemporaryDirectory() as d:
 for p,data in candidate.items():
  t=Path(d)/p.name;t.write_bytes(data.encode('utf8','surrogateescape'))
  if p.name.endswith('.blade.php'):
   compiled=Path(d)/(p.name+'.compiled.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make('\Illuminate\Contracts\Console\Kernel'::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('PAID_MULTI_PREFLIGHT_PASS')
subprocess.run(['php',str(here/'schema-multi.php'),'check'],cwd=root,check=True)
# Test candidate before any changes to staging code/schema.
subprocess.run(['php',str(here/'verify-multi.php'),str(here/'PaidInvoiceAdvanceService-v2.php')],cwd=root,check=True)
print('PAID_MULTI_CANDIDATE_TESTS_PASS')
if mode=='check':sys.exit(0)
backup_parent=root/'storage/app/am-backups'
backup_parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=backup_parent))
for p in old:shutil.copy2(p,backup/p.name)
def write(p,b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
# Schema relaxation leaves prior controller's invoice locks and duplicate checks
# intact if code installation fails. Receipt-level uniqueness is never removed.
subprocess.run(['php',str(here/'schema-multi.php'),'apply'],cwd=root,check=True)
subprocess.run(['php',str(here/'schema-multi.php'),'check'],cwd=root,check=True)
try:
 for p,data in candidate.items():write(p,data.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 for p,data in candidate.items():assert p.read_bytes()==data.encode('utf8','surrogateescape')
 subprocess.run(['php',str(here/'verify-multi.php')],cwd=root,check=True)
except BaseException:
 for p,b in old.items():write(p,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('PAID_MULTI_CODE_ROLLED_BACK_SCHEMA_RETAINS_SAFE_INDEXES')
 raise
print('PAID_MULTI_INSTALLED_VERIFIED_NO_REAL_FINANCIAL_WRITES')

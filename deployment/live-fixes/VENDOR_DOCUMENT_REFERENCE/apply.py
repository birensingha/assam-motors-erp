#!/usr/bin/env python3
"""Guarded staging-only vendor reference patch. No data migration."""
from pathlib import Path
import sys, shutil, subprocess, tempfile, os
root=Path(sys.argv[1]).resolve()
mode=sys.argv[2] if len(sys.argv)>2 else 'check'
if root.name!='assam-erp-staging' or not (root/'artisan').is_file(): raise SystemExit('STAGING_ROOT_REQUIRED')
assets=Path(__file__).resolve().parent
backup=root/'storage/app/am-backups/VENDOR_DOCUMENT_REFERENCE_V1'
marker='AM_VENDOR_DOCUMENT_REFERENCE_V1'
paths={
 'purchaseController':'app/Http/Controllers/Web/AdminPurchasePageController.php',
 'expenseController':'app/Http/Controllers/Web/AdminExpensePaymentPageController.php',
 'expenseService':'app/Services/ExpensePaymentService.php',
 'purchaseView':'resources/views/purchases/create.blade.php',
 'expenseView':'resources/views/expenses/create.blade.php',
 'newService':'app/Services/VendorDocumentDebitService.php',
 'partial':'resources/views/finance/vendor-document-reference.blade.php',
}
def run(args): subprocess.run(args,cwd=root,check=True)
def replace(s,a,b,label):
    n=s.count(a)
    if n!=1:raise SystemExit('SOURCE_ANCHOR_MISMATCH '+label+' count='+str(n))
    return s.replace(a,b,1)
def atomic(path,data):
    path.parent.mkdir(parents=True,exist_ok=True)
    fd,tmp=tempfile.mkstemp(prefix='.am_ref_',dir=path.parent)
    with os.fdopen(fd,'w',encoding='utf-8') as handle: handle.write(data)
    os.chmod(tmp,(path.stat().st_mode&0o777) if path.exists() else 0o644)
    os.replace(tmp,path)
def restore():
    if not backup.is_dir(): raise SystemExit('BACKUP_MISSING')
    for k,p in paths.items():
        current=root/p; old=backup/p
        if old.is_file(): atomic(current,old.read_text())
        elif k in ('newService','partial') and current.exists():current.unlink()
    print('VENDOR_DOCUMENT_REFERENCE_ROLLBACK_COMPLETE')
if mode=='rollback':
    restore();sys.exit(0)
original={k:(root/p).read_text() for k,p in paths.items() if k not in ('newService','partial')}
if any(marker in s for s in original.values()):
    raise SystemExit('ALREADY_APPLIED_OR_PARTIAL_DEPLOYMENT: inspect before retry')
if any((root/paths[k]).exists() for k in ('newService','partial')):
    raise SystemExit('NEW_FILE_ALREADY_EXISTS')
p=original['purchaseController']
p=replace(p,"return view('purchases.create', compact('vendors','parts','jobs','presetJobId'));",
"""// AM_VENDOR_DOCUMENT_REFERENCE_V1
        $amVendorDebitSources=app(\\App\\Services\\VendorDocumentDebitService::class)->sources();
        return view('purchases.create', compact('vendors','parts','jobs','presetJobId','amVendorDebitSources'));""",'purchase GET')
p=replace(p,"$result = $service->savePartBatch($payload, $this->actorName($user));",
"""// AM_VENDOR_DOCUMENT_REFERENCE_V1: purchase and reference settlement commit together.
        $refService=app(\\App\\Services\\VendorDocumentDebitService::class);
        $match=$refService->request($request);
        $actor=$this->actorName($user);
        $result = $match ? DB::transaction(function()use($service,$payload,$actor,$refService,$match){
            $result=$service->savePartBatch($payload,$actor);
            $settlement=$refService->purchase((string)$result['batch_no'],(int)$payload['vendor_id'],$match,$actor);
            $result['reference_settlement']=$settlement->voucher_no;
            return $result;
        },3) : $service->savePartBatch($payload,$actor);""",'purchase POST')
p=replace(p,"'Purchase batch '.$result['batch_no'].' saved successfully.'","'Purchase batch '.$result['batch_no'].' saved successfully.'.(!empty($result['reference_settlement'])?' Existing payment adjusted via '.$result['reference_settlement'].'; no new cash.':'')",'purchase message')
p=replace(p,"""$result = $service->updatePartBatch(
            $purchase,
            $header,
            $this->actorName($user)
        );""","""$result = DB::transaction(function()use($purchase,$header,$service,$user){
            app(\\App\\Services\\VendorDocumentDebitService::class)->protectParts($purchase);
            return $service->updatePartBatch($purchase,$header,$this->actorName($user));
        },3);""",'purchase update guard')
p=replace(p,"$service->delete($purchase, $data['reason'], $this->actorName($user));","""DB::transaction(function()use($purchase,$data,$service,$user){
            app(\\App\\Services\\VendorDocumentDebitService::class)->protectParts($purchase);
            $service->delete($purchase,$data['reason'],$this->actorName($user));
        },3);""",'purchase delete guard')
e=original['expenseController']
e=replace(e,"return view('expenses.create',[","""// AM_VENDOR_DOCUMENT_REFERENCE_V1
        return view('expenses.create',[
            'amVendorDebitSources'=>app(\\App\\Services\\VendorDocumentDebitService::class)->sources(),""",'expense GET')
e=replace(e,"$expense=$service->saveExpense($data,$this->actorName($user));","""$refService=app(\\App\\Services\\VendorDocumentDebitService::class);
        $match=$refService->request($request);
        if($match && ($data['pay_now'] || (int)($data['staff_id']??0)>0 || (int)($data['vendor_id']??0)<=0))
            throw \\Illuminate\\Validation\\ValidationException::withMessages(['am_match_source'=>'For existing payment adjustment select Vendor only and do not Record Payment Now.']);
        $actor=$this->actorName($user);
        $expense=$match ? \\Illuminate\\Support\\Facades\\DB::transaction(function()use($service,$data,$actor,$refService,$match){
            $expense=$service->saveExpense($data,$actor);
            $refService->expense((int)$expense->id,$match,$actor);
            return $expense->fresh();
        },3) : $service->saveExpense($data,$actor);""",'expense POST')
e=replace(e,"'Expense Voucher saved'.($data['pay_now']?' with payment.':'.')","'Expense Voucher saved'.($match?' with existing payment adjusted; no new cash.':($data['pay_now']?' with payment.':'.'))",'expense saved message')
s=original['expenseService']
# An expense adjustment has source_id for void refresh and allocation row for
# the actual share. Avoid displaying the zero parent as a second expense payment.
s=replace(s,"where('source_type','EXPENSE_VOUCHER')->where('source_id',$id)->orderByDesc('id')->get()->map(fn($r)=>(array)$r)->all();",
"""where('source_type','EXPENSE_VOUCHER')->where('source_id',$id)
            ->where(function($q){$q->whereNull('source_reference')->orWhere('source_reference','<>','VENDOR_DEBIT_EXPENSE');})
            ->orderByDesc('id')->get()->map(fn($r)=>(array)$r)->all(); // AM_VENDOR_DOCUMENT_REFERENCE_V1""",'expense history')
s=replace(s,"if((string)($row->source_reference??'')==='STAFF_EXPENSE_MULTI' && (string)($row->source_type??'')==='EXPENSE_VOUCHER'){",
"if(in_array((string)($row->source_reference??''),['STAFF_EXPENSE_MULTI','VENDOR_DEBIT_EXPENSE'],true) && (string)($row->source_type??'')==='EXPENSE_VOUCHER'){",'payment display refs')
# Improve inaccurate existing guard text (works for all reference kinds).
s=replace(s,"Active Staff Multi-Expense payment exists. Void the linked Payment Voucher first.","Active reference adjustment or multi-expense payment exists. Void the linked Payment Voucher first.",'expense void message')
pv=replace(original['purchaseView'],'<button class="btn primary large purchase-save-btn"',"""@include('finance.vendor-document-reference')
        <button class="btn primary large purchase-save-btn" """.rstrip(),'purchase form')
ev=replace(original['expenseView'],'<div class="payment-now-card">',"@include('finance.vendor-document-reference')\n<div class=\"payment-now-card\">",'expense form')
changed={'purchaseController':p,'expenseController':e,'expenseService':s,'purchaseView':pv,'expenseView':ev,
         'newService':(assets/'VendorDocumentDebitService.php').read_text(),'partial':(assets/'vendor-document-reference.blade.php').read_text()}
for dep in ['app/Services/VendorDebitSettlementService.php','app/Services/MultiPurchasePaymentService.php']:
    if not (root/dep).is_file():raise SystemExit('MISSING_EXISTING_ALLOCATION_SERVICE')
# Preflight syntax and Blade compiler before changing production-like source.
with tempfile.TemporaryDirectory() as td:
    d=Path(td)
    for k,data in changed.items():
        f=d/(k+'.php');f.write_text(data)
        if k.endswith('View') or k=='partial':
            out=d/(k+'.compiled.php')
            run(['php','-r',r"require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(out)])
            run(['php','-l',str(out)])
        else:run(['php','-l',str(f)])
print('VENDOR_REFERENCE_SOURCE_ANCHORS_AND_SYNTAX_PASS')
if mode=='check':sys.exit(0)
if mode!='apply':raise SystemExit('Unknown mode')
if backup.exists():raise SystemExit('BACKUP_ALREADY_EXISTS; inspect first')
for k,p in paths.items():
    if k in original:
        dest=backup/p;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,dest)
try:
    for k,data in changed.items():atomic(root/paths[k],data)
    run(['php',str(assets/'verify.php'),str(root)])
    run(['php','artisan','view:clear'])
    print('VENDOR_DOCUMENT_REFERENCE_STAGING_VERIFIED')
except BaseException:
    restore()
    run(['php','artisan','view:clear'])
    raise

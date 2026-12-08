#!/usr/bin/env python3
"""Extend existing FIX57 and FIX61B for single reconciled paid/partial receipt.
No business-data writes during installation. Complex allocations fail closed."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
service=root/'app/Services/PaidInvoiceAdvanceService.php'
ctl=root/'app/Http/Controllers/Web/AdminReturnToJobCardController.php'
register=root/'resources/views/job-cards/index.blade.php'
billing=root/'resources/views/job-cards/credit-correction.blade.php'
old={p:p.read_bytes() for p in (service,ctl,register,billing)}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
marker='AM_PAID_PARTIAL_RETURN_JC_V1'
if all(marker in s for s in src.values()):print('PAID_RETURN_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in src.values())
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:120]
 return s.replace(a,b,1)
s=once(src[service],"int $actorId,string $actorName): array","int $actorId,string $actorName,bool $checkOnly=false): array")
s=once(s,"function()use($jobId,$invoiceId,$reason,$creditDate,$actorId,$actorName){","function()use($jobId,$invoiceId,$reason,$creditDate,$actorId,$actorName,$checkOnly){")
s=once(s,"strtolower(trim((string)$inv->status))!=='paid' ||","!in_array(strtolower(trim((string)$inv->status)),['paid','part_paid'],true) ||")
s=once(s,"self::fail('Invoice and Job Card must be linked and fully paid before transfer.');","self::fail('Invoice and Job Card must be linked and paid or part-paid before transfer.');")
s=once(s,"""            if($gross<=0||self::money($inv->paid_amount)!==$gross ||
              self::money($inv->paid_total)!==$gross ||
              self::money($inv->balance_due)!==0 || self::money($inv->balance_total)!==0)""",r"""            // AM_PAID_PARTIAL_RETURN_JC_V1: credit the FULL invoice, transfer ONLY paid funds.
            $paid=self::money($inv->paid_amount);
            $status=strtolower(trim((string)$inv->status));
            if($gross<=0||$paid<=0||$paid>$gross||
              self::money($inv->paid_total)!==$paid ||
              self::money($inv->balance_due)!==$gross-$paid ||
              self::money($inv->balance_total)!==$gross-$paid ||
              ($status==='paid' && $paid!==$gross) ||
              ($status==='part_paid' && $paid>=$gross))""")
s=once(s,"Only one full Money Receipt allocation supported. Use Finance review for split/multiple receipts.","Only one wholly allocated Money Receipt is supported. Split/multiple receipts require Finance review.")
for a in ["self::money($receipt->total_amount)!==$gross","self::money($receipt->allocated_amount)!==$gross","self::money($alloc->amount)!==$gross","self::money($cr->credit)!==$gross"]:
 s=once(s,a,a.replace('$gross','$paid'))
s=once(s,"Receipt/allocation does not match original full payment.","Receipt/allocation does not reconcile with the amount received.")
s=once(s,"            $snapshot=[",r"""            if($creditDate!==now('Asia/Kolkata')->toDateString())
                self::fail('Paid/part-paid correction must use today as the Credit Note date so the allocation transfer and credit posting share one date.');
            if(substr((string)$inv->invoice_date,0,10)>$creditDate)
                self::fail('Credit Note cannot precede original invoice date.');
            if($checkOnly)return ['eligible'=>true,'advance_amount'=>$paid/100,'invoice_amount'=>$gross/100];
            $snapshot=[""")
s=once(s,"'ADVANCE_TRANSFER_OUT',$receipt->receipt_no,(int)$receipt->id,$gross,0,","'ADVANCE_TRANSFER_OUT',$receipt->receipt_no,(int)$receipt->id,$paid,0,")
s=once(s,"'amount'=>$gross/100,'remaining_amount'=>$gross/100,","'amount'=>$paid/100,'remaining_amount'=>$paid/100,")
s=once(s,"'CUSTOMER_ADVANCE',$advanceRef,$advanceId,0,$gross,","'CUSTOMER_ADVANCE',$advanceRef,$advanceId,0,$paid,")
s=once(s,"'advance_amount'=>$gross/100,'job_status'=>'closed'","'advance_amount'=>$paid/100,'job_status'=>'closed'")
s=once(s,"->where('remaining_amount',$gross/100)->count()!==1)","->where('remaining_amount',$paid/100)->count()!==1)")
s=once(s,"'advance_id'=>$advanceId,'advance_amount'=>$gross/100];","'advance_id'=>$advanceId,'advance_amount'=>$paid/100];")
# Ensure receipt ledger is specifically tied to the same invoice and payment;
# verify an old invoice's complete net and receipt cash history stay intact.
s=once(s,"            $linked=DB::table('customer_ledger')->where('invoice_id',$invoiceId)->get();",r"""            $receiptAfter=DB::table('customer_payments')->where('id',$receipt->id)->first();
            $expectedReceipt=(array)$receipt;
            $expectedReceipt['allocated_amount']=$receiptAfter->allocated_amount;
            // Database-managed updated_at may legitimately change on allocation update.
            unset($expectedReceipt['updated_at']);
            $actualReceipt=(array)$receiptAfter;unset($actualReceipt['updated_at']);
            if($actualReceipt!==$expectedReceipt || self::money($receiptAfter->allocated_amount)!==0)
                throw new \RuntimeException('Receipt changed beyond allocation release; transaction rolled back.');
            $linked=DB::table('customer_ledger')->where('invoice_id',$invoiceId)->get();""")
c=once(src[ctl],"        DB::transaction(function () use ($request,$job,$invoice,$input): void {","        // AM_PAID_PARTIAL_RETURN_JC_V1: one outer transaction for credit, advance and WIP.\n        DB::transaction(function () use ($request,$job,$invoice,$input,$actor): void {")
c=once(c,"                strtolower((string)$card->status)!=='invoiced' ||\n                strtolower((string)$inv->status)!=='issued') {","                strtolower((string)$card->status)!=='invoiced' ||\n                !in_array(strtolower((string)$inv->status),['issued','paid','part_paid'],true)) {")
c=once(c,"Only an ISSUED, unpaid, linked invoice may use this single-step Return to JC.","Only a linked issued, paid or part-paid invoice may use Return to JC.")
c=once(c,"            if (abs((float)$inv->paid_amount)>0.009 ||",r"""            $paid=in_array(strtolower((string)$inv->status),['paid','part_paid'],true);
            if($paid){
                $request->validate(['confirmed_advance'=>['required','accepted']]);
                \App\Services\PaidInvoiceAdvanceService::transfer(
                    $job,$invoice,$input['reason'],$input['credit_date'],(int)$actor->id,(string)($actor->name??'Admin'));
            }else{
            if (abs((float)$inv->paid_amount)>0.009 ||""")
c=once(c,"            app(AdminInvoiceCreditNoteController::class)->post($request,$job,$invoice);\n            app(AdminJobCardLifecyclePageController::class)->reopenClosed($request,$job);","            app(AdminInvoiceCreditNoteController::class)->post($request,$job,$invoice);\n            }\n            app(AdminJobCardLifecyclePageController::class)->reopenClosed($request,$job);")
c=once(c,"'Edit Parts/Labour, then re-close and issue a NEW invoice.'","'Any eligible received amount is preserved as customer advance. Edit Parts/Labour/OSL, then re-close and issue a NEW invoice.'")
r=once(src[register],"""data-post="{{ $am62CanReview && !($r->am62_payment_linked??false) && strtolower((string)$am62Inv->status)==='issued' ? route('erp.job-cards.return-to-jc.unpaid',[$r->id,$am62Inv->id]) : '' }}""" ,r"""data-post="{{ $am62CanReview && ((!($r->am62_payment_linked??false) && strtolower((string)$am62Inv->status)==='issued') || in_array(strtolower((string)$am62Inv->status),['paid','part_paid'],true)) ? route('erp.job-cards.return-to-jc.unpaid',[$r->id,$am62Inv->id]) : '' }}""" )
r=once(r,'<label class="am62-ack"><input type="checkbox" name="confirmed_finance" required value="1"><span>I have verified the original invoice/payment status and understand that this will issue a Full Credit Note. Required GST/e-Invoice reporting will be handled separately.</span></label>',r"""{{-- AM_PAID_PARTIAL_RETURN_JC_V1 --}}
       <label class="am62-ack"><input type="checkbox" name="confirmed_finance" required value="1"><span>I have verified the invoice and understand a Full Credit Note will be posted. Required GST/e-Invoice reporting will be handled separately.</span></label>
       <label class="am62-ack"><input type="checkbox" name="confirmed_advance" required value="1"><span>If payment was received, transfer only the reconciled receipt allocation to customer advance; keep the original receipt. Split/multiple or mismatched receipts remain blocked.</span></label>""")
r=r.replace("Payment-linked invoice cannot be automatically reversed until Money Receipt allocation reconciliation is supported.","Invoice status or allocation requires Finance review. No financial change has been made.")
v=once(src[billing],"  $am63Wip=in_array",r"""  // AM_PAID_PARTIAL_RETURN_JC_V1: final eligibility is checked under lock by service.
  $am63CanPaidReturn=$am63Active && $am63JobStatus==='invoiced' &&
      in_array($am63InvoiceStatus,['paid','part_paid'],true) &&
      (int)($card->invoice_id??0)===(int)$am63Active->id &&
      !$notes->contains(fn($n)=>(int)$n->invoice_id===(int)$am63Active->id);
  $am63CanReturn=$am63CanReturn || $am63CanPaidReturn;
  $am63Wip=in_array""")
v=once(v,"       @if($am63HasReceipt)\n       <div class=\"am63-callout\">","""       @if($am63CanPaidReturn)
       <div class="am63-callout info"><b>Paid / Part-paid correction</b><div>Full Credit Note, transfer the reconciled amount received to customer advance, and reopen this Job Card to WIP in one transaction. Original receipt stays posted. Split/multiple receipts or mismatched allocations are blocked by Finance validation.</div></div>
       <button class="am63-btn red" type="button" data-am63-open>↩ RETURN TO JC — ONE ACTION</button>
       @elseif($am63HasReceipt)
       <div class="am63-callout">""")
v=once(v," · No linked receipt detected</div>"," · {{ $am63CanPaidReturn?'Received amount: ₹'.number_format((float)$am63Active->paid_amount,2):'No linked receipt detected' }}</div>")
v=once(v,"<span>I verified the invoice has no receipt/payment allocation. I understand this issues a Full Credit Note and restores the same JC to WIP. Any statutory GST/e-invoice reporting must be handled separately.</span>","<span>I verified invoice and payment details. This issues a Full Credit Note and restores the same JC to WIP. Any statutory GST/e-invoice reporting must be handled separately.</span>")
v=once(v,'      <div class="am63-actions">\n        <button type="submit" class="am63-btn red" id="am63-commit-return">',r"""       @if($am63CanPaidReturn)
       <label class="am63-consent"><input type="checkbox" name="confirmed_advance" value="1" required><span>Preserve the Money Receipt and move only the received amount to customer advance. No cash refund will be made.</span></label>
       @endif
       <div class="am63-actions">
         <button type="submit" class="am63-btn red" id="am63-commit-return">""")
v=v.replace("Paid/part-paid Return workflow is still pending.","Complex or inconsistent receipt allocations require Finance review.").replace("Only an INVOICED JC linked to a financially verified, unpaid ISSUED invoice may use automatic Return.","Only an INVOICED JC linked to an eligible financially reconciled invoice may use automatic Return.").replace("full CN for eligible unpaid invoice","full CN for eligible invoice; received money transferred to advance")
candidate={service:s,ctl:c,register:r,billing:v}
with tempfile.TemporaryDirectory() as d:
 for p,data in candidate.items():
  t=Path(d)/p.name;t.write_bytes(data.encode('utf8','surrogateescape'))
  if p.suffix=='.php' and p.name.endswith('.blade.php'):
   compiled=Path(d)/(p.name+'.compiled.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('PAID_RETURN_PREFLIGHT_PASS')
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
try:
 for p,data in candidate.items():write(p,data.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 # Fail closed: restore previous code if finance regression tests do not pass.
 subprocess.run(['php',str(Path(__file__).with_name('verify.php'))],cwd=root,check=True)
 for p,data in candidate.items():assert p.read_bytes()==data.encode('utf8','surrogateescape')
except BaseException:
 for p,b in old.items():write(p,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('PAID_RETURN_DEPLOY_ROLLED_BACK')
 raise
print('PAID_RETURN_INSTALLED_TESTED_NO_REAL_DATA_WRITES')

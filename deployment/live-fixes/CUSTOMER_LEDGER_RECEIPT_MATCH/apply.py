#!/usr/bin/env python3
"""Add receipt links to Customer Ledger and effective invoice references to receipt detail.
Reuse existing reconciliation POST; never alter original receipt or financial records."""
from pathlib import Path
import sys,os,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
customer=root/'resources/views/admin/native/customer-detail.blade.php'
receipt=root/'resources/views/money-receipts/show.blade.php'
ctl=root/'app/Http/Controllers/Web/AdminMoneyReceiptController.php'
old={p:p.read_bytes() for p in (customer,receipt,ctl)}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
marker='AM_CUSTOMER_LEDGER_RECEIPT_MATCH_V1'
if all(marker in s for s in src.values()):
 print('LEDGER_RECEIPT_LINK_ALREADY_INSTALLED')
 if mode=='apply':subprocess.run(['php',str(Path(__file__).with_name('verify.php'))],cwd=root,check=True)
 sys.exit(0)
assert not any(marker in s for s in src.values())
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:130]
 return s.replace(a,b,1)
# One batched query, scoped to the displayed customer. No reference-number guessing.
v=once(src[customer],'<details style="margin-top:10px"><summary><b>Customer Account Statement',r"""{{-- AM_CUSTOMER_LEDGER_RECEIPT_MATCH_V1 --}}
    @php
      $amLedgerReceiptIds=$ledgerEntries->map(fn($e)=>(int)($e->payment_id??0))->filter()->unique()->values();
      $amLedgerReceipts=\Illuminate\Support\Facades\DB::table('customer_payments')->where('customer_id',$customer->id)
          ->whereIn('id',$amLedgerReceiptIds)->get(['id','receipt_no','reference_kind','invoice_id','total_amount','allocated_amount','payment_status','reversed_at'])->keyBy('id');
    @endphp
    <details open style="margin-top:10px"><summary><b>Customer Account Statement""")
v=once(v,"<td>{{ $e->reference_no ?: '—' }}</td><td>{{ $e->narration ?: $e->note }}</td>",r"""<td>
        @php $amLedgerReceipt=$amLedgerReceipts->get((int)($e->payment_id??0)); @endphp
        @if($amLedgerReceipt && str_starts_with((string)$amLedgerReceipt->receipt_no,'RCPT-'))
          <a href="{{ route('erp.money-receipts.show',$amLedgerReceipt->id) }}" style="color:#175789;font-weight:700;text-decoration:underline">{{ $e->reference_no ?: $amLedgerReceipt->receipt_no }}</a>
          @if($e->reference_type==='PAYMENT' && $amLedgerReceipt->payment_status==='posted' && !$amLedgerReceipt->reversed_at && !$amLedgerReceipt->invoice_id && in_array($amLedgerReceipt->reference_kind,['new_reference','on_account'],true))
            <div style="margin-top:4px">
              <a href="{{ route('erp.money-receipts.reconcile',$amLedgerReceipt->id) }}" style="display:inline-flex;padding:4px 7px;border:1px solid #c4d9e8;background:#f0f7fc;border-radius:5px;color:#164c77;font-size:11px;font-weight:700;text-decoration:none;white-space:nowrap">{{ (float)$amLedgerReceipt->total_amount>(float)$amLedgerReceipt->allocated_amount?'Against Reference':'Match History' }}</a>
              @if((float)$amLedgerReceipt->total_amount>(float)$amLedgerReceipt->allocated_amount)
                <div style="font-size:10px;color:#26704b;margin-top:3px">Available ₹{{ number_format((float)$amLedgerReceipt->total_amount-(float)$amLedgerReceipt->allocated_amount,2) }}</div>
              @endif
            </div>
          @endif
        @else {{ $e->reference_no ?: '—' }} @endif
      </td><td>{{ $e->narration ?: $e->note }}</td>""")
c=once(src[ctl],"        return view('money-receipts.show',$this->receipt($receipt));",r"""        // AM_CUSTOMER_LEDGER_RECEIPT_MATCH_V1: actual active allocations, not original receipt reference.
        $data=$this->receipt($receipt);
        $data['currentAllocations']=DB::table('customer_payment_allocations as a')
            ->join('invoices as i','i.id','=','a.invoice_id')
            ->where('a.payment_id',$receipt)->where('a.status','posted')->whereNull('a.reversed_at')
            ->where('i.customer_id',$data['receipt']->customer_id)
            ->orderBy('a.id')->get(['a.id','a.amount','a.created_at','i.id as invoice_id','i.invoice_no','i.status as invoice_status','i.balance_due']);
        return view('money-receipts.show',$data);""")
s=src[receipt]
assert 'AM_MONEY_RECEIPT_MATCH_V1' in s
s=once(s,"?'Match Invoice':'Match History'","?'Against Reference / Match Invoice':'Match History'")
s=once(s,'<span>Receipt Type</span>','<span>Original Receipt Type</span>')
s=once(s,'<span>Against Invoice</span>','<span>Original Invoice Reference</span>')
s=once(s,' <div class="card">\n  <h2>Payment Details</h2>',r""" {{-- AM_CUSTOMER_LEDGER_RECEIPT_MATCH_V1 --}}
 <div class="card">
  <h2>Current Against Reference Allocations</h2>
  <p>Original receipt reference is retained for audit. Current posted allocations determine bill-wise outstanding.</p>
  @php $amActiveAllocations=$currentAllocations??collect(); @endphp
  <div style="overflow-x:auto">
   <table style="width:100%;border-collapse:collapse;font-size:12px">
    <thead><tr style="background:#173e68;color:#fff">
      <th style="text-align:left;padding:9px">Invoice</th><th style="text-align:left;padding:9px">Allocation Date</th><th style="text-align:right;padding:9px">Allocated ₹</th><th style="text-align:right;padding:9px">Bill Outstanding ₹</th><th style="text-align:left;padding:9px">Invoice Status</th>
    </tr></thead>
    <tbody>
     @forelse($amActiveAllocations as $a)
      <tr style="border-bottom:1px solid #dce6ef">
       <td style="padding:9px"><a href="{{ route('erp.invoices.show',$a->invoice_id) }}">{{ $a->invoice_no }}</a></td>
       <td style="padding:9px">{{ $a->created_at }}</td><td style="text-align:right;padding:9px">{{ number_format((float)$a->amount,2) }}</td>
       <td style="text-align:right;padding:9px">{{ number_format((float)$a->balance_due,2) }}</td><td style="padding:9px">{{ strtoupper((string)$a->invoice_status) }}</td>
      </tr>
     @empty <tr><td colspan="5" style="padding:10px">No current invoice allocation.</td></tr> @endforelse
    </tbody>
   </table>
  </div>
  @if($receipt->payment_status==='posted' && !$receipt->reversed_at && !$receipt->invoice_id && in_array($receipt->reference_kind,['new_reference','on_account'],true) && (float)$receipt->total_amount>(float)$receipt->allocated_amount)
   <a class="action" style="margin-top:10px" href="{{ route('erp.money-receipts.reconcile',$receipt->id) }}">Against Reference / Match Invoice</a>
  @endif
 </div>
 <div class="card">
  <h2>Payment Details</h2>""")
candidate={customer:v,receipt:s,ctl:c}
with tempfile.TemporaryDirectory() as d:
 for i,(p,s) in enumerate(candidate.items()):
  t=Path(d)/(str(i)+'-'+p.name);t.write_bytes(s.encode('utf8','surrogateescape'))
  if p.name.endswith('.blade.php'):
   compiled=Path(d)/(str(i)+'.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('LEDGER_RECEIPT_LINK_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent))
for p in old:shutil.copy2(p,backup/p.name)
def write(p,b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,s in candidate.items():write(p,s.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(Path(__file__).with_name('verify.php'))],cwd=root,check=True)
except BaseException:
 for p,b in old.items():write(p,b)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('LEDGER_RECEIPT_LINK_ROLLED_BACK');raise
print('LEDGER_RECEIPT_LINK_INSTALLED_NO_FINANCIAL_WRITES')

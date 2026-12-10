#!/usr/bin/env python3
"""Install existing receipt reconciliation with rollback on verification failure."""
from pathlib import Path
import os,sys,tempfile,subprocess,shutil
mode,root=sys.argv[1],Path(sys.argv[2]).resolve()
assert mode in ('check','apply') and root.name=='assam-erp-staging' and (root/'artisan').is_file()
here=Path(__file__).resolve().parent
routes=root/'routes/web.php'
index=root/'resources/views/money-receipts/index.blade.php'
show=root/'resources/views/money-receipts/show.blade.php'
void=root/'app/Http/Controllers/Web/AdminMoneyReceiptVoidController.php'
ctl=root/'app/Http/Controllers/Web/AdminReceiptReconciliationController.php'
view=root/'resources/views/money-receipts/reconcile.blade.php'
old={p:p.read_bytes() for p in [routes,index,show,void]}
src={p:b.decode('utf8','surrogateescape') for p,b in old.items()}
marker='AM_MONEY_RECEIPT_MATCH_V1'
if all(marker in s for s in src.values()) and ctl.is_file() and view.is_file():
 print('RECEIPT_MATCH_ALREADY_INSTALLED');sys.exit(0)
assert not any(marker in s for s in src.values()) and not ctl.exists() and not view.exists()
def once(s,a,b):
 assert s.count(a)==1,'Source drift: '+a[:110]
 return s.replace(a,b,1)
r=once(src[routes],"    // P58_NATIVE_MONEY_RECEIPTS: Customer Collections / Against Invoice / New Reference / On Account.",r"""    // AM_MONEY_RECEIPT_MATCH_V1: existing Admin route group and controller authorization.
    Route::get('/money-receipts/{receipt}/reconcile',[\App\Http\Controllers\Web\AdminReceiptReconciliationController::class,'show'])->whereNumber('receipt')->name('erp.money-receipts.reconcile');
    Route::post('/money-receipts/{receipt}/reconcile',[\App\Http\Controllers\Web\AdminReceiptReconciliationController::class,'post'])->whereNumber('receipt')->name('erp.money-receipts.reconcile.post');
    // P58_NATIVE_MONEY_RECEIPTS: Customer Collections / Against Invoice / New Reference / On Account.""")
i=once(src[index],'''     <a class="btn58 alt" href="{{ route('erp.money-receipts.show',$p->id) }}">Open</a>''',r'''     <a class="btn58 alt" href="{{ route('erp.money-receipts.show',$p->id) }}">Open</a>
     {{-- AM_MONEY_RECEIPT_MATCH_V1 --}}
     @if(strtolower((string)$p->payment_status)==='posted' && !$p->reversed_at && !$p->invoice_id && in_array($p->reference_kind,['new_reference','on_account'],true))
       <a class="btn58 alt" href="{{ route('erp.money-receipts.reconcile',$p->id) }}">{{ (float)$p->total_amount>(float)$p->allocated_amount?'Match Invoice':'Match History' }}</a>
     @endif''')
i=once(i,"@if(strtolower((string)$p->payment_status)==='posted' && !$p->reversed_at)\n     <form","@if(strtolower((string)$p->payment_status)==='posted' && !$p->reversed_at && ($p->invoice_id || (float)$p->allocated_amount<=0))\n     <form")
i=once(i,'<td class="num">₹{{ number_format((float)($p->allocated_amount??0),2) }}</td>',r'''<td class="num">₹{{ number_format((float)($p->allocated_amount??0),2) }}
       @if(!$p->reversed_at && (float)$p->total_amount>(float)$p->allocated_amount)<div class="ref" style="color:#167044">Available ₹{{ number_format((float)$p->total_amount-(float)$p->allocated_amount,2) }}</div>@endif
      </td>''')
i=i.replace('min-width:366px;white-space:nowrap','min-width:430px;white-space:nowrap')
s=once(src[show],'''     {{-- AM250_RECEIPT_VOID_UI: only available while posted. --}}''',r'''     {{-- AM_MONEY_RECEIPT_MATCH_V1 --}}
     @if(!$receipt->reversed_at && strtolower((string)$receipt->payment_status)==='posted' && !$receipt->invoice_id && in_array($receipt->reference_kind,['new_reference','on_account'],true))
      <a class="action alt" href="{{ route('erp.money-receipts.reconcile',$receipt->id) }}">{{ (float)$receipt->total_amount>(float)$receipt->allocated_amount?'Match Invoice':'Match History' }}</a>
     @endif
     {{-- AM250_RECEIPT_VOID_UI: only available while posted. --}}''')
s=once(s,"@if(strtolower((string)$receipt->payment_status)==='posted' && !$receipt->reversed_at)\n     <form","@if(strtolower((string)$receipt->payment_status)==='posted' && !$receipt->reversed_at && ($receipt->invoice_id || (float)$receipt->allocated_amount<=0))\n     <form")
s=once(s,"    @else — @endif\n  </strong></div>",r"""    @elseif((float)$allocation>0 && in_array($receipt->reference_kind,['new_reference','on_account'],true)) <a href="{{ route('erp.money-receipts.reconcile',$receipt->id) }}">View matched invoices</a>
    @else — @endif
  </strong></div>""")
v=once(src[void],"            $value = $this->cents($p->total_amount);",r"""            // AM_MONEY_RECEIPT_MATCH_V1: preserve matched journals; no ordinary void.
            if(DB::table('customer_ledger')->where('payment_id',$receipt)->where('reference_type','RECEIPT_MATCH_OUT')->exists())
                $this->stop('Receipt has later invoice matches. Finance must reverse matching allocations before voiding; original receipt has not changed.');
            $value = $this->cents($p->total_amount);""")
candidate={routes:r,index:i,show:s,void:v,ctl:(here/ctl.name).read_text(),view:(here/view.name).read_text()}
with tempfile.TemporaryDirectory() as d:
 for n,(p,data) in enumerate(candidate.items()):
  t=Path(d)/(str(n)+'-'+p.name);t.write_bytes(data.encode('utf8','surrogateescape'))
  if p.name.endswith('.blade.php'):
   compiled=Path(d)/(str(n)+'.compiled.php')
   code=r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));"
   subprocess.run(['php','-r',code,str(t),str(compiled)],cwd=root,check=True);t=compiled
  subprocess.run(['php','-l',str(t)],cwd=root,check=True)
print('RECEIPT_MATCH_PREFLIGHT_PASS')
if mode=='check':sys.exit(0)
parent=root/'storage/app/am-backups';parent.mkdir(parents=True,exist_ok=True)
backup=Path(tempfile.mkdtemp(prefix=marker+'-',dir=parent))
for n,p in enumerate(old):shutil.copy2(p,backup/(str(n)+'-'+p.name))
def write(p,b):
 fd,tmp=tempfile.mkstemp(dir=p.parent)
 try:
  with os.fdopen(fd,'wb') as f:f.write(b)
  os.chmod(tmp,p.stat().st_mode&0o777 if p.exists() else 0o644);os.replace(tmp,p)
 finally:
  if os.path.exists(tmp):os.unlink(tmp)
try:
 for p,data in candidate.items():write(p,data.encode('utf8','surrogateescape'))
 subprocess.run(['php','artisan','route:clear'],cwd=root,check=True)
 subprocess.run(['php','artisan','view:clear'],cwd=root,check=True)
 subprocess.run(['php',str(here/'verify.php')],cwd=root,check=True)
 for p,data in candidate.items():assert p.read_bytes()==data.encode('utf8','surrogateescape')
except BaseException:
 for p,b in old.items():write(p,b)
 ctl.unlink(missing_ok=True);view.unlink(missing_ok=True)
 subprocess.run(['php','artisan','route:clear'],cwd=root)
 subprocess.run(['php','artisan','view:clear'],cwd=root)
 print('RECEIPT_MATCH_DEPLOY_ROLLED_BACK')
 raise
print('RECEIPT_MATCH_INSTALLED_TESTED_NO_REAL_FINANCIAL_WRITES')

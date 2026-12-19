#!/usr/bin/env python3
"""Staging-only GRN notes UI and read-only vendor copy."""
from pathlib import Path
import sys, tempfile, subprocess, shutil, os
root=Path(sys.argv[1]).resolve()
if root.name!='assam-erp-staging' or not (root/'artisan').is_file():raise SystemExit('STOP wrong root')
here=Path(__file__).resolve().parent
C='app/Http/Controllers/Web/AdminProcurementGrnController.php';R='routes/web.php'
D='resources/views/procurement/'
paths=[C,R,D+'receive.blade.php',D+'grn-edit.blade.php',D+'grn-show.blade.php',D+'index.blade.php',D+'grn-print.blade.php']
old={p:(root/p).read_text() if (root/p).exists() else None for p in paths}
if old[paths[-1]] is not None:raise RuntimeError('STOP existing print view')
def once(s,a,b):
    if s.count(a)!=1:raise RuntimeError('STOP source anchor '+a[:100])
    return s.replace(a,b,1)
new=dict(old)
method=r"""    // Vendor copy: existing GRN, no inventory or finance posting.
    public function printReceipt(Request $request,int $grn): View
    {
        $this->admin($request);
        $receipt=DB::table('am260_grns as g')
            ->join('workshop_vendors as v','v.id','=','g.vendor_id')
            ->leftJoin('am260_purchase_orders as po','po.id','=','g.po_id')
            ->leftJoin('job_cards as jc','jc.id','=','g.job_card_id')
            ->where('g.id',$grn)
            ->select(['g.*','v.vendor_name','v.address as vendor_address',
                'v.gstin as vendor_gstin','v.mobile as vendor_mobile',
                'po.po_no','jc.job_no','jc.vehicle_reg_no'])->first();
        abort_unless($receipt,404,'GRN not found.');
        $lines=DB::table('am260_grn_lines as l')
            ->join('parts_master as p','p.id','=','l.part_master_id')
            ->where('l.grn_id',$grn)->orderBy('l.id')
            ->get(['l.qty_received','l.qty_billed','p.part_code','p.part_name','p.unit']);
        return view('procurement.grn-print',compact('receipt','lines'));
    }

"""
anchor="    public function showReceipt(Request $request,int $grn): View"
new[C]=once(old[C],anchor,method+anchor)
anchor=r"    Route::get('/procurement/grn/{grn}', [\App\Http\Controllers\Web\AdminProcurementGrnController::class,'showReceipt'])->name('erp.procurement.grn.show');"
new[R]=once(old[R],anchor,anchor+"\n"+r"    Route::get('/procurement/grn/{grn}/print', [\App\Http\Controllers\Web\AdminProcurementGrnController::class,'printReceipt'])->whereNumber('grn')->name('erp.procurement.grn.print');")
new[paths[2]]=once(old[paths[2]],'<label>Remarks <input name="notes" maxlength="1200" placeholder="Delivered by / vehicle / condition"></label>',
'''<label style="grid-column:1 / -1">Narration / Remarks
          <textarea name="notes" maxlength="1200" rows="3" style="display:block;width:100%;box-sizing:border-box;padding:8px;border:1px solid #bfd1df;border-radius:6px;font:inherit;resize:vertical" placeholder="Delivery details, condition or instructions for supplier bill">{{ old('notes') }}</textarea>
        </label>''')
new[paths[3]]=once(old[paths[3]],'Remarks / Delivery Notes','Narration / Delivery Notes')
new[paths[4]]=once(old[paths[4]],'''<div class="actions"><a class="btn main" href="{{ route('erp.procurement.grn.edit',['grn'=>$receipt->id]) }}">Edit Complete GRN · Vendor / JC / Challan / Dates / Items</a></div>''',
'''<div class="actions"><a class="btn main" href="{{ route('erp.procurement.grn.edit',['grn'=>$receipt->id]) }}">Edit Complete GRN · Vendor / JC / Challan / Dates / Items</a>
       <a class="btn main" href="{{ route('erp.procurement.grn.print',['grn'=>$receipt->id]) }}" target="_blank" rel="noopener">Print / PDF · Vendor Bill Request</a></div>
     <div style="margin:10px 0;padding:10px;border:1px solid #c4d9e7;border-radius:6px"><strong>Narration / Remarks</strong><div style="white-space:pre-wrap;overflow-wrap:anywhere">{{ trim((string)$receipt->notes) ?: '—' }}</div></div>''')
new[paths[5]]=once(old[paths[5]],'''<a class="link" href="{{ route('erp.procurement.grn.edit',['grn'=>$g->id]) }}">Edit GRN Items</a></td>''',
'''<a class="link" href="{{ route('erp.procurement.grn.edit',['grn'=>$g->id]) }}">Edit GRN Items</a> ·
           <a class="link" href="{{ route('erp.procurement.grn.print',['grn'=>$g->id]) }}" target="_blank" rel="noopener">Print / PDF</a></td>''')
new[paths[6]]=(here/'grn-print.blade.php').read_text()
def run(args):
    return subprocess.check_output(args,cwd=root,text=True,timeout=120)
def write(p,s):
    dest=root/p
    with tempfile.NamedTemporaryFile(mode='w',dir=dest.parent,delete=False) as f:
        f.write(s);tmp=Path(f.name)
    os.chmod(tmp,(dest.stat().st_mode & 0o777) if dest.exists() else 0o644);os.replace(tmp,dest)
with tempfile.TemporaryDirectory() as t:
    d=Path(t)
    for i,(p,s) in enumerate(new.items()):
        f=d/(str(i)+'.php');f.write_text(s)
        if p.endswith('.blade.php'):
            compiled=d/'compiled.php'
            run(['php','-r',r"require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],$app->make('blade.compiler')->compileString(file_get_contents($argv[1])));",str(f),str(compiled)])
            f=compiled
        run(['php','-l',str(f)])
    print('GRN_NARRATION_PRINT_PREFLIGHT_PASS',flush=True)
    backup=Path(tempfile.mkdtemp(prefix='grn-narration-print-',dir=root/'storage/app'))
    for p,s in old.items():
        if ((root/p).read_text() if (root/p).exists() else None)!=s:raise RuntimeError('STOP concurrent edit')
        if s is not None:
            f=backup/p;f.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/p,f)
    try:
        for p,s in new.items():write(p,s)
        run(['php','artisan','route:clear']);run(['php','artisan','view:clear'])
        print(run(['php',str(here/'verify.php')]),flush=True)
    except Exception:
        for p,s in old.items():
            if s is None:(root/p).unlink(missing_ok=True)
            else:write(p,s)
        run(['php','artisan','route:clear']);run(['php','artisan','view:clear'])
        print('GRN_NARRATION_PRINT_ROLLBACK',flush=True);raise
    print('GRN_NARRATION_PRINT_STAGING_PASS; NO_DB_WRITES',flush=True)

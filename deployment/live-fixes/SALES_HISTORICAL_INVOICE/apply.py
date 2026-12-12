#!/usr/bin/env python3
"""Recover read-only historical invoice header for reversed, detached invoices."""
import argparse,pathlib,subprocess,tempfile,os,shutil
p=argparse.ArgumentParser();p.add_argument("root",type=pathlib.Path);p.add_argument("--apply",action="store_true");a=p.parse_args()
root=a.root.resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP wrong root")
c=root/"app/Http/Controllers/Web/AdminJobCardLifecyclePageController.php"
v=root/"resources/views/invoices/historical-record.blade.php"
original=c.read_bytes()
src=original.decode("utf8","surrogateescape")
if v.exists() or "AM_HISTORICAL_INVOICE_RECORD_20261212" in src:raise SystemExit("STOP existing or partial patch")
def once(s,old,new):
    if s.count(old)!=1:raise SystemExit("STOP source mismatch: "+old[:85])
    return s.replace(old,new,1)
for view in ("show","print"):
    anchor="        return view('invoices."+view+"',$this->invoiceData($invoice));"
    src=once(src,anchor,"        if ($historical=$this->historicalDetachedInvoice($invoice)) {\n            return view('invoices.historical-record',$historical);\n        }\n"+anchor)
anchor="    private function invoiceData(int $invoice): array"
helper=r"""    // AM_HISTORICAL_INVOICE_RECORD_20261212: only called after existing admin guard.
    // Do not use mutable job card line items as original invoice history.
    private function historicalDetachedInvoice(int $invoice): ?array
    {
        $inv=DB::table('invoices')->where('id',$invoice)->first();
        if(!$inv || strtolower(trim((string)$inv->status))!=='reversed') return null;
        if(!empty($inv->job_card_id) && DB::table('job_cards')->where('id',$inv->job_card_id)->exists()) return null;
        $originalJob=null;
        if(!empty($inv->original_job_card_id)){
            $originalJob=DB::table('job_cards')->where('id',$inv->original_job_card_id)->first();
        }
        $snapshot=null;
        if(Schema::hasTable('invoice_credit_notes')){
            $note=DB::table('invoice_credit_notes')->where('invoice_id',$invoice)->orderByDesc('id')->first();
            if($note){
                $decoded=json_decode((string)$note->original_snapshot,true);
                if(is_array($decoded) && isset($decoded['parts'],$decoded['labour']) && is_array($decoded['parts']) && is_array($decoded['labour'])) $snapshot=$decoded;
            }
        }
        return compact('inv','originalJob','snapshot');
    }

"""
src=once(src,anchor,helper+anchor)
updated=src.encode("utf8","surrogateescape")
blade=r"""<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $inv->invoice_no }} — Historical Invoice Record</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f1f5fa;color:#16324f;font:14px Arial,sans-serif}header{background:#102e56;color:white;padding:16px 24px;font-weight:bold}main{max-width:950px;margin:24px auto;padding:0 16px}.panel{background:white;border:1px solid #d5e0eb;border-radius:9px;padding:20px;margin-bottom:12px}h1{font-size:23px;margin:0 0 8px}h2{font-size:16px;margin:0 0 12px}.status{color:#945b0a;font-weight:bold}.notice{background:#fff7e6;border:1px solid #e2c78c;padding:12px;border-radius:6px;line-height:1.55}nav{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:15px}nav a{color:#174c7e;border:1px solid #b9cbe0;background:white;padding:8px 12px;border-radius:5px;text-decoration:none}dl{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:0}dt{color:#546b82;font-size:12px;margin-bottom:4px}dd{margin:0;font-weight:bold}table{border-collapse:collapse;width:100%}th,td{padding:9px;border-bottom:1px solid #dce5ee;text-align:left}th{background:#f2f6fb}small{color:#546b82} @media print{nav{display:none}body{background:white}main{margin:0;max-width:none}} @media(max-width:550px){dl{grid-template-columns:1fr}}
</style></head><body><header>ASSAM MOTORS · WORKSHOP FINANCE</header><main>
<nav><a href="{{ route('erp.sales-register.index') }}">← Sales Register</a>
@if($originalJob)<a href="{{ route('erp.job-cards.show',$originalJob->id) }}">Original Job Card (current record)</a>@endif
</nav>
<section class="panel"><h1>{{ $inv->invoice_no }}</h1><p class="status">REVERSED · Historical invoice record · Read only</p>
<p class="notice">This is an archived accounting record, not a valid tax invoice for payment or reissue. @if(!$snapshot) Original item-level snapshot is unavailable. Only stored invoice amounts are shown; current Job Card items are not substituted. @else Original item details below are taken from the saved reversal snapshot. @endif</p>
<dl><div><dt>Invoice date</dt><dd>{{ $inv->invoice_date ?? '—' }}</dd></div>
<div><dt>Customer</dt><dd>{{ $inv->customer_name ?? '—' }}</dd></div>
<div><dt>Vehicle registration</dt><dd>{{ $inv->vehicle_reg_no ?? '—' }}</dd></div>
<div><dt>Original Job Card reference</dt><dd>{{ $originalJob->job_no ?? ($inv->original_job_card_id ?? '—') }}</dd></div>
<div><dt>Returned / reversed at</dt><dd>{{ $inv->returned_at ?? '—' }}</dd></div>
<div><dt>Return reason</dt><dd>{{ $inv->return_reason ?? '—' }}</dd></div></dl></section>
<section class="panel"><h2>Original saved invoice amounts</h2><table><tbody>
@foreach(['Parts total'=>'parts_total','Labour total'=>'labour_total','GST total'=>'gst_total','Round off'=>'round_off','Original grand total'=>'grand_total'] as $label=>$field)
<tr><td>{{ $label }}</td><td>{{ isset($inv->$field) ? '₹'.number_format((float)$inv->$field,2) : 'Not recorded' }}</td></tr>
@endforeach
</tbody></table><p><small>Historical values only; no outstanding or payment demand is generated here.</small></p></section>
@if($snapshot)
<section class="panel"><h2>Saved original item details</h2><table><thead><tr><th>Type</th><th>Item</th><th>Saved amount</th></tr></thead><tbody>
@foreach(['Parts'=>'parts','Labour / OSL'=>'labour'] as $label=>$key)
@foreach($snapshot[$key] as $line)
@if(is_array($line) && ($key!=='labour' || (int)($line['billing_included']??1)===1))
<tr><td>{{ $label }}</td><td>{{ $line['part_name']??$line['description']??$line['labour_name']??'Name not recorded' }}</td><td>{{ isset($line['total']) ? '₹'.number_format((float)$line['total'],2) : 'Not recorded' }}</td></tr>
@endif
@endforeach
@endforeach
</tbody></table></section>
@endif
</main></body></html>
"""
php=r"""<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=\Illuminate\Support\Facades\DB::class;
$db::statement('SET TRANSACTION READ ONLY');$db::beginTransaction();
try{
    if($argv[1]!=='current')require $argv[1];
    if($argv[2]!=='current')\Illuminate\Support\Facades\View::addLocation(dirname($argv[2]));
    $target=$db::table('invoices')->where('invoice_no','INV-2026-00005')->first();
    if(!$target || strtolower($target->status)!=='reversed')throw new RuntimeException('Historical fixture changed');
    $before=json_encode($target);
    $admin=\App\Models\ErpAuthUser::query()->where('active',1)->get()->first(fn($u)=>$u->isAdmin());
    if(!$admin)throw new RuntimeException('No authorized admin fixture');
    $controller=$app->make(\App\Http\Controllers\Web\AdminJobCardLifecyclePageController::class);
    foreach(['showInvoice','printInvoice'] as $method){
        $req=\Illuminate\Http\Request::create('/erp/invoices/'.$target->id,'GET');
        $req->setUserResolver(fn()=>$admin);
        $view=$controller->$method($req,(int)$target->id);
        if($view->name()!=='invoices.historical-record')throw new RuntimeException('Historical view not selected');
        $data=$view->getData();
        if($argv[2]==='current')$html=$view->render();
        else $html=\Illuminate\Support\Facades\Blade::render(file_get_contents($argv[2]),$data,true);
        if(!str_contains($html,'INV-2026-00005')||!str_contains($html,'26,131.50')||!str_contains($html,'REVERSED'))throw new RuntimeException('Missing original saved values');
    }
    if($before!==json_encode($db::table('invoices')->where('id',$target->id)->first()))throw new RuntimeException('Invoice changed');
    echo 'HISTORICAL_SHOW_PRINT_PASS';
}finally{$db::rollBack();}
"""
def run(args):
    r=subprocess.run(args,cwd=root,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=120)
    if r.returncode:
        # PHP exceptions may include customer data: emit only class/error category.
        print("VERIFY_FAILED",args[0],"exit",r.returncode,flush=True)
        raise RuntimeError("Verification failed")
    return r.stdout
def install(path,data):
    fd,n=tempfile.mkstemp(dir=path.parent)
    try:
        with os.fdopen(fd,"wb") as out:out.write(data)
        if path.exists():shutil.copymode(path,n)
        else:os.chmod(n,0o644)
        os.replace(n,path)
    finally:
        if os.path.exists(n):os.unlink(n)
with tempfile.TemporaryDirectory() as d:
    d=pathlib.Path(d);candidate=d/c.name;candidate.write_bytes(updated)
    (d/"invoices").mkdir()
    b=d/"invoices/historical-record.blade.php";b.write_text(blade)
    probe=d/"verify.php";probe.write_text(php)
    run(["php","-l",str(candidate)])
    # Add root containing invoices/ so Laravel can resolve candidate view.
    php=php.replace("dirname($argv[2])","dirname(dirname($argv[2]))")
    probe.write_text(php)
    if b"HISTORICAL_SHOW_PRINT_PASS" not in run(["php",str(probe),str(candidate),str(b)]):raise SystemExit("STOP preflight")
    print("HISTORICAL_INVOICE_PREFLIGHT_PASS",flush=True)
    if not a.apply:raise SystemExit(0)
    if c.read_bytes()!=original or v.exists():raise SystemExit("STOP concurrent change")
    backup=pathlib.Path(tempfile.mkdtemp(prefix="historical-invoice-",dir=root/"storage/app"));shutil.copy2(c,backup/c.name)
    try:
        install(v,blade.encode("utf8"));install(c,updated)
        run(["php","artisan","view:clear"])
        if b"HISTORICAL_SHOW_PRINT_PASS" not in run(["php",str(probe),"current","current"]):raise RuntimeError("Postcheck failed")
    except BaseException:
        install(c,original)
        if v.exists():v.unlink()
        subprocess.run(["php","artisan","view:clear"],cwd=root)
        print("ROLLBACK_RESTORED",flush=True);raise
    print("HISTORICAL_INVOICE_STAGING_PASS; NO_DATABASE_WRITES; BACKUP="+str(backup),flush=True)

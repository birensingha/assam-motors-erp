#!/usr/bin/env python3
"""Prepare release source candidates for OSL register + invoice dispatch.
Read-only check only; migration, receipt/credit-note acceptance and posting are separate gates.
"""
import pathlib,sys,tempfile,subprocess
root=pathlib.Path(sys.argv[1]).resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP staging root")
pkg=pathlib.Path(__file__).resolve().parent/"payload"
def read(rel):return (root/rel).read_text(encoding="utf8",errors="surrogateescape")
def once(s,old,new):
    if s.count(old)!=1:raise SystemExit("STOP source mismatch "+old[:80])
    return s.replace(old,new,1)
life=read("app/Http/Controllers/Web/AdminJobCardLifecyclePageController.php")
for method in ("show","print"):
    old=r"            return app(\App\Http\Controllers\Web\CounterPartsInvoiceController::class)->"+method+"($request,$invoice);"
    new=r"""            if(DB::table('direct_invoice_requests')->where('invoice_id',$invoice)->where('source_kind','DIRECT_OSL')->exists()){
                return app(\App\Http\Controllers\Web\DirectOslInvoiceController::class)->"""+method+r"""($request,$invoice);
            }
"""+old
    life=once(life,old,new)
counter=read("app/Http/Controllers/Web/CounterPartsInvoiceController.php")
old="->join('invoices as i','i.id','=','dr.invoice_id')"
counter=once(counter,old,old+"\n            ->where('dr.source_kind','COUNTER_PARTS')")
service=read("app/Http/Controllers/Web/AdminServiceSalesRegisterController.php")
start="        $summary=(clone $source)->selectRaw("
end="        // Posted credit notes have no trustworthy Labour vs OSL amount split."
if service.count(start)!=1 or service.count(end)!=1:raise SystemExit("STOP service register anchor")
i=service.index(start);j=service.index(end,i)
old=service[i:j]
# Legacy Labour/ROT path remains byte-for-byte unchanged. OSL service rows are
# projected into the same result columns, using immutable direct service snapshots.
new=r"""        if($category==='osl' && Schema::hasTable('direct_osl_invoice_lines')){
            $direct=DB::table('direct_osl_invoice_lines as d')
                ->join('invoices as i','i.id','=','d.invoice_id')
                ->join('direct_invoice_requests as dr','dr.invoice_id','=','i.id')
                ->where('dr.source_kind','DIRECT_OSL')->whereNull('i.job_card_id')
                ->whereRaw("LOWER(COALESCE(i.status,'')) NOT IN ('reversed','void','cancelled')");
            if($from!=='')$direct->whereDate('i.invoice_date','>=',$from);
            if($to!=='')$direct->whereDate('i.invoice_date','<=',$to);
            if($search!==''){
                $like='%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
                $direct->where(static function($q)use($like):void{
                    $q->where('i.invoice_no','like',$like)
                      ->orWhere('i.customer_name','like',$like)
                      ->orWhere('i.vehicle_reg_no','like',$like)
                      ->orWhere('d.osl_code','like',$like)
                      ->orWhere('d.osl_name','like',$like);
                });
            }
            $convert=static fn($field,$alias)=>'CONVERT('.$field.' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS '.$alias;
            $legacy=(clone $source)->selectRaw(implode(',',[
                'l.id AS line_id',$convert('l.rot_code','rot_code'),$convert('l.description','description'),
                'l.standard_hours','l.labour_rate','l.discount_percent','l.discount_amount','l.total','l.gst_percent',
                $convert('l.mechanic_name','mechanic_name'),'i.id AS invoice_id',$convert('i.invoice_no','invoice_no'),
                'i.invoice_date',$convert('i.status','invoice_status'),$convert('i.customer_name','customer_name'),
                $convert('i.vehicle_reg_no','vehicle_reg_no'),'jc.id AS job_card_id',$convert('jc.job_no','job_no'),
                "'JOB_CARD' AS source_kind"
            ]));
            $direct->selectRaw(implode(',',[
                'd.id AS line_id',$convert('d.osl_code','rot_code'),$convert('d.osl_name','description'),
                'd.qty AS standard_hours','d.rate AS labour_rate','d.discount_percent','d.discount_amount',
                'd.taxable_amount AS total','d.gst_percent',$convert("'OSL'",'mechanic_name'),
                'i.id AS invoice_id',$convert('i.invoice_no','invoice_no'),'i.invoice_date',
                $convert('i.status','invoice_status'),$convert('i.customer_name','customer_name'),
                $convert('i.vehicle_reg_no','vehicle_reg_no'),'NULL AS job_card_id',
                $convert("NULL",'job_no'),"'DIRECT_OSL' AS source_kind"
            ]));
            $register=DB::query()->fromSub($legacy->unionAll($direct),'service_rows');
            $summary=(clone $register)->selectRaw('COUNT(*) AS item_count, COUNT(DISTINCT invoice_id) AS invoice_count, COALESCE(SUM(total),0) AS net_sales, COALESCE(SUM(discount_amount),0) AS discounts')->first();
            $summary->gross_before_discount=round((float)$summary->net_sales+(float)$summary->discounts,2);
            $rows=(clone $register)->orderByDesc('invoice_date')->orderByDesc('invoice_id')->orderByDesc('line_id')->paginate(50)->withQueryString();
        }else{
"""+old+"        }\n\n"
service=service[:i]+new+service[j:]
def run(args):
    r=subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=120)
    if r.returncode:
        print("VALIDATION_FAILED",args[0],r.returncode,flush=True)
        raise RuntimeError("source validation failed")
    return r.stdout
with tempfile.TemporaryDirectory() as td:
    d=pathlib.Path(td)
    for name,src in [('lifecycle.php',life),('counter.php',counter),('service.php',service)]:
        path=d/name;path.write_text(src,encoding="utf8",errors="surrogateescape");run(["php","-l",str(path)])
    run(["php","-l",str(pkg/"DirectOslInvoiceController.php")])
    php=r"""require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();file_put_contents($argv[2],\Illuminate\Support\Facades\Blade::compileString(file_get_contents($argv[1])));"""
    for file in ("create.blade.php","show.blade.php","print.blade.php"):
        target=d/("compiled-"+file);run(["php","-r",php,str(pkg/file),str(target)]);run(["php","-l",str(target)])
print("DIRECT_OSL_REGISTER_AND_DISPATCH_CANDIDATE_LINT_PASS; NO_SOURCE_OR_DB_WRITES")

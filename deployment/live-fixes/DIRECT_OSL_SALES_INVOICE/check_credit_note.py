#!/usr/bin/env python3
"""Validate Direct OSL credit note candidate on staging; no install, DDL or postings."""
import pathlib,sys,tempfile,subprocess
root=pathlib.Path(sys.argv[1]).resolve()
if root.name!="assam-erp-staging" or not (root/"artisan").is_file():raise SystemExit("STOP staging root")
pkg=pathlib.Path(__file__).resolve().parent/"payload"
def run(args):
    p=subprocess.run(args,cwd=root,capture_output=True,text=True,timeout=120)
    if p.returncode:
        print("VALIDATION_FAILED",args[0],p.returncode,flush=True)
        raise RuntimeError("candidate validation failed")
    return p.stdout
with tempfile.TemporaryDirectory() as td:
    d=pathlib.Path(td)
    for n in ("DirectOslCreditNoteController.php","2026_12_12_180100_allow_direct_osl_credit_notes.php"):
        run(["php","-l",str(pkg/n)])
    # Verify dispatch anchor; the existing credit-note route and controller remain intact.
    source=(root/"app/Http/Controllers/Web/AdminInvoiceCreditNoteController.php").read_text()
    anchor="        return view('invoices.credit-note',compact('cn','snapshot'));"
    if source.count(anchor)!=1:raise SystemExit("STOP credit-note print anchor mismatch")
    candidate=source.replace(anchor,"        if(($snapshot['source_kind']??null)==='DIRECT_OSL')return view('direct-osl-sales.credit-note',compact('cn','snapshot'));\n"+anchor,1)
    c=d/"credit.php";c.write_text(candidate);run(["php","-l",str(c)])
    # Prepare but do not register the financial POST route.
    routes=(root/"routes/web.php").read_text()
    anchor="    Route::get('/direct-osl-sales/create', [\\App\\Http\\Controllers\\Web\\DirectOslInvoiceController::class,'create'])->name('erp.direct-osl-sales.create');"
    if routes.count(anchor)!=1:raise SystemExit("STOP direct OSL preview route anchor")
    routes=routes.replace(anchor,anchor+"\n    Route::post('/direct-osl-sales/{invoice}/credit-note', [\\App\\Http\\Controllers\\Web\\DirectOslCreditNoteController::class,'post'])->whereNumber('invoice')->name('erp.direct-osl-sales.credit-note.post');",1)
    c=d/"routes.php";c.write_text(routes);run(["php","-l",str(c)])
    probe=d/"probe.php"
    probe.write_text(r"""<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try {
    $column=DB::selectOne("SHOW COLUMNS FROM invoice_credit_notes LIKE 'job_card_id'");
    if(!$column||strtolower($column->Type)!=='bigint(20) unsigned')throw new RuntimeException('Unexpected schema');
    echo 'CREDIT_NOTE_JOB_CARD_NULLABLE_NOW='.$column->Null.PHP_EOL;
    $fks=DB::select("SELECT REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='invoice_credit_notes' AND COLUMN_NAME='job_card_id' AND REFERENCED_TABLE_NAME IS NOT NULL");
    echo 'CREDIT_NOTE_JOB_REFERENCE_FK_COUNT='.count($fks).PHP_EOL;
    if(Route::has('erp.direct-osl-sales.credit-note.post')||Route::has('erp.direct-osl-sales.store'))throw new RuntimeException('Posting must remain disabled');
    $source=file_get_contents($argv[1]);
    $compiled=\Illuminate\Support\Facades\Blade::compileString($source);
    file_put_contents($argv[2],$compiled);
    $cn=(object)['credit_note_no'=>'TEST-CN','credit_date'=>'2026-12-12','taxable_amount'=>338.98,'gst_amount'=>61.02,'credit_amount'=>400,'reason'=>'Synthetic view verification'];
    $snapshot=['source_kind'=>'DIRECT_OSL','invoice'=>['invoice_no'=>'TEST-INV','customer_name'=>'Synthetic customer','round_off'=>0],
      'vehicle'=>['vehicle_reg_no'=>'TEST-VEHICLE','vehicle_make'=>'Test make','vehicle_model'=>'Test model'],
      'osl_lines'=>[['osl_name'=>'Synthetic service','osl_code'=>'TEST-OSL','sac_code'=>'998714','qty'=>1,'taxable_amount'=>338.98,'gst_percent'=>18,'gst_amount'=>61.02,'total_amount'=>400]]];
    $html=\Illuminate\Support\Facades\Blade::render($source,compact('cn','snapshot'),true);
    foreach(['TEST-CN','TEST-INV','TEST-VEHICLE','Synthetic service','338.98','61.02','400.00','No Job Card'] as $n)
        if(!str_contains($html,$n))throw new RuntimeException('Missing synthetic print content');
    echo 'DIRECT_OSL_CREDIT_NOTE_SYNTHETIC_PRINT_PASS'.PHP_EOL;
}finally{DB::rollBack();}
""")
    compiled=d/"compiled.php"
    print(run(["php",str(probe),str(pkg/"credit-note.blade.php"),str(compiled)]),end="")
    run(["php","-l",str(compiled)])
print("DIRECT_OSL_CREDIT_NOTE_CANDIDATE_PASS; NO_MIGRATION_OR_POSTING; EXISTING_ROUTES_UNCHANGED",flush=True)

<?php
declare(strict_types=1);

/**
 * AM286: audited, narrowly scoped accounting-date correction.
 *
 * php correct_receipt_date.php check|apply|verify /path/to/assam-erp-staging
 *
 * Changes (only on apply):
 *   customer_payments.id=61: receipt_date 2026-12-22 -> 2026-12-21
 *   customer_ledger.id=176: entry_date 2026-12-22 -> 2026-12-21
 *   one append-only audit row recording both original values, actor/source and
 *   the original immutable transaction/posting timestamp.
 *
 * No changes to amounts, customer/invoice IDs, allocation, created_at, invoice
 * paid/outstanding, posting status, receipts of other customers or invoices.
 */
if ($argc !== 3 || !in_array($argv[1], ['check','apply','verify'],true)) {
    fwrite(STDERR,"Usage: php correct_receipt_date.php check|apply|verify STAGING_ROOT\n");exit(2);
}
$mode=$argv[1];$root=realpath($argv[2]);
if (!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')) {
    fwrite(STDERR,"AM286_STOP_WRONG_ERP_ROOT\n");exit(2);
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const RECEIPT_ID=61;
const LEDGER_ID=176;
const ALLOCATION_ID=50;
const INVOICE_ID=62;
const CUSTOMER_ID=64;
const JOB_CARD_ID=91;
const RECEIPT_NO='RCPT-2026-00061';
const INVOICE_NO='INV-2026-00062';
const OLD_DATE='2026-12-22';
const NEW_DATE='2026-12-21';
const ORIGINAL_POSTED_AT='2026-12-22 15:53:28';
const AUDIT_TABLE='am286_receipt_date_correction_audit';
const REASON='Owner-requested accounting date correction to 21 Dec 2026; original 22 Dec posting timestamp preserved';
const SOURCE='Assam Motors owner instruction via ChatGPT dated 2026-12-22';

function stop(string $message): never {
    throw new \RuntimeException('AM286_STOP_'.$message);
}
function cents(mixed $amount): int {
    $text=(string)$amount;
    if(!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$text))stop('UNRECOGNIZED_DECIMAL_AMOUNT');
    [$whole,$decimal]=array_pad(explode('.',$text,2),2,'');
    return (int)$whole*100+(int)str_pad($decimal,2,'0');
}

function capture(bool $lock=false): array {
    $payment=DB::table('customer_payments')->where('id',RECEIPT_ID);
    $p=$lock?$payment->lockForUpdate()->first():$payment->first();
    if(!$p || (string)$p->receipt_no!==RECEIPT_NO)stop('RECEIPT_ID_MISMATCH');
    if((int)$p->customer_id!==CUSTOMER_ID || (int)$p->job_card_id!==JOB_CARD_ID ||
       (int)$p->invoice_id!==INVOICE_ID || $p->reference_no!==INVOICE_NO ||
       $p->reference_type!=='against_reference'||$p->reference_kind!=='invoice' ||
       $p->payment_status!=='posted'||$p->reversed_at!==null)stop('RECEIPT_POSTING_CHANGED');
    if(cents($p->amount)!==140000||cents($p->total_amount)!==140000||
       cents($p->allocated_amount)!==140000)stop('RECEIPT_AMOUNT_CHANGED');
    if((string)$p->created_at!==ORIGINAL_POSTED_AT)stop('ORIGINAL_POSTING_TIMESTAMP_CHANGED');

    $query=DB::table('customer_payment_allocations')->where('payment_id',RECEIPT_ID);
    $allocations=$lock?$query->lockForUpdate()->get():$query->get();
    if($allocations->count()!==1)stop('ALLOCATION_COUNT_CHANGED');
    $a=$allocations->first();
    if((int)$a->id!==ALLOCATION_ID||(int)$a->invoice_id!==INVOICE_ID ||
       cents($a->amount)!==140000 || $a->status!=='posted' || $a->reversed_at!==null ||
       (string)$a->created_at!==ORIGINAL_POSTED_AT)stop('ALLOCATION_DETAILS_CHANGED');

    $ledgerQuery=DB::table('customer_ledger')->where('payment_id',RECEIPT_ID);
    $entries=$lock?$ledgerQuery->lockForUpdate()->get():$ledgerQuery->get();
    if($entries->count()!==1)stop('LEDGER_ENTRY_COUNT_CHANGED');
    $l=$entries->first();
    if((int)$l->id!==LEDGER_ID || (int)$l->customer_id!==CUSTOMER_ID ||
       (int)$l->invoice_id!==INVOICE_ID || (int)$l->reference_id!==RECEIPT_ID ||
       $l->reference_type!=='PAYMENT' || $l->entry_type!=='CREDIT' ||
       $l->reference_no!==RECEIPT_NO || cents($l->credit)!==140000 ||
       cents($l->debit)!==0 || (string)$l->created_at!==ORIGINAL_POSTED_AT)stop('LEDGER_DETAILS_CHANGED');

    $invoiceQuery=DB::table('invoices')->where('id',INVOICE_ID);
    $invoice=$lock?$invoiceQuery->lockForUpdate()->first():$invoiceQuery->first();
    if(!$invoice || $invoice->invoice_no!==INVOICE_NO || (int)$invoice->customer_id!==CUSTOMER_ID ||
       $invoice->status!=='paid'||cents($invoice->paid_amount)!==140000||
       cents($invoice->balance_due)!==0)stop('INVOICE_STATUS_OR_BALANCE_CHANGED');

    return ['p'=>$p,'a'=>$a,'l'=>$l,'i'=>$invoice];
}

function auditRows(): \Illuminate\Support\Collection {
    if(!Schema::hasTable(AUDIT_TABLE))return collect();
    return DB::table(AUDIT_TABLE)->where('receipt_id',RECEIPT_ID)->get();
}
function verifyAfter(): void {
    $r=capture();
    if($r['p']->receipt_date!==NEW_DATE || $r['l']->entry_date!==NEW_DATE)stop('AFTER_DATE_NOT_SAVED');
    $audits=auditRows();
    if($audits->count()!==1)stop('AUDIT_COUNT_INCORRECT');
    $audit=$audits->first();
    if($audit->receipt_no!==RECEIPT_NO||(int)$audit->ledger_id!==LEDGER_ID ||
       $audit->old_receipt_date!==OLD_DATE || $audit->new_receipt_date!==NEW_DATE ||
       $audit->old_ledger_date!==OLD_DATE || $audit->new_ledger_date!==NEW_DATE ||
       $audit->original_posted_at!==ORIGINAL_POSTED_AT ||
       $audit->request_source!==SOURCE)stop('AUDIT_CONTENT_MISMATCH');
    $before=json_decode($audit->before_snapshot,true,512,JSON_THROW_ON_ERROR);
    $after=json_decode($audit->after_snapshot,true,512,JSON_THROW_ON_ERROR);
    if(($before['receipt_date']??null)!==OLD_DATE || ($after['receipt_date']??null)!==NEW_DATE ||
       ($before['ledger_date']??null)!==OLD_DATE || ($after['ledger_date']??null)!==NEW_DATE ||
       ($before['posted_at']??null)!==ORIGINAL_POSTED_AT ||
       ($after['posted_at']??null)!==ORIGINAL_POSTED_AT)stop('AUDIT_SNAPSHOTS_CHANGED');
    echo "AM286_RECEIPT_DATE_CORRECTED=2026-12-21\n";
    echo "AM286_LEDGER_ENTRY_DATE_CORRECTED=2026-12-21\n";
    echo "AM286_PAYMENT_AND_ALLOCATION=1400.00_UNCHANGED\n";
    echo "AM286_INVOICE=INV-2026-00062_PAID_BALANCE_0\n";
    echo "AM286_CREATED_AT=2026-12-22_15:53:28_UNCHANGED\n";
    echo "AM286_AUDIT_PRESERVED=YES\n";
}
try {
    if($mode==='verify'){verifyAfter();exit(0);}

    $initial=capture();
    if($mode==='check') {
        if($initial['p']->receipt_date===NEW_DATE && $initial['l']->entry_date===NEW_DATE && auditRows()->count()===1){
            echo "AM286_PREFLIGHT_ALREADY_CORRECTED; VERIFY_INSTEAD\n";exit(0);
        }
        if($initial['p']->receipt_date!==OLD_DATE || $initial['l']->entry_date!==OLD_DATE)stop('PREVIOUS_DATES_NOT_EXPECTED');
        if(auditRows()->isNotEmpty())stop('PREEXISTING_CORRECTION_AUDIT');
        echo "AM286_PREFLIGHT_PASS_RECEIPT_DATE=2026-12-22_LEDGER_DATE=2026-12-22\n";
        echo "AM286_AMOUNT_ALLOCATIONS_AND_PAID_INVOICE_MATCH\n";
        exit(0);
    }
    if(!Schema::hasTable(AUDIT_TABLE))stop('AUDIT_TABLE_NOT_MIGRATED');

    $status=DB::transaction(function(): string {
        $s=capture(true);
        if($s['p']->receipt_date===NEW_DATE && $s['l']->entry_date===NEW_DATE) {
            if(auditRows()->count()!==1)stop('DATE_CORRECTED_WITHOUT_AUDIT');
            return 'already_applied';
        }
        if($s['p']->receipt_date!==OLD_DATE || $s['l']->entry_date!==OLD_DATE)stop('DATE_CHANGED_SINCE_PREFLIGHT');
        if(auditRows()->isNotEmpty())stop('PREEXISTING_AUDIT');
        $before=[
            'receipt_date'=>$s['p']->receipt_date,
            'ledger_date'=>$s['l']->entry_date,
            'posted_at'=>(string)$s['p']->created_at,
            'allocation_created_at'=>(string)$s['a']->created_at,
            'receipt_amount'=>cents($s['p']->total_amount),
            'invoice_paid'=>cents($s['i']->paid_amount),
            'invoice_balance'=>cents($s['i']->balance_due),
        ];
        if(DB::table('customer_payments')->where('id',RECEIPT_ID)
            ->where('receipt_date',OLD_DATE)->update(['receipt_date'=>NEW_DATE])!==1)
            stop('FAILED_TO_UPDATE_RECEIPT_DATE');
        if(DB::table('customer_ledger')->where('id',LEDGER_ID)
            ->where('entry_date',OLD_DATE)->update(['entry_date'=>NEW_DATE])!==1)
            stop('FAILED_TO_UPDATE_LEDGER_DATE');
        $after=$before;
        $after['receipt_date']=NEW_DATE;
        $after['ledger_date']=NEW_DATE;
        DB::table(AUDIT_TABLE)->insert([
            'receipt_id'=>RECEIPT_ID,
            'receipt_no'=>RECEIPT_NO,
            'ledger_id'=>LEDGER_ID,
            'old_receipt_date'=>OLD_DATE,
            'new_receipt_date'=>NEW_DATE,
            'old_ledger_date'=>OLD_DATE,
            'new_ledger_date'=>NEW_DATE,
            'original_posted_at'=>ORIGINAL_POSTED_AT,
            'reason'=>REASON,
            'request_source'=>SOURCE,
            'corrected_at'=>now('Asia/Kolkata')->format('Y-m-d H:i:s'),
            'before_snapshot'=>json_encode($before,JSON_THROW_ON_ERROR),
            'after_snapshot'=>json_encode($after,JSON_THROW_ON_ERROR)
        ]);
        $fresh=capture(true);
        if($fresh['p']->receipt_date!==NEW_DATE || $fresh['l']->entry_date!==NEW_DATE ||
            (string)$fresh['p']->created_at!==ORIGINAL_POSTED_AT ||
            (string)$fresh['a']->created_at!==ORIGINAL_POSTED_AT ||
            cents($fresh['i']->paid_amount)!==140000 || cents($fresh['i']->balance_due)!==0)
            stop('POST_UPDATE_RECONCILIATION_FAILED');
        return 'updated';
    },3);
    echo "AM286_TRANSACTION_".$status."\n";
    verifyAfter();
}catch(\Throwable $e){
    fwrite(STDERR,"AM286_CORRECTION_FAILED ".$e->getMessage()."\n");
    exit(1);
}

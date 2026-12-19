<?php
namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * AM282_UNIFIED_STAFF_ACCOUNT_LEDGER — Workshop ERP only, strictly read-only.
 *
 * Authoritative sources:
 *  - workshop_expenses.staff_id, ACTIVE: staff reimbursement liability (credit)
 *  - workshop_payment_vouchers.staff_id, payee_type STAFF, ACTIVE: paid out (debit)
 *  - workshop_staff_finance_lines via journals: salary provision, salary
 *    advance/payment and adjustment/reversal, with linked voucher deduplication.
 *
 * DO NOT guess staff identities from supplier_name, payee_name, phone or narration.
 * Purchase and receipt entries without staff_id accounting links must not be
 * fabricated or treated as settled. All numbers are in INR, rounded to paise.
 * This reader never changes money or accounting state.
 */
class AdminStaffLedgerController extends Controller
{
    private const MAX_SOURCE_ROWS = 3000;

    private function ready(): bool
    {
        foreach (['staff','workshop_expenses','workshop_payment_vouchers',
                  'workshop_staff_finance_journals','workshop_staff_finance_lines'] as $table) {
            if (!Schema::hasTable($table)) return false;
        }
        foreach ([
          'workshop_payment_vouchers'=>['id','staff_id','payee_type','amount','payment_date','record_status','source_type','source_id'],
          'workshop_expenses'=>['id','staff_id','expense_date','total_amount','record_status'],
          'workshop_staff_finance_journals'=>['id','staff_id','entry_type','entry_date','voucher_no','reversal_of'],
          'workshop_staff_finance_lines'=>['staff_id','journal_id','account_code','debit','credit'],
        ] as $table=>$cols){
            $actual=Schema::getColumnListing($table);
            if (array_diff($cols,$actual)) return false;
        }
        return true;
    }

    private function input(Request $request): array
    {
        return $request->validate([
          'staff_id'=>['nullable','integer',Rule::exists('staff','id')],
          'from'=>['nullable','date_format:Y-m-d'],
          'to'=>['nullable','date_format:Y-m-d','after_or_equal:from'],
        ]);
    }

    private function money($number): int
    {
        return (int)round((float)$number * 100);
    }

    private function viewData(Request $request): array
    {
        $values=$this->input($request);
        $staff=DB::table('staff')->select('id','staff_code','name')->orderBy('name')->get();
        $staffId=(int)($values['staff_id']??0);
        $selected=$staff->firstWhere('id',$staffId);
        $from=(string)($values['from']??'');
        $to=(string)($values['to']??'');
        $ready=$this->ready();
        $rows=collect();
        $opening=0;$closing=0;$sumDr=0;$sumCr=0;
        $expenseTotal=0;$paymentsTotal=0;$salaryPayable=0;$salaryAdvance=0;
        $sourceCounts=['payments'=>0,'claims'=>0,'journals'=>0];
        $error=null;

        if ($selected && $ready) {
            $payments=DB::table('workshop_payment_vouchers')
                ->where('staff_id',$staffId)->whereRaw('UPPER(payee_type)=?',['STAFF'])
                ->whereRaw('UPPER(record_status)=?',['ACTIVE'])
                ->orderBy('payment_date')->orderBy('id')
                ->limit(self::MAX_SOURCE_ROWS+1)->get();
            $expenses=DB::table('workshop_expenses')
                ->where('staff_id',$staffId)->whereRaw('UPPER(record_status)=?',['ACTIVE'])
                ->orderBy('expense_date')->orderBy('id')
                ->limit(self::MAX_SOURCE_ROWS+1)->get();
            $journals=DB::table('workshop_staff_finance_journals')
                ->where('staff_id',$staffId)->orderBy('entry_date')->orderBy('id')
                ->limit(self::MAX_SOURCE_ROWS+1)->get();

            if ($payments->count()>self::MAX_SOURCE_ROWS ||
                $expenses->count()>self::MAX_SOURCE_ROWS ||
                $journals->count()>self::MAX_SOURCE_ROWS) {
                $error='Too many source entries to construct a complete ledger. Please reconcile and narrow the authoritative records before export.';
            } else {
                $sourceCounts=['payments'=>$payments->count(),
                    'claims'=>$expenses->count(),'journals'=>$journals->count()];
                $all=collect();
                $linkedJournalIds=[];
                foreach($payments as $payment) {
                    if (in_array((string)$payment->source_type,
                        ['STAFF_SALARY_ADVANCE','STAFF_SALARY_PAYMENT'],true)
                        && (int)($payment->source_id??0)>0) {
                        $linkedJournalIds[(int)$payment->source_id]=true;
                    }
                }
                foreach($journals as $j){
                    if ($j->reversal_of && isset($linkedJournalIds[(int)$j->reversal_of])){
                        $linkedJournalIds[(int)$j->id]=true;
                    }
                }
                foreach($payments as $p) {
                    $amount=$this->money($p->amount);
                    if ($amount<=0)continue;
                    $paymentsTotal+=$amount;
                    $type=(string)$p->source_type;
                    $label=in_array($type,['STAFF_SALARY_ADVANCE','STAFF_SALARY_PAYMENT'],true)
                        ? str_replace('_',' ',ucwords(strtolower($type),'_'))
                        : ($type==='EXPENSE_VOUCHER'?'Expense / Coupon Payment':'Staff Payment');
                    $all->push((object)[
                        'sort'=>$p->payment_date,'sequence'=>20,'key'=>(int)$p->id,
                        'date'=>(string)$p->payment_date,'voucher'=>(string)$p->voucher_no,
                        'type'=>$label, 'details'=>(string)($p->notes??''),
                        'debit'=>$amount,'credit'=>0,
                        'source'=>'PAYMENT', 'id'=>(int)$p->id,
                        'editable'=>!in_array($type,
                            ['STAFF_SALARY_ADVANCE','STAFF_SALARY_PAYMENT'],true)
                            && (string)($p->source_reference??'')!=='STAFF_EXPENSE_MULTI',
                    ]);
                }
                foreach($expenses as $e) {
                    $amount=$this->money($e->total_amount);
                    if($amount<=0)continue;
                    $expenseTotal+=$amount;
                    $label=(string)($e->expense_category??'STAFF_EXPENSE');
                    $isCoupon=stripos($label,'COUPON')!==false;
                    $details=(string)($e->description??'');
                    if ($isCoupon && !empty($e->coupon_no)) $details.=' · Coupon '.$e->coupon_no;
                    $all->push((object)[
                        'sort'=>$e->expense_date,'sequence'=>10,'key'=>(int)$e->id,
                        'date'=>(string)$e->expense_date,'voucher'=>(string)$e->expense_no,
                        'type'=>$isCoupon?'Coupon Claim / Payable':'Staff Expense / Reimbursement',
                        'details'=>$details,'debit'=>0,'credit'=>$amount,
                        'source'=>'EXPENSE', 'id'=>(int)$e->id,'editable'=>false,
                    ]);
                }
                // Derive finance-account movement from journal lines, not both
                // legs of double-entry. Staff advance/payable lines affect net
                // staff account by (credit - debit). Salary expense and cash/bank
                // are NON-staff counterparty accounts: exclude those lines.
                $journalIds=$journals->pluck('id')->map(fn($id)=>(int)$id)->all();
                $lines=$journalIds
                    ? DB::table('workshop_staff_finance_lines')->where('staff_id',$staffId)
                        ->whereIn('journal_id',$journalIds)
                        ->whereIn('account_code',['STAFF_ADVANCE','SALARY_PAYABLE'])->get()
                        ->groupBy('journal_id')
                    : collect();
                foreach($journals as $j){
                    $type=(string)$j->entry_type;
                    $related=$lines->get($j->id,collect());
                    $dr=0;$cr=0;
                    foreach($related as $line){
                        $dr+=$this->money($line->debit);
                        $cr+=$this->money($line->credit);
                        if($line->account_code==='SALARY_PAYABLE') {
                            $salaryPayable+=$this->money($line->credit)-$this->money($line->debit);
                        } elseif($line->account_code==='STAFF_ADVANCE') {
                            $salaryAdvance+=$this->money($line->debit)-$this->money($line->credit);
                        }
                    }
                    // The original salary cash voucher is already in Payments;
                    // its journal is a second representation, never a second payout.
                    if(isset($linkedJournalIds[(int)$j->id])) continue;
                    if($dr===0 && $cr===0)continue;
                    $all->push((object)[
                        'sort'=>$j->entry_date,'sequence'=>30,'key'=>(int)$j->id,
                        'date'=>(string)$j->entry_date,'voucher'=>(string)$j->voucher_no,
                        'type'=>str_replace('_',' ',$type),
                        'details'=>(string)($j->narration??''),
                        'debit'=>$dr,'credit'=>$cr,
                        'source'=>'JOURNAL','id'=>(int)$j->id,'editable'=>false,
                    ]);
                }

                // Full-history opening is computed BEFORE applying date filters.
                $all=$all->sort(function($a,$b){
                    $date=strcmp((string)$a->sort,(string)$b->sort);
                    return $date!==0?$date:($a->sequence<=>$b->sequence ?: $a->key<=>$b->key);
                })->values();
                foreach($all as $entry){
                    if ($from!=='' && $entry->date<$from){
                        $opening+=$entry->credit-$entry->debit;
                    }elseif(($from==='' || $entry->date>=$from)
                        && ($to==='' || $entry->date<=$to)){
                        $rows->push($entry);
                    }
                }
                $balance=$opening;
                foreach($rows as $entry){
                    $balance+=$entry->credit-$entry->debit;
                    $entry->balance=$balance;
                    $sumDr+=$entry->debit;
                    $sumCr+=$entry->credit;
                }
                $closing=$balance;
            }
        }
        return compact('staff','selected','from','to','ready','error','rows',
            'opening','closing','sumDr','sumCr','expenseTotal','paymentsTotal',
            'salaryPayable','salaryAdvance','sourceCounts')+[
            'canPayment'=>Route::has('erp.payments.show'),
            'canEditPayment'=>Route::has('erp.fix49.payment-edit'),
            'canExpense'=>Route::has('erp.expenses.show'),
            'canJournal'=>Route::has('erp.staff-finance.index'),
        ];
    }

    public function index(Request $request)
    {
        return view('staff-ledger.index',$this->viewData($request));
    }

    public function export(Request $request)
    {
        $data=$this->viewData($request);
        abort_unless($data['selected'] && $data['ready'] && $data['error']===null,
            422,'A fully reconciled source-backed staff view is required for export.');
        return response()->streamDownload(function()use($data){
            $out=fopen('php://output','w');
            fwrite($out,"\xEF\xBB\xBF");
            fputcsv($out,['Date','Voucher','Transaction Type','Particulars',
                'Debit (INR)','Credit (INR)','Running Balance (INR)',
                'Balance Side','Original Source']);
            $run=$data['opening'];
            foreach($data['rows'] as $e){
                $run=$e->balance;
                $safe=static function($s){
                    $s=(string)$s;
                    return preg_match('/^[\s]*[=+@-]/u',$s)?"'".$s:$s;
                };
                fputcsv($out,[$e->date,$safe($e->voucher),$safe($e->type),
                    $safe($e->details),$e->debit/100,$e->credit/100,
                    abs($run)/100,$run>=0?'CR Staff Payable':'DR Staff Recoverable',
                    $e->source]);
            }
            fclose($out);
        },'assam-motors-staff-account-'.(int)$data['selected']->id.'.csv',
        ['Content-Type'=>'text/csv; charset=UTF-8']);
    }
}

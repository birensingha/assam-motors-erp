<?php
namespace App\Services;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

/**
 * AM283_STAFF_NEW_REFERENCE_PAYMENT:
 * Unallocated payment to an active Staff Master identity.
 *
 * Accountant's interpretation: Staff temporary recoverable advance (ASSET),
 * not salary expense, not a purchased item and not a liability settlement.
 * A voucher and balanced journal must commit together, or neither will.
 * No part of the Vendor or Customer posting flow is changed.
 */
final class StaffNewReferencePaymentService
{
    private const VOUCHER_TYPE = 'STAFF_NEW_REFERENCE';
    private const JOURNAL_TYPE = 'STAFF_NEW_REFERENCE';
    private const ACCOUNT_CODE = 'STAFF_UNALLOCATED_ADVANCE';

    private function admin(Request $request)
    {
        $user=$request->user();
        abort_unless(
            $user && (bool)($user->active??false) &&
            method_exists($user,'isAdmin') && $user->isAdmin(),
            403,'Only an active Workshop ERP Admin can post Staff payments.'
        );
        return $user;
    }

    private function invalid(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function cents($amount): int
    {
        $s=trim((string)$amount);
        if(!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$s)) {
            $this->invalid('amount','Enter a valid amount with up to 2 decimal places.');
        }
        [$whole,$fraction]=array_pad(explode('.',$s,2),2,'');
        $value=((int)$whole)*100 + (int)str_pad($fraction,2,'0');
        if($value<=0 || $value>9999999999) $this->invalid('amount','Payment Amount is out of range.');
        return $value;
    }

    public function post(Request $request): RedirectResponse
    {
        $user=$this->admin($request);
        $data=$request->validate([
            'payee_category'=>['required','in:STAFF'],
            'staff_id'=>['required','integer','min:1','exists:staff,id'],
            'staff_payment_against'=>['required','in:NEW_REFERENCE'],
            'staff_payment_kind'=>['required','in:STAFF_NEW_REFERENCE'],
            'source_type'=>['required','in:NEW_REFERENCE'],
            'payment_date'=>['required','date_format:Y-m-d','before_or_equal:today'],
            'amount'=>['required','numeric','gt:0','max:99999999.99','decimal:0,2'],
            'payment_mode'=>['required','in:Cash,UPI,Bank Transfer,Cheque,Card'],
            'account_name'=>['required','string','min:2','max:120'],
            'reference_no'=>['nullable','string','max:150'],
            'notes'=>['required','string','min:6','max:600'],
            'request_key'=>['required','uuid'],
        ]);
        if ($request->boolean('multi_bill') || $request->filled('allocations')
            || $request->filled('vendor_debits') || $request->filled('vendor_id')
            || $request->filled('customer_id')) {
            $this->invalid('staff_id','Staff New Reference must not contain vendor/customer or existing bill allocations.');
        }
        $amount=$this->cents($data['amount']);
        $staffId=(int)$data['staff_id'];
        $actor=mb_substr((string)($user->email??$user->name??'ERP Admin'),0,180);

        $voucherId=DB::transaction(function() use($staffId,$data,$amount,$actor) {
            // Lock staff to serialize repeated submissions using the same UUID.
            $staff=DB::table('staff')->where('id',$staffId)->lockForUpdate()->first();
            if(!$staff || strtolower((string)($staff->status??'active'))!=='active') {
                $this->invalid('staff_id','Select an active Staff member.');
            }
            $existing=DB::table('workshop_payment_vouchers')
                ->where('request_key',$data['request_key'])->first();
            if($existing) {
                // AM284_REQUEST_KEY_RECOVERY: preserve idempotence for an EXACT
                // network retry. Never treat a different date, note, account or
                // payment method with a reused browser UUID as the same voucher.
                $same= (string)$existing->source_type===self::VOUCHER_TYPE &&
                    (string)$existing->payee_type==='STAFF' &&
                    (string)$existing->record_status==='ACTIVE' &&
                    (int)$existing->staff_id===$staffId &&
                    (int)round((float)$existing->amount*100)===$amount &&
                    (string)$existing->payment_date===(string)$data['payment_date'] &&
                    (string)$existing->payment_mode===(string)$data['payment_mode'] &&
                    trim((string)$existing->account_name)===trim((string)$data['account_name']) &&
                    trim((string)($existing->reference_no??''))===trim((string)($data['reference_no']??'')) &&
                    trim((string)($existing->notes??''))===trim((string)$data['notes']);
                $linked=$same ? DB::table('workshop_staff_finance_journals')
                    ->where('id',$existing->source_id)
                    ->where('staff_id',$staffId)
                    ->where('entry_type',self::JOURNAL_TYPE)->exists() : false;
                if (!$same || !$linked) {
                    $number=trim((string)($existing->voucher_no??'')) ?: ('#'.$existing->id);
                    $this->invalid('request_key',
                        'Request ID already used by '.$number.'. Check Payment Register first. '
                        .'If this is a separate new payment, explicitly generate a fresh Request ID. '
                        .'No new voucher was posted.');
                }
                return (int)$existing->id;
            }
            $date=$data['payment_date'];
            $now=now();
            // Journal is explicitly GENERAL Staff Advance (not Salary Advance).
            $journalId=DB::table('workshop_staff_finance_journals')->insertGetId([
                'staff_id'=>$staffId,
                'voucher_no'=>'PENDING-'.str_replace('-','',$data['request_key']),
                'entry_date'=>$date,
                // Existing journal schema has salary_month; it is a period key,
                // but this voucher's entry_type must never be salary provision.
                'salary_month'=>substr($date,0,7),
                'entry_type'=>self::JOURNAL_TYPE,
                'amount'=>round($amount/100,2),
                'payment_mode'=>$data['payment_mode'],
                'account_name'=>trim($data['account_name']),
                'reference_no'=>trim((string)($data['reference_no']??''))?:null,
                'narration'=>'Staff New Reference: '.trim($data['notes']),
                'request_key'=>$data['request_key'],
                'created_by'=>$actor,
                'reversal_of'=>null,'reversal_reason'=>null,
                'created_at'=>$now,'updated_at'=>$now,
            ]);
            $journalNo='SLN-'.now('Asia/Kolkata')->format('ymd').'-'.str_pad((string)$journalId,6,'0',STR_PAD_LEFT);
            DB::table('workshop_staff_finance_journals')->where('id',$journalId)
                ->update(['voucher_no'=>$journalNo]);
            $money=round($amount/100,2);
            DB::table('workshop_staff_finance_lines')->insert([
                ['journal_id'=>$journalId,'staff_id'=>$staffId,
                 'account_code'=>self::ACCOUNT_CODE,'account_group'=>'LOANS_AND_ADVANCES_ASSET',
                 'debit'=>$money,'credit'=>0,'created_at'=>$now,'updated_at'=>$now],
                ['journal_id'=>$journalId,'staff_id'=>$staffId,
                 'account_code'=>'CASH_BANK','account_group'=>'CASH_AND_BANK',
                 'debit'=>0,'credit'=>$money,'created_at'=>$now,'updated_at'=>$now],
            ]);
            $voucherId=DB::table('workshop_payment_vouchers')->insertGetId([
                'voucher_no'=>'PENDING-'.str_replace('-','',$data['request_key']),
                'payment_date'=>$date,
                'source_type'=>self::VOUCHER_TYPE,
                'source_id'=>$journalId,
                'source_reference'=>$journalNo,
                'job_card_id'=>null,'payee_type'=>'STAFF',
                'staff_id'=>$staffId,'vendor_id'=>null,'customer_id'=>null,
                'payee_name'=>$staff->name,
                'amount'=>$money,'payment_mode'=>$data['payment_mode'],
                'account_name'=>trim($data['account_name']),
                'reference_no'=>trim((string)($data['reference_no']??''))?:null,
                'notes'=>trim($data['notes']),
                'record_status'=>'ACTIVE','request_key'=>$data['request_key'],
                'created_by'=>$actor,'created_at'=>$now,
            ]);
            DB::table('workshop_payment_vouchers')->where('id',$voucherId)->update([
                'voucher_no'=>'PAY-'.now('Asia/Kolkata')->format('Ymd').'-'.str_pad((string)$voucherId,6,'0',STR_PAD_LEFT),
            ]);
            return $voucherId;
        },3);

        return redirect()->route('erp.payments.show',$voucherId)
            ->with('success','Staff New Reference saved. This is an unallocated recoverable staff advance; the linked journal is balanced.');
    }

    public function void(Request $request,int $payment): RedirectResponse
    {
        $user=$this->admin($request);
        $data=$request->validate(['reason'=>['required','string','min:8','max:300']]);
        $actor=mb_substr((string)($user->email??$user->name??'ERP Admin'),0,180);
        DB::transaction(function()use($payment,$data,$actor) {
            $p=DB::table('workshop_payment_vouchers')->where('id',$payment)->lockForUpdate()->first();
            abort_unless($p && $p->source_type===self::VOUCHER_TYPE &&
                $p->payee_type==='STAFF' && (int)$p->staff_id>0,404);
            if ((string)$p->record_status!=='ACTIVE' || $p->voided_at) {
                $this->invalid('reason','Payment Voucher is already voided/inactive.');
            }
            $original=DB::table('workshop_staff_finance_journals')
                ->where('id',$p->source_id)->lockForUpdate()->first();
            if (!$original || (int)$original->staff_id!==(int)$p->staff_id ||
                (string)$original->entry_type!==self::JOURNAL_TYPE || $original->reversal_of) {
                $this->invalid('reason','Linked Staff New Reference journal cannot be verified.');
            }
            if (DB::table('workshop_staff_finance_journals')
                ->where('reversal_of',$original->id)->exists()) {
                $this->invalid('reason','Journal already reversed.');
            }
            $lines=DB::table('workshop_staff_finance_lines')
                ->where('journal_id',$original->id)->orderBy('id')->get();
            if($lines->count()!==2 ||
               $lines->pluck('account_code')->sort()->values()->all()!==
                  ['CASH_BANK',self::ACCOUNT_CODE]) {
                $this->invalid('reason','Journal lines are unexpected; reversal requires accounting review.');
            }
            $value=(int)round((float)$p->amount*100);
            if((int)round((float)$lines->sum('debit')*100)!==$value ||
               (int)round((float)$lines->sum('credit')*100)!==$value) {
                $this->invalid('reason','Journal amount differs from payment. Reversal blocked.');
            }
            $now=now();$requestKey=(string)Str::uuid();
            $reversalId=DB::table('workshop_staff_finance_journals')->insertGetId([
                'staff_id'=>$p->staff_id,'voucher_no'=>'PENDING-'.str_replace('-','',$requestKey),
                'entry_date'=>now('Asia/Kolkata')->toDateString(),
                'entry_type'=>'REVERSAL','salary_month'=>$original->salary_month,
                'amount'=>$original->amount,'payment_mode'=>$original->payment_mode,
                'account_name'=>$original->account_name,
                'reference_no'=>$original->voucher_no,
                'narration'=>'Reversal of '.$original->voucher_no.' · '.$data['reason'],
                'request_key'=>$requestKey,'created_by'=>$actor,
                'reversal_of'=>$original->id,'reversal_reason'=>$data['reason'],
                'created_at'=>$now,'updated_at'=>$now,
            ]);
            DB::table('workshop_staff_finance_journals')->where('id',$reversalId)
                ->update(['voucher_no'=>'SLR-'.now('Asia/Kolkata')->format('ymd').'-'.str_pad((string)$reversalId,6,'0',STR_PAD_LEFT)]);
            foreach($lines as $line) {
                DB::table('workshop_staff_finance_lines')->insert([
                    'journal_id'=>$reversalId,'staff_id'=>$p->staff_id,
                    'account_code'=>$line->account_code,'account_group'=>$line->account_group,
                    'debit'=>$line->credit,'credit'=>$line->debit,
                    'created_at'=>$now,'updated_at'=>$now,
                ]);
            }
            DB::table('workshop_payment_vouchers')->where('id',$p->id)->update([
                'record_status'=>'VOID','void_reason'=>$data['reason'],
                'voided_by'=>$actor,'voided_at'=>$now,
            ]);
        },3);
        return redirect()->route('erp.payments.show',$payment)
            ->with('success','Staff New Reference Payment Voucher voided with balanced journal reversal and audit reason.');
    }
}

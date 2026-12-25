<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ExpenseRecoveryLedger {
    public static function cents($v): int {return (int)round((float)$v*100);}
    public static function money(int $v): string {return number_format($v/100,2,'.','');}
    public static function netQuery() {
        return DB::table('expense_recovery_ledger')->whereIn('entry_type',['CREDIT','DEBIT'])->select('expense_id')->selectRaw('SUM(credit-debit) AS recovery_credit')->groupBy('expense_id');
    }
    public static function netForExpense(int $id): int {
        return self::cents(DB::table('expense_recovery_ledger')->where('expense_id',$id)->whereIn('entry_type',['CREDIT','DEBIT'])->selectRaw('COALESCE(SUM(credit-debit),0) as net')->value('net'));
    }
    public static function netMap(array $ids): array {
        if(!$ids)return [];
        return self::netQuery()->whereIn('expense_id',$ids)->pluck('recovery_credit','expense_id')->all();
    }
    public static function directPayments() {
        return DB::table('workshop_payment_vouchers')->where('source_type','EXPENSE_VOUCHER')->where('record_status','ACTIVE')
            ->where(function($q){$q->whereNull('source_reference')->orWhereNotIn('source_reference',['STAFF_EXPENSE_MULTI','VENDOR_DEBIT_EXPENSE']);})
            ->whereRaw("UPPER(TRIM(payment_mode)) IN ('CASH','UPI','BANK TRANSFER','BANK_TRANSFER','BANK','CHEQUE','CARD','NEFT','RTGS','IMPS')");
    }
    public static function directPaid(int $id): int {
        return self::cents(self::directPayments()->where('source_id',$id)->sum('amount'));
    }
    public static function assertNoActive(int $expenseId): void {
        // Call while holding the source expense row lock; do not permit expense or its payment to be voided first.
        if(DB::table('customer_expense_recovery_vouchers')->where('expense_id',$expenseId)->where('status','POSTED')->exists())
            throw ValidationException::withMessages(['reason'=>'Reverse the linked Customer Expense Recovery Journal before voiding or changing this expense/payment.']);
    }
    public static function activeCents(int $id): int {
        return self::cents(DB::table('customer_expense_recovery_vouchers')->where('expense_id',$id)->where('status','POSTED')->sum(DB::raw('COALESCE(expense_credit,amount)')));
    }
    public static function netOverall(): float {
        return (float)DB::table('expense_recovery_ledger')->whereIn('entry_type',['CREDIT','DEBIT'])->selectRaw('COALESCE(SUM(credit-debit),0) AS net')->value('net');
    }
    public static function period(string $from,string $to): object {
        return DB::table('expense_recovery_ledger')->whereBetween('entry_date',[$from,$to])->whereIn('entry_type',['CREDIT','DEBIT'])
          ->selectRaw("COALESCE(SUM(CASE WHEN expense_against='JOB' THEN credit-debit ELSE 0 END),0) as job_credit")
          ->selectRaw("COALESCE(SUM(CASE WHEN expense_against<>'JOB' THEN credit-debit ELSE 0 END),0) as other_credit")->first();
    }
}
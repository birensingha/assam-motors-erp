<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * AM280 Staff Ledger in the authenticated Workshop ERP Admin panel.
 *
 * Read-only by design: existing financial entries are NEVER changed here.
 * An Edit action is offered only when the existing authorised, audited
 * Payment Voucher edit route is registered. Staff identity is always a
 * numeric staff master ID: never join finance by a free-text staff name.
 */
class AdminStaffLedgerController extends Controller
{
    private const TABLE = 'workshop_payment_vouchers';

    private function schema(): array
    {
        if (!Schema::hasTable('staff') || !Schema::hasTable(self::TABLE)) {
            return ['ready' => false, 'message' => 'Staff or Payment Voucher table is missing.'];
        }
        $columns = Schema::getColumnListing(self::TABLE);
        foreach (['id', 'staff_id', 'payee_type'] as $required) {
            if (!in_array($required, $columns, true)) {
                return [
                    'ready' => false,
                    'message' => 'Staff-ID-based Payment Voucher linkage is not available. Historical entries must be reconciled before reporting.',
                ];
            }
        }
        $amount = $this->first($columns, ['amount_paid', 'paid_amount', 'amount', 'total_amount']);
        $date = $this->first($columns, ['payment_date', 'voucher_date', 'paid_at', 'created_at']);
        if ($amount === null || $date === null) {
            return ['ready' => false, 'message' => 'Payment amount/date column could not be verified.'];
        }
        return [
            'ready' => true, 'amount' => $amount, 'date' => $date,
            'number' => $this->first($columns, ['voucher_no', 'payment_no', 'reference_no']),
            'narration' => $this->first($columns, ['notes', 'narration', 'description', 'remarks']),
            'status' => $this->first($columns, ['record_status', 'status', 'payment_status']),
            'mode' => $this->first($columns, ['payment_mode', 'mode']),
        ];
    }

    private function first(array $columns, array $names): ?string
    {
        foreach ($names as $name) {
            if (in_array($name, $columns, true)) {
                return $name;
            }
        }
        return null;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'staff_id' => ['nullable', 'integer', Rule::exists('staff', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
    }

    private function records(int $staffId, array $schema, ?string $from, ?string $to)
    {
        $query = DB::table(self::TABLE)->where('staff_id', $staffId)
            ->whereRaw('UPPER(payee_type) = ?', ['STAFF']);
        if ($from !== null) {
            $query->whereDate($schema['date'], '>=', $from);
        }
        if ($to !== null) {
            $query->whereDate($schema['date'], '<=', $to);
        }
        // Do not count cancelled or void payments as staff disbursements.
        if ($schema['status'] !== null) {
            $query->whereNotIn(DB::raw('UPPER('.$schema['status'].')'),
                ['VOID', 'VOIDED', 'CANCELLED', 'CANCELED', 'REVERSED', 'DRAFT']);
        }
        return $query;
    }

    private function prepare(Request $request): array
    {
        $input = $this->validated($request);
        $staff = DB::table('staff')->orderBy('name')->get(['id', 'name', 'staff_code']);
        $selected = $staff->firstWhere('id', (int)($input['staff_id'] ?? 0));
        $schema = $this->schema();
        $rows = collect();
        $total = null;
        $count = 0;
        if ($selected && $schema['ready']) {
            $query = $this->records((int)$selected->id, $schema,
                $input['from'] ?? null, $input['to'] ?? null);
            $count = (clone $query)->count();
            $total = (float)(clone $query)->sum($schema['amount']);
            $items = $query->orderBy($schema['date'])->orderBy('id')->limit(1000)->get();
            $running = 0.0;
            $rows = $items->map(function ($item) use ($schema, &$running) {
                $amount = (float)$item->{$schema['amount']};
                $running += $amount;
                return (object)[
                    'id' => $item->id,
                    'date' => (string)$item->{$schema['date']},
                    'number' => $schema['number'] ? (string)($item->{$schema['number']} ?? '') : '',
                    'narration' => $schema['narration'] ? (string)($item->{$schema['narration']} ?? '') : '',
                    'status' => $schema['status'] ? (string)($item->{$schema['status']} ?? '') : '',
                    'mode' => $schema['mode'] ? (string)($item->{$schema['mode']} ?? '') : '',
                    'amount' => $amount,
                    'running' => $running,
                ];
            });
        }
        return compact('staff', 'selected', 'schema', 'rows', 'total', 'count') + [
            'from' => $input['from'] ?? '',
            'to' => $input['to'] ?? '',
            'canOpen' => Route::has('erp.payments.show'),
            'canEdit' => Route::has('erp.payments.edit'),
        ];
    }

    public function index(Request $request)
    {
        return view('staff-ledger.index', $this->prepare($request));
    }

    public function export(Request $request)
    {
        $data = $this->prepare($request);
        abort_unless($data['selected'] && $data['schema']['ready'], 422,
            'Select a staff member with verified financial linkage before exporting.');
        // Do not provide a truncated export that looks like a complete ledger.
        abort_if($data['count'] > 1000, 422,
            'More than 1,000 vouchers. Narrow your date range for a complete export.');
        return response()->streamDownload(function () use ($data) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF"); // Excel-compatible UTF-8 CSV.
            fputcsv($output, ['Staff ID', 'Date', 'Voucher', 'Mode',
                'Description', 'Status', 'Paid (INR)', 'Cumulative Paid (INR)']);
            foreach ($data['rows'] as $entry) {
                // Prevent spreadsheet formula injection on untrusted text fields.
                $safe = static function (string $value): string {
                    return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
                };
                fputcsv($output, [
                    (int)$data['selected']->id, $entry->date, $safe($entry->number),
                    $safe($entry->mode), $safe($entry->narration),
                    $safe($entry->status), $entry->amount, $entry->running,
                ]);
            }
            fclose($output);
        }, 'assam-motors-staff-ledger-'.(int)$data['selected']->id.'.csv',
        ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

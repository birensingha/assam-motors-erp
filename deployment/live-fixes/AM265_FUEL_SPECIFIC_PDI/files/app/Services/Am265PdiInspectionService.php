<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Am265PdiInspectionService
{
    public const EDITABLE = ['DRAFT', 'ASSIGNED', 'IN_PROGRESS', 'UNDER_REVIEW'];
    public const STATUSES = ['PASS', 'ATTENTION', 'FAIL', 'NOT_TESTED', 'NOT_APPLICABLE'];

    public static function rules(): array
    {
        return [
            'answers' => ['required', 'array', 'min:1', 'max:200'],
            'answers.*.point_key' => ['required', 'string', 'max:80', 'distinct'],
            'answers.*.status' => ['required', 'in:' . implode(',', self::STATUSES)],
            'answers.*.reading' => ['nullable', 'string', 'max:240'],
            'answers.*.remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public static function readingHint(string $template, string $key): ?string
    {
        if ($template !== 'EV') return null;
        return [
            '12v_battery' => 'Measured voltage (V), test method and condition',
            '12v_charging' => 'Measured voltage (V) in READY mode',
            'isolation_test' => 'OEM diagnostic isolation result / units, method and qualified tester',
            'battery_soc' => 'SOC (%) and scanner/dashboard source',
            'battery_soh' => 'SOH (%) and scanner/BMS source; do not estimate',
            'battery_balance' => 'Minimum/maximum cell voltage and difference, with units',
            'battery_thermal' => 'Battery temperature readings (°C) and test conditions',
            'ac_charging' => 'Observed AC charge rate (kW), SOC and test duration',
            'dc_fast_charging' => 'Observed DC rate (kW), SOC, temperature and test duration',
            'charge_time' => 'Observed rate/time and SOC change; no estimated range or time',
        ][$key] ?? null;
    }

    /** Pure validation shared by web, native API and regression tests. */
    public static function submissionErrors(array $answers, string $template): array
    {
        $errors = [];
        if (!$answers) return ['Checklist has no inspection points.'];
        foreach ($answers as $answer) {
            $answer = (array) $answer;
            $status = $answer['status'] ?? 'NOT_TESTED';
            $label = $answer['point_label'] ?? $answer['point_key'];
            $remarks = trim((string) ($answer['remarks'] ?? ''));
            if (!in_array($status, self::STATUSES, true)) {
                $errors[] = $label . ': select a valid result.';
            } elseif (in_array($status, ['FAIL', 'ATTENTION', 'NOT_APPLICABLE'], true) || ($status === 'NOT_TESTED' && ($answer['required'] ?? true))) {
                if (strlen($remarks) < 5) $errors[] = $label . ': record the finding or why it could not be tested / does not apply.';
            }
            if ($status === 'PASS' && self::readingHint($template, $answer['point_key']) && trim((string) ($answer['reading'] ?? '')) === '') {
                $errors[] = $label . ': record an actual reading before marking Pass; otherwise use Not tested with a reason.';
            }
        }
        return $errors;
    }

    public static function readyForDelivery(array $answers): bool
    {
        if (!$answers) return false;
        foreach ($answers as $answer) {
            if (!in_array(((array) $answer)['status'] ?? '', ['PASS', 'NOT_APPLICABLE'], true)) return false;
        }
        return true;
    }

    public static function order(int $id, int $actor, bool $admin, bool $lock = false): object
    {
        $query = DB::table('am265_pdi_orders')->where('id', $id);
        if ($lock) $query->lockForUpdate();
        $order = $query->first();
        abort_unless($order, 404);
        abort_unless($admin || (int) $order->inspector_id === $actor, 403, 'This PDI is not assigned to you.');
        return $order;
    }

    public static function save(int $id, int $actor, bool $admin, array $answers, bool $submit = false): void
    {
        DB::transaction(function () use ($id, $actor, $admin, $answers, $submit) {
            $order = self::order($id, $actor, $admin, true);
            abort_unless(in_array($order->status, self::EDITABLE, true), 422, 'This PDI is locked. Admin must return it for rework before editing.');
            $existing = DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->orderBy('id')->get()->keyBy('point_key');
            $merged = $existing->map(static fn ($row) => (array) $row)->all();
            $seen = [];
            foreach ($answers as $answer) {
                $key = $answer['point_key'];
                if (!isset($merged[$key]) || isset($seen[$key]) || !in_array($answer['status'], self::STATUSES, true)) {
                    throw ValidationException::withMessages(['answers' => 'Unknown, duplicate or invalid inspection point.']);
                }
                $seen[$key] = true;
                foreach (['status', 'reading', 'remarks'] as $field) $merged[$key][$field] = trim((string) ($answer[$field] ?? ''));
            }
            if ($submit && ($errors = self::submissionErrors(array_values($merged), $order->template_code))) {
                throw ValidationException::withMessages(['answers' => $errors]);
            }
            foreach ($seen as $key => $_) {
                $row = $merged[$key];
                // A no-op update is valid; MySQL may report zero changed rows.
                DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->where('point_key', $key)->update([
                    'status' => $row['status'], 'reading' => $row['reading'], 'remarks' => $row['remarks'], 'updated_at' => now(),
                ]);
            }
            $values = ['status' => $submit ? 'SUBMITTED' : 'IN_PROGRESS', 'started_at' => $order->started_at ?: now(), 'updated_at' => now()];
            if ($submit) {
                $values += ['submitted_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null, 'review_notes' => null, 'recommendation' => null, 'report_hash' => null];
            }
            DB::table('am265_pdi_orders')->where('id', $id)->update($values);
            DB::table('am265_pdi_template_audit')->insert([
                'pdi_order_id' => $id, 'event' => $submit ? 'INSPECTION_SUBMITTED' : 'FINDINGS_SAVED',
                'actor_id' => $actor, 'context_json' => json_encode(['channel' => $admin ? 'ADMIN' : 'STAFF', 'points_updated' => count($seen)]), 'created_at' => now(),
            ]);
        });
    }
}

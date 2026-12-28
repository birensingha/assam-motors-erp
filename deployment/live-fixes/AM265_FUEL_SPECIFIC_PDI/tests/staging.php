<?php
// Run only on staging. Every synthetic record is enclosed in an outer rollback.
use App\Services\Am265PdiInspectionService as Inspection;
use App\Services\Am265PdiTemplateService as Fuel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
$root = realpath($argv[1] ?? '');
if (!$root || basename($root) !== 'assam-erp-staging') throw new RuntimeException('STAGING_ROOT_REQUIRED');
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$tests = 0;
function verify265(bool $ok, string $name): void {
    global $tests;
    if (!$ok) throw new RuntimeException('AM265_TEST_FAILED: ' . $name);
    $tests++;
}
function rejects265(callable $callback, int $status, string $name): void {
    try { $callback(); } catch (Throwable $error) {
        $actual = $error instanceof ValidationException ? 422 : (method_exists($error, 'getStatusCode') ? $error->getStatusCode() : 0);
        verify265($actual === $status, $name . ' (' . get_class($error) . ')'); return;
    }
    throw new RuntimeException('AM265_EXPECTED_REJECTION: ' . $name);
}
foreach (['am265_pdi_orders', 'am265_pdi_answers', 'am265_pdi_template_audit'] as $table) {
    $engine = DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
    verify265(strtoupper((string) ($engine->engine ?? '')) === 'INNODB', 'transactional ' . $table);
}
$levels = DB::transactionLevel();
DB::beginTransaction();
try {
    $template = Fuel::findActive('EV');
    verify265($template !== null, 'active EV template');
    $points = Fuel::points($template);
    verify265(count($points) === 50, 'EV 50 points');
    verify265(count(array_unique(array_column($points, 'key'))) === 50, 'unique point keys');
    foreach (['engine_oil', 'clutch', 'dpf', 'egr', 'fuel_system', 'ignition'] as $key) verify265(!in_array($key, array_column($points, 'key'), true), 'no combustion check ' . $key);
    $actor = 900000001;
    $id = DB::table('am265_pdi_orders')->insertGetId([
        'order_no' => 'AM265-TEST-' . bin2hex(random_bytes(6)), 'delivery_condition' => 'NEW',
        'template_id' => $template->id, 'template_code' => 'EV', 'template_version' => $template->version,
        'vehicle_fuel_snapshot' => 'EV', 'vehicle_label_snapshot' => 'TRANSACTION TEST — NOT A CUSTOMER VEHICLE',
        'customer_name_snapshot' => 'TRANSACTION TEST', 'status' => 'ASSIGNED', 'inspector_id' => $actor,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    foreach ($points as $point) DB::table('am265_pdi_answers')->insert([
        'pdi_order_id' => $id, 'point_key' => $point['key'], 'point_label' => $point['label'],
        'category' => $point['category'], 'required' => $point['required'], 'status' => 'NOT_TESTED',
        'point_snapshot' => json_encode($point), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $snapshot = DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->pluck('point_snapshot', 'point_key')->all();
    $soc = ['point_key' => 'battery_soc', 'status' => 'PASS', 'reading' => '75% — synthetic test only', 'remarks' => 'Transaction rollback fixture'];
    rejects265(fn () => Inspection::save($id, $actor + 1, false, [$soc]), 403, 'different staff denied');
    Inspection::save($id, $actor, false, [$soc]);
    Inspection::save($id, $actor, false, [$soc]);
    verify265(DB::table('am265_pdi_orders')->where('id', $id)->value('status') === 'IN_PROGRESS', 'draft saved and repeated save accepted');
    rejects265(fn () => Inspection::save($id, $actor, false, [$soc, $soc]), 422, 'duplicate key denied');
    rejects265(fn () => Inspection::save($id, $actor, false, [array_merge($soc, ['reading' => 'must roll back']), ['point_key' => 'missing', 'status' => 'PASS']]), 422, 'unknown key denied atomically');
    verify265(DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->where('point_key', 'battery_soc')->value('reading') === $soc['reading'], 'failed batch leaves saved reading unchanged');
    rejects265(fn () => Inspection::save($id, $actor, false, [], true), 422, 'unexplained missing findings block submit');
    $answers = array_map(static fn ($p) => ['point_key' => $p['key'], 'status' => 'PASS', 'reading' => 'Synthetic regression fixture, not a vehicle measurement', 'remarks' => 'Synthetic fixture'], $points);
    foreach ($answers as &$answer) if ($answer['point_key'] === 'battery_soh') $answer = ['point_key' => 'battery_soh', 'status' => 'NOT_TESTED', 'reading' => '', 'remarks' => 'Scanner PID unavailable — test fixture'];
    unset($answer);
    Inspection::save($id, $actor, false, $answers, true);
    $pdi = DB::table('am265_pdi_orders')->where('id', $id)->first();
    $saved = DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->orderBy('id')->get();
    verify265($pdi->status === 'SUBMITTED' && $pdi->submitted_at !== null, 'submitted');
    verify265($saved->where('point_key', 'battery_soh')->first()->status === 'NOT_TESTED', 'unavailable SOH preserved');
    verify265(!Inspection::readyForDelivery($saved->all()), 'incomplete EV not ready for delivery');
    verify265(DB::table('am265_pdi_answers')->where('pdi_order_id', $id)->pluck('point_snapshot', 'point_key')->all() === $snapshot, 'historical point snapshot unchanged');
    foreach (['SUBMITTED', 'APPROVED', 'REJECTED'] as $state) {
        DB::table('am265_pdi_orders')->where('id', $id)->update(['status' => $state]);
        rejects265(fn () => Inspection::save($id, $actor, false, [$soc]), 422, $state . ' save locked');
        rejects265(fn () => Inspection::save($id, $actor, true, [], true), 422, $state . ' resubmit locked');
    }
    DB::table('am265_pdi_orders')->where('id', $id)->update(['status' => 'UNDER_REVIEW']);
    Inspection::save($id, $actor, false, [$soc]);
    verify265(DB::table('am265_pdi_orders')->where('id', $id)->value('status') === 'IN_PROGRESS', 'returned inspection editable');
    // Render real Blade views without an HTTP session or a customer order.
    app('request')->setLaravelSession(app('session')->driver());
    view()->share('errors', new Illuminate\Support\ViewErrorBag());
    $html = view('pdi-sale.inspection', ['pdi' => $pdi, 'answers' => $saved, 'editable' => true, 'isAdmin' => true])->render();
    verify265(str_contains($html, 'Save Findings') && str_contains($html, 'Submit for Admin Review'), 'web actions rendered');
    verify265(substr_count($html, '][point_key]') === 50, '50 editable points rendered');
    $report = view('pdi-sale.print', ['pdi' => $pdi, 'answers' => $saved, 'photos' => collect(), 'jobCard' => null])->render();
    verify265(str_contains($report, 'Scanner PID unavailable') && str_contains($report, 'Inspection limitations'), 'report shows honest limitation');
    verify265(str_contains($report, 'UNAPPROVED'), 'draft report clearly marked');
    echo "AM265_STAGING_BEHAVIOR_PASS={$tests}\n";
} finally {
    while (DB::transactionLevel() > $levels) DB::rollBack();
}
if (isset($id)) verify265(!DB::table('am265_pdi_orders')->where('id', $id)->exists(), 'synthetic order rolled back');
echo "AM265_SYNTHETIC_RECORDS_ROLLED_BACK\n";

<?php
// Standalone behavioral regression suite; no Laravel install or live data needed.
require __DIR__ . '/../files/app/Services/Am265PdiTemplateService.php';
require __DIR__ . '/../files/app/Services/Am265PdiInspectionService.php';
use App\Services\Am265PdiTemplateService as Fuel;
use App\Services\Am265PdiInspectionService as Inspection;
$count = 0;
function check265(bool $ok, string $name): void {
    global $count;
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    $count++;
}
foreach ([
    'EV' => 'EV', 'Electric' => 'EV', 'electric vehicle' => 'EV', 'BEV' => 'EV',
    'Battery Electric Vehicle' => 'EV', 'Diesel' => 'DIESEL', 'Petrol' => 'PETROL_CNG',
    'Gasoline' => 'PETROL_CNG', 'CNG' => 'PETROL_CNG', 'Petrol/CNG' => 'PETROL_CNG',
    'LPG' => 'PETROL_CNG', 'HEV' => 'HYBRID_REVIEW', 'PHEV' => 'HYBRID_REVIEW',
    'MHEV' => 'HYBRID_REVIEW', 'REEV' => 'HYBRID_REVIEW', 'Petrol Electric' => 'HYBRID_REVIEW',
    'Diesel Hybrid' => 'HYBRID_REVIEW', 'unknown' => 'UNKNOWN', '' => 'UNKNOWN',
    'NEVER' => 'UNKNOWN', 'beverage' => 'UNKNOWN',
] as $raw => $expected) check265(Fuel::normalizeFuel($raw) === $expected, 'fuel ' . $raw);
check265(Fuel::vehicleFuel((object)['fuel_type' => 3, 'fuel_name' => 'Electric']) === 'EV', 'numeric fuel ID does not mask label');
check265(Fuel::vehicleFuel((object)['fuel_type' => 'EV', 'fuel' => 'petrol']) === 'HYBRID_REVIEW', 'conflicting fuel requires review');
check265(Fuel::vehicleFuel((object)['fuel_type' => '', 'energy_type' => 'EV']) === 'EV', 'energy type fallback');
check265(!Fuel::gasEquipped((object)['fuel_type' => 'Gasoline']), 'gasoline has no gas cylinder');
check265(Fuel::gasEquipped((object)['fuel_type' => 'Petrol / CNG']), 'CNG subchecks');
$template = (object)['checklist_json' => json_encode([['key' => 'body'], ['key' => 'gas', 'condition' => 'gas_only']])];
check265(count(Fuel::points($template, false)) === 1, 'petrol hides gas-only check');
check265(count(Fuel::points($template, true)) === 2, 'gas includes gas-only check');
$soh = ['point_key' => 'battery_soh', 'point_label' => 'SOH', 'required' => 1, 'status' => 'PASS', 'reading' => '', 'remarks' => ''];
check265(count(Inspection::submissionErrors([$soh], 'EV')) === 1, 'SOH pass requires evidence');
$soh['reading'] = '96% — scanner BMS PID, test fixture';
check265(Inspection::submissionErrors([$soh], 'EV') === [], 'measured SOH accepted');
$soh['status'] = 'NOT_TESTED'; $soh['reading'] = '';
check265(count(Inspection::submissionErrors([$soh], 'EV')) === 1, 'required untested point needs reason');
$soh['remarks'] = 'Scanner does not expose the SOH PID';
check265(Inspection::submissionErrors([$soh], 'EV') === [], 'unsupported scanner result stays honest');
check265(!Inspection::readyForDelivery([$soh]), 'untested SOH blocks ready for delivery');
foreach (['FAIL', 'ATTENTION', 'NOT_APPLICABLE'] as $status) {
    $point = ['point_key' => 'body_panels', 'status' => $status, 'remarks' => ''];
    check265(count(Inspection::submissionErrors([$point], 'EV')) === 1, $status . ' needs finding/reason');
    $point['remarks'] = 'Observed test finding';
    check265(Inspection::submissionErrors([$point], 'EV') === [], $status . ' reason accepted');
}
check265(!Inspection::readyForDelivery([]), 'empty checklist not ready');
check265(Inspection::readyForDelivery([['status' => 'PASS'], ['status' => 'NOT_APPLICABLE']]), 'observed pass and explained NA eligible');
check265(!Inspection::readyForDelivery([['status' => 'ATTENTION']]), 'attention blocks ready');
check265(!Inspection::readyForDelivery([['status' => 'FAIL']]), 'failure blocks ready');
check265(count(Inspection::submissionErrors([], 'EV')) === 1, 'empty submit rejected');
foreach (['SUBMITTED', 'APPROVED', 'REJECTED'] as $state) check265(!in_array($state, Inspection::EDITABLE, true), $state . ' locked');
check265(in_array('UNDER_REVIEW', Inspection::EDITABLE, true), 'returned inspection editable');
echo "AM265_BEHAVIOR_TESTS_PASS={$count}\n";

<?php
declare(strict_types=1);

$root = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$root || basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) {
    fwrite(STDERR, "STOP_NOT_STAGING_ROOT\n");
    exit(2);
}
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$targetNo = 'JC-20261229-00100';
$targetIdentity = 'MAT627633TLP88584';
$jobTable = 'job_cards';
$out = ['target_job_card' => $targetNo, 'job_cards_columns' => [], 'job_card' => null, 'vehicle_tables' => [], 'blade_selects' => []];

if (Schema::hasTable($jobTable)) {
    $cols = Schema::getColumnListing($jobTable);
    $out['job_cards_columns'] = $cols;
    $row = null;
    foreach (['job_no','job_card_no','jobcard_no','job_card_number','jc_no','number'] as $col) {
        if (in_array($col, $cols, true)) {
            $row = DB::table($jobTable)->where($col, $targetNo)->first();
            if ($row) break;
        }
    }
    if (!$row) {
        foreach (['job_no','job_card_no','jobcard_no','job_card_number','jc_no'] as $col) {
            if (in_array($col, $cols, true)) {
                $row = DB::table($jobTable)->where($col, 'like', '%20261229-00100%')->first();
                if ($row) break;
            }
        }
    }
    if ($row) {
        $data = (array)$row;
        $wanted = ['id','job_no','job_card_no','jobcard_no','job_card_number','jc_no','customer_id','vehicle_id','vehicle_reg_no','vehicle_no','registration_no','vehicle_chassis_no','chassis_no','chassis_number','vehicle_engine_no','engine_no','fuel_type','vehicle_make','vehicle_model'];
        $out['job_card'] = array_intersect_key($data, array_flip($wanted));
        $customerId = (int)($data['customer_id'] ?? 0);
        foreach (['am_vehicle_master','customer_vehicles','am_customer_vehicles','vehicles'] as $table) {
            if (!Schema::hasTable($table)) continue;
            $tableCols = Schema::getColumnListing($table);
            $idCols = array_values(array_intersect(['customer_id','am265_customer_id','owner_id'], $tableCols));
            $q = DB::table($table);
            if ($customerId > 0 && $idCols) {
                $q->where(function($w) use ($idCols, $customerId) {
                    foreach ($idCols as $idx => $col) $idx === 0 ? $w->where($col, $customerId) : $w->orWhere($col, $customerId);
                });
            }
            $rows = $q->limit(30)->get();
            $include = ['id','customer_id','am265_customer_id','registration_no','vehicle_no','reg_no','chassis_no','chassis_number','chassis','engine_no','engine_number','make','brand','model','variant','fuel_type','fuel','vehicle_type'];
            $out['vehicle_tables'][$table] = [
                'columns' => $tableCols,
                'sample_rows' => $rows->map(function($v) use ($include) {
                    return array_intersect_key((array)$v, array_flip($include));
                })->values()->all()
            ];
        }
    }
}

$controllerPath = $root.'/app/Http/Controllers/Web/Am265PdiSaleController.php';
if (is_file($controllerPath)) {
    $lines = explode("\n", file_get_contents($controllerPath));
    $snippets = [];
    foreach ($lines as $i => $line) {
        if (str_contains($line,'function jobCardRows') || str_contains($line,'$jobCards = $this->jobCardRows') || str_contains($line,'am265_vehicle_id') || str_contains($line,'Job Card and selected Vehicle')) {
            $snippets[] = implode("\n", array_slice($lines, max(0,$i-3), min(13,count($lines)-max(0,$i-3))));
        }
    }
    $out['controller_snippets'] = array_slice($snippets,0,12);
    $storeStart = null;
    foreach ($lines as $i => $line) {
        if (str_contains($line, 'public function store(Request $request)')) { $storeStart = $i; break; }
    }
    if ($storeStart !== null) $out['controller_store_excerpt'] = implode("\\n", array_slice($lines, $storeStart, 125));
    foreach ($lines as $i => $line) {
        if (str_contains($line, 'function am265VehicleIdentityMatches')) {
            $out['controller_identity_excerpt'] = implode("\\n", array_slice($lines, $i, 35));
            break;
        }
    }
}
foreach (['am265_pdi_orders','am265_pdi_template_audit'] as $table) {
    if (Schema::hasTable($table)) $out[$table . '_columns'] = Schema::getColumnListing($table);
}

$viewPath = $root.'/resources/views/pdi-sale/create.blade.php';
if (is_file($viewPath)) {
    $lines = explode("\n", file_get_contents($viewPath));
    foreach ($lines as $i => $line) {
        if (str_contains($line,'job_card_id') || str_contains($line,'vehicle_id')) {
            $out['blade_selects'][] = ($i+1).': '.trim($line);
        }
    }
}
echo "AM265_PDI_FORM_READONLY_DIAGNOSTIC\n";
echo json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)."\n";

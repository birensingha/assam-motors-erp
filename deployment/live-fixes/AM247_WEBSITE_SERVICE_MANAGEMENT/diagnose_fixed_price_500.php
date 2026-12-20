<?php
/**
 * AM247 read-only diagnostic. Output only pricing flags, not log lines, user data or PII.
 * php diagnose_fixed_price_500.php /.../assam-erp-staging
 */
declare(strict_types=1);
$root = realpath($argv[1] ?? '');
if (!$root || basename($root) !== 'assam-erp-staging' || !is_file($root.'/artisan')) {
    fwrite(STDERR,"AM247_PRICE_DIAG_STOP_NOT_STAGING_ERP\n"); exit(2);
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$rows = \Illuminate\Support\Facades\DB::table('website_services')
    ->select(['service_key','price_mode','regular_paise','discount_bps','revision','is_published','updated_at'])
    ->where('service_key','oil-change')->get();
foreach($rows as $row) {
    $data = (array)$row;
    $data['regular_paise_zero']=(int)$row->regular_paise===0;
    // No prices/PII are secret; keep complete for exact diagnosis.
    echo "AM247_OIL_CHANGE_RECORD ".json_encode($data,JSON_THROW_ON_ERROR)."\n";
}
$bad = \Illuminate\Support\Facades\DB::table('website_services')
    ->where('price_mode','fixed')->where('regular_paise','<',100)
    ->pluck('service_key')->all();
echo "AM247_INVALID_FIXED_PRICES ".json_encode($bad,JSON_THROW_ON_ERROR)."\n";
$log=$root.'/storage/logs/laravel.log';
if (is_file($log)) {
    $recent = file_get_contents($log,false,null,max(0,filesize($log)-240000));
    $patterns=['Invalid regular price or discount','decimalToHundredths','WebsiteServiceCatalog','AdminWebsiteServiceController','WebsiteServiceManagement'];
    foreach($patterns as $term) {
        echo "AM247_LOG_PATTERN ".json_encode($term)." ".substr_count($recent,$term)."\n";
    }
}
echo "AM247_FIXED_PRICE_READ_ONLY_DIAG_COMPLETE\n";